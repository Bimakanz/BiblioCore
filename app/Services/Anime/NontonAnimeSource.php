<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * NontonAnime (`https://nontonanime.id`):
 * Direct, non-Cloudflare Indonesian burned-in HD (720p/480p/360p) MP4 source
 * with native JSON live-search and zero external embed fetches.
 *
 * Flow:
 *   1. GET /live-search?q={query} (JSON) -> slug
 *   2. GET /anime/{slug} -> episode URLs (/{slug}-episode-{n})
 *   3. GET /{slug}-episode-{n} -> decode base64 data-url/iframe payloads:
 *      - Format A: yoredesu.blogspot.com/?type=multi&link=<base64>
 *                  -> JSON [{html:"720p", url:"https://mystorageindo.com/...mp4"}, ...]
 *      - Format B: /stream/v2/<base64> -> direct storage.animekita.org MP4 URL
 *
 * Episode references: na|{slug}|{episodeNumber}
 */
class NontonAnimeSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('NONTONANIME_URL', 'https://nontonanime.id');
        $configured = trim($configured);
        $this->base = $configured === '' ? null : rtrim($configured, '/');
    }

    public function enabled(): bool
    {
        return $this->base !== null;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function episodesFor(array $anime): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $slug = $this->resolveSlug($anime);
        if ($slug === null) {
            return [];
        }

        $episodes = $this->episodeMap($slug);
        if (empty($episodes)) {
            return [];
        }

        $out = [];
        foreach ($episodes as $num => $path) {
            $out[] = [
                'id' => 'na|'.$slug.'|'.$num,
                'number' => (int) $num,
                'title' => '',
                'image' => null,
                'duration' => null,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference);
        if (count($parts) < 3 || $parts[0] !== 'na') {
            return null;
        }

        $slug = trim($parts[1]);
        $number = (int) $parts[2];
        if ($slug === '' || $number < 1) {
            return null;
        }

        $episodes = $this->episodeMap($slug);
        if (! isset($episodes[$number])) {
            return null;
        }

        return $this->resolveEpisode($slug, $number, $episodes[$number]);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function streamForEpisode(array $anime, int $number): ?array
    {
        if (! $this->enabled() || $number < 1) {
            return null;
        }

        $slug = $this->resolveSlug($anime);
        if ($slug === null) {
            return null;
        }

        $episodes = $this->episodeMap($slug);
        if (! isset($episodes[$number])) {
            return null;
        }

        return $this->resolveEpisode($slug, $number, $episodes[$number]);
    }

    /**
     * Parse direct MP4 sources embedded inside a NontonAnime episode page.
     *
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer: ?string}>
     */
    public function parseEpisodeSources(string $html): array
    {
        $sources = [];
        $seen = [];

        $add = static function (string $url, string $quality) use (&$sources, &$seen): void {
            $url = trim($url);
            if ($url === '' || ! str_starts_with($url, 'http') || isset($seen[$url])) {
                return;
            }
            $seen[$url] = true;
            $sources[] = [
                'url' => $url,
                'quality' => $quality !== '' ? strtolower($quality) : '720p',
                'isM3U8' => str_contains(strtolower($url), '.m3u8'),
                'referer' => null,
            ];
        };

        $decodedHtml = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Format A: yoredesu.blogspot.com/?type=multi&link=<base64 JSON array>
        if (preg_match_all('#https?://[^"\'\s<>]*yoredesu\.blogspot\.com/\?[^"\'\s<>]*\blink=([A-Za-z0-9+/=_%-]+)#i', $decodedHtml, $multiMatches)) {
            foreach ($multiMatches[1] as $rawB64) {
                $b64 = rawurldecode($rawB64);
                $json = base64_decode($b64, true);
                if ($json === false) {
                    continue;
                }
                $entries = json_decode($json, true);
                if (! is_array($entries)) {
                    continue;
                }
                foreach ($entries as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $u = trim((string) ($entry['url'] ?? ''));
                    $q = trim((string) ($entry['html'] ?? $entry['quality'] ?? '720p'));
                    if ($u !== '' && str_starts_with($u, 'http')) {
                        $add($u, $q);
                    }
                }
            }
        }

        // Format B: /stream/v2/<base64 direct MP4 URL>
        if (preg_match_all('#/stream/v\d+/([A-Za-z0-9+/=_-]{16,})#i', $decodedHtml, $v2Matches)) {
            foreach ($v2Matches[1] as $rawB64) {
                $padded = strtr($rawB64, '-_', '+/');
                $mod = strlen($padded) % 4;
                if ($mod > 0) {
                    $padded .= str_repeat('=', 4 - $mod);
                }
                $decoded = base64_decode($padded, true);
                if ($decoded === false) {
                    continue;
                }
                $decoded = trim($decoded);
                if (str_starts_with($decoded, 'http') && preg_match('/\.(mp4|m3u8)(\?|$)/i', $decoded)) {
                    $q = '720p';
                    if (preg_match('/(1080p|720p|480p|360p)/i', $decoded, $qm)) {
                        $q = strtolower($qm[1]);
                    }
                    $add($decoded, $q);
                }
            }
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank($b['quality']) <=> $this->embedQualityRank($a['quality']));

        return $sources;
    }

    /**
     * @param  array<string, mixed>  $anime
     */
    protected function resolveSlug(array $anime): ?string
    {
        $titles = $this->titleCandidates($anime, 3);
        if (empty($titles)) {
            return null;
        }

        $cacheKey = 'nontonanime_slug_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $bestSlug = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            $raw = $this->fetch($this->base.'/live-search?q='.rawurlencode($query), [
                'Accept: application/json',
                'X-Requested-With: XMLHttpRequest',
            ]);
            if ($raw === null) {
                break;
            }

            $json = json_decode($raw, true);
            $items = $json['data'] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $slug = trim((string) ($item['slug'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                if ($slug === '' || $title === '') {
                    continue;
                }

                $score = 0.0;
                foreach ($titles as $cand) {
                    $s = $this->adjustForSeason($cand, $title, $this->titleScore($cand, $title));
                    if ($s > $score) {
                        $score = $s;
                    }
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestSlug = $slug;
                }
            }

            if ($bestScore >= 0.85) {
                break;
            }
        }

        $resolved = $bestScore >= 0.60 ? $bestSlug : null;
        Cache::put($cacheKey, $resolved ?? '', $resolved !== null ? 43200 : 300);

        return $resolved;
    }

    /**
     * @return array<int, string>
     */
    protected function episodeMap(string $slug): array
    {
        $cacheKey = 'nontonanime_eps_v1_'.md5($slug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $html = $this->fetch($this->base.'/anime/'.rawurlencode($slug));
        if ($html === null) {
            return [];
        }

        $episodes = [];
        $quotedSlug = preg_quote($slug, '#');
        if (preg_match_all('#href="(?:https?://[^"/]+)?(/'.$quotedSlug.'-episode-(\d+)[^"]*)"#i', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $row) {
                $num = (int) $row[2];
                if ($num >= 1 && ! isset($episodes[$num])) {
                    $episodes[$num] = $row[1];
                }
            }
        }

        if (empty($episodes) && preg_match_all('#href="(?:https?://[^"/]+)?(/[^"\']*?-episode-(\d+)[^"]*)"#i', $html, $fallback, PREG_SET_ORDER)) {
            foreach ($fallback as $row) {
                $num = (int) $row[2];
                if ($num >= 1 && ! isset($episodes[$num])) {
                    $episodes[$num] = $row[1];
                }
            }
        }

        ksort($episodes);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveEpisode(string $slug, int $number, string $path): ?array
    {
        $cacheKey = 'nontonanime_stream_v1_'.md5($slug.'|'.$number);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $url = str_starts_with($path, 'http') ? $path : $this->base.'/'.ltrim($path, '/');
        $html = $this->fetch($url);
        if ($html === null) {
            return null;
        }

        $sources = $this->parseEpisodeSources($html);
        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $isHls = ! empty($sources[0]['isM3U8']);
        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => $isHls ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => null,
            'intro' => null,
            'outro' => null,
            'provider' => 'nontonanime',
            'server' => 'nontonanime',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * @param  array<int, string>  $headers
     */
    protected function fetch(string $url, array $headers = []): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => array_merge([
                'Referer: '.$this->base.'/',
            ], $headers),
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            $this->lastError = $code > 0 ? "http_{$code}" : ($err ?: 'curl_err');
            Log::debug("NontonAnime request failed ({$this->lastError}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
