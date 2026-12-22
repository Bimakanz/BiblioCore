<?php

namespace App\Services\Anime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Megavid: fast 1-call JSON HLS resolver keyed directly by AniList or MAL ID.
 *
 * Endpoint:
 *   GET https://megavid.buzz/ani/{anilistId}/{episode}/{sub|dub}/source?axsv=loli
 *
 * Returns multi-quality HLS (480p/720p ABR) plus up to 10 VTT softsub tracks
 * (English default), supporting both Sub and Dub with zero title-matching risk.
 */
class MegavidSource
{
    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    protected ?string $base;

    public function __construct()
    {
        $base = trim((string) env('MEGAVID_URL', 'https://megavid.buzz'));
        $this->base = $base === '' ? null : rtrim($base, '/');
    }

    public function enabled(): bool
    {
        return $this->base !== null;
    }

    /**
     * Resolve a direct multi-quality HLS stream by AniList ID (preferred) or MAL ID.
     *
     * @return array<string, mixed>|null
     */
    public function streamForEpisode(int $anilistId, int $episodeNumber, string $audio = 'sub', ?int $malId = null): ?array
    {
        if (! $this->enabled() || $episodeNumber < 1) {
            return null;
        }
        if ($anilistId <= 0 && ($malId === null || $malId <= 0)) {
            return null;
        }

        $audio = $audio === 'dub' ? 'dub' : 'sub';
        $cacheKey = "megavid_stream_v1_{$anilistId}_{$malId}_{$episodeNumber}_{$audio}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $url = $anilistId > 0
            ? "{$this->base}/ani/{$anilistId}/{$episodeNumber}/{$audio}/source?axsv=loli"
            : "{$this->base}/mal/{$malId}/{$episodeNumber}/{$audio}/source?axsv=loli";

        $data = $this->fetchJson($url);
        if (! is_array($data) || ($data['status'] ?? '') !== 'ok') {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $sourceUrl = trim((string) ($data['source'] ?? ''));
        if ($sourceUrl === '' || ! str_starts_with($sourceUrl, 'http')) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $isM3U8 = strtolower((string) ($data['type'] ?? 'hls')) === 'hls' || str_contains(strtolower($sourceUrl), '.m3u8');

        $subtitles = [];
        foreach ((array) ($data['tracks'] ?? []) as $track) {
            if (! is_array($track)) {
                continue;
            }
            $file = trim((string) ($track['file'] ?? $track['url'] ?? ''));
            $kind = strtolower((string) ($track['kind'] ?? 'captions'));
            $label = trim((string) ($track['label'] ?? ''));
            if ($file === '' || $kind === 'thumbnails' || str_contains(strtolower($label), 'thumbnail')) {
                continue;
            }
            $subtitles[] = [
                'lang' => strtolower($label !== '' ? $label : 'en'),
                'label' => $label !== '' ? $label : 'English',
                'url' => $file,
            ];
        }

        $stream = [
            'sources' => [[
                'url' => $sourceUrl,
                'quality' => 'auto',
                'isM3U8' => $isM3U8,
            ]],
            'subtitles' => $subtitles,
            'kind' => $isM3U8 ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $this->base.'/',
            'intro' => null,
            'outro' => null,
            'provider' => 'megavid',
            'server' => 'megavid',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchJson(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Referer: '.$this->base.'/',
                'Origin: '.$this->base,
            ],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            Log::debug("Megavid request failed ({$code} {$err}): {$url}");

            return null;
        }

        $decoded = json_decode((string) $body, true);

        return is_array($decoded) ? $decoded : null;
    }
}
