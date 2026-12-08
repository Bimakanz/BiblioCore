<?php

namespace App\Services\Anime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kuhi Anime API adapter (companion/backup resolver to Anivexa).
 *
 * Keyed directly by AniList ID, supporting concurrent multi-provider extraction
 * for both Sub and Dub tracks. Opt-in via KUHI_API_URL so when unconfigured it
 * adds zero latency to playback.
 *
 * Episode references look like: kh|{anilistId}|{episodeNumber}|{sub|dub}
 */
class KuhiSource
{
    protected ?string $base;

    protected ?string $apiKey;

    public function __construct()
    {
        $base = trim((string) env('KUHI_API_URL', ''));
        $host = strtolower((string) parse_url($base, PHP_URL_HOST));
        if ($base === '' || in_array($host, ['127.0.0.1', 'localhost', '::1', '0.0.0.0'], true)) {
            $this->base = null;
        } else {
            $this->base = rtrim($base, '/');
        }
        $key = trim((string) env('KUHI_API_KEY', ''));
        $this->apiKey = $key !== '' ? $key : null;
    }

    public function enabled(): bool
    {
        return $this->base !== null;
    }

    /**
     * Fetch episode list for an AniList ID.
     *
     * @return array<int, array<string, mixed>>
     */
    public function episodesForAniList(int $anilistId, string $audio = 'sub'): array
    {
        if (! $this->enabled() || $anilistId <= 0) {
            return [];
        }

        $audio = $audio === 'dub' ? 'dub' : 'sub';
        $cacheKey = "kuhi_eps_v1_{$anilistId}_{$audio}";

        return Cache::remember($cacheKey, 21600, function () use ($anilistId, $audio) {
            $data = $this->getJson("{$this->base}/anime/episodes/{$anilistId}")
                ?? $this->getJson("{$this->base}/episodes/{$anilistId}?audio={$audio}");

            if (! is_array($data)) {
                return [];
            }

            $out = [];
            $collect = function (array $list) use (&$out, $anilistId, $audio): void {
                foreach ($list as $ep) {
                    if (! is_array($ep)) {
                        continue;
                    }
                    $num = (int) ($ep['number'] ?? $ep['episode'] ?? 0);
                    if ($num <= 0 || isset($out[$num])) {
                        continue;
                    }
                    $out[$num] = [
                        'id' => 'kh|' . $anilistId . '|' . $num . '|' . $audio,
                        'number' => $num,
                        'title' => (string) ($ep['title'] ?? ''),
                        'image' => is_string($ep['image'] ?? null) ? $ep['image'] : null,
                        'duration' => null,
                    ];
                }
            };

            // Kuhi native shape: { providers: { <name>: { episodes: { sub: [...], dub: [...] } } } }
            if (! empty($data['providers']) && is_array($data['providers'])) {
                foreach ($data['providers'] as $provBlock) {
                    if (! is_array($provBlock)) {
                        continue;
                    }
                    $eps = $provBlock['episodes'][$audio] ?? [];
                    if (is_array($eps) && ! empty($eps)) {
                        $collect($eps);
                    }
                }
            }

            if (empty($out)) {
                $flat = $data['episodes'][$audio]
                    ?? $data['episodes']
                    ?? $data['data']['episodes']
                    ?? (array_is_list($data) ? $data : []);
                if (is_array($flat)) {
                    $collect($flat);
                }
            }

            ksort($out);

            return array_values($out);
        });
    }

    /**
     * Resolve a `kh|{anilistId}|{episodeNumber}|{sub|dub}` reference into HLS streams.
     *
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference);
        if (count($parts) < 4 || $parts[0] !== 'kh') {
            return null;
        }

        $anilistId = (int) $parts[1];
        $episodeNumber = (int) $parts[2];
        $audio = $parts[3] === 'dub' ? 'dub' : 'sub';

        if ($anilistId <= 0 || $episodeNumber <= 0) {
            return null;
        }

        $data = $this->getJson("{$this->base}/anime/extract/{$anilistId}?e={$episodeNumber}&type={$audio}")
            ?? $this->getJson("{$this->base}/extract?anilistId={$anilistId}&episode={$episodeNumber}&audio={$audio}");

        if (! is_array($data)) {
            return null;
        }

        $rawSources = $data['sources'] ?? $data['streams'] ?? $data['data']['sources'] ?? [];
        $rawTracks = $data['subtitles'] ?? $data['tracks'] ?? $data['data']['tracks'] ?? [];

        $sources = [];
        foreach ((is_array($rawSources) ? $rawSources : []) as $src) {
            if (! is_array($src)) {
                continue;
            }
            $url = trim((string) ($src['url'] ?? $src['file'] ?? ''));
            if ($url === '' || ! str_starts_with($url, 'http')) {
                continue;
            }
            $isHls = ! empty($src['isM3U8']) || str_contains(strtolower($url), '.m3u8') || (($src['type'] ?? '') === 'hls');
            if ($isHls) {
                $sources[] = [
                    'url' => $url,
                    'quality' => (string) ($src['quality'] ?? 'auto'),
                    'isM3U8' => true,
                ];
            }
        }

        if (empty($sources)) {
            return null;
        }

        $subtitles = [];
        foreach ((is_array($rawTracks) ? $rawTracks : []) as $track) {
            if (! is_array($track)) {
                continue;
            }
            $subUrl = trim((string) ($track['url'] ?? $track['file'] ?? ''));
            if ($subUrl === '') {
                continue;
            }
            $kind = strtolower((string) ($track['kind'] ?? ''));
            $labelText = trim((string) ($track['label'] ?? ''));
            $labelLower = strtolower($labelText);
            $urlLower = strtolower($subUrl);
            if (
                $kind === 'thumbnails'
                || str_contains($kind, 'thumb')
                || str_contains($kind, 'sprite')
                || str_contains($labelLower, 'thumbnail')
                || str_contains($labelLower, 'sprite')
                || str_contains($labelLower, 'storyboard')
                || str_contains($urlLower, 'thumbnail')
                || str_contains($urlLower, 'sprite')
                || str_contains($urlLower, 'thumbs.vtt')
            ) {
                continue;
            }
            $lang = strtolower((string) ($track['lang'] ?? $track['srclang'] ?? 'en'));
            $subtitles[] = [
                'lang' => $lang,
                'label' => $labelText !== '' ? $labelText : strtoupper($lang),
                'url' => $subUrl,
            ];
        }

        return [
            'sources' => $sources,
            'subtitles' => $subtitles,
            'referer' => $data['headers']['Referer'] ?? $data['referer'] ?? null,
            'intro' => $data['intro'] ?? null,
            'outro' => $data['outro'] ?? null,
            'provider' => 'Kuhi',
            'server' => null,
        ];
    }

    protected function getJson(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== null) {
            $headers[] = 'x-api-key: ' . $this->apiKey;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioCore/1.0 (+https://github.com/Bimakanz/BiblioCore)');

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code < 200 || $code >= 400) {
            Log::debug("Kuhi API failed ({$code}): {$url}");

            return null;
        }

        $decoded = json_decode($res, true);

        return is_array($decoded) ? $decoded : null;
    }
}
