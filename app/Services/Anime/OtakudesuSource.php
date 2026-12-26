<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Otakudesu: Indonesian hard-subtitled MP4 library (non-Cloudflare catalogue).
 *
 * Flow:
 *   /?s={title}&post_type=anime  -> derive the series slug (/anime/{slug}/)
 *   /anime/{slug}/               -> episode page URLs (/episode/{epSlug}/)
 *   /episode/{epSlug}/           -> mirror data-content -> wp-admin/admin-ajax.php
 *                                   -> desustream / blogger / archive.org direct MP4
 *
 * Episode references look like: od|{slug}|{episodeNumber}
 */
class OtakudesuSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected const NONCE_ACTION = 'aa1208d27f29ca340c92c66d1926f13f';

    protected const MIRROR_ACTION = '2a3505c93b0035d3f455df82bf976b84';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('OTAKUDESU_URL', 'https://otakudesu.show');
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
     * Episode list in the shape AnimeStreamProvider expects.
     *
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

        $out = [];
        foreach ($this->seriesEpisodes($slug) as $number => $url) {
            $out[] = [
                'id' => 'od|' . $slug . '|' . $number,
                'number' => (int) $number,
                'title' => '',
                'image' => null,
                'duration' => null,
            ];
        }

        return $out;
    }

    /**
     * Resolve an "od|{slug}|{number}" reference.
     *
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference);
        if (count($parts) < 3 || $parts[0] !== 'od') {
            return null;
        }

        $slug = (string) preg_replace('/[^a-z0-9\-]/i', '', $parts[1]);
        $number = (int) $parts[2];
        if ($slug === '' || $number < 1) {
            return null;
        }

        $episodeUrl = $this->seriesEpisodes($slug)[$number] ?? null;
        if ($episodeUrl === null) {
            return null;
        }

        return $this->resolveEpisode($episodeUrl, $slug);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function streamForEpisode(array $anime, int $number): ?array
    {
        $this->lastError = null;
        if (! $this->enabled()) {
            $this->lastError = 'disabled';

            return null;
        }
        if ($number < 1) {
            $this->lastError = 'bad_ep';

            return null;
        }

        $slug = $this->resolveSlug($anime);
        if ($slug === null) {
            $this->lastError = 'no_slug';

            return null;
        }

        $episodes = $this->seriesEpisodes($slug);
        $episodeUrl = $episodes[$number] ?? null;
        if ($episodeUrl === null) {
            $this->lastError = 'no_ep:' . $slug . ':' . count($episodes);

            return null;
        }

        $stream = $this->resolveEpisode($episodeUrl, $slug);
        if ($stream === null) {
            $this->lastError = 'no_mp4:' . $slug;
        }

        return $stream;
    }

    /**
     * @param  array<string, mixed>  $anime
     */
    protected function resolveSlug(array $anime): ?string
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return null;
        }

        $cacheKey = 'otakudesu_slug_v2_' . md5(strtolower(implode('|', $titles)));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached !== '' ? $cached : null;
        }

        $bestSlug = null;
        $bestScore = 0.0;
        $seenQueries = [];

        foreach ($titles as $title) {
            $queries = $this->searchQueries($title);
            foreach (array_slice($queries, 0, 2) as $query) {
                $qKey = mb_strtolower($query, 'UTF-8');
                if (isset($seenQueries[$qKey])) {
                    continue;
                }
                $seenQueries[$qKey] = true;
                $html = $this->fetch($this->base . '/?s=' . rawurlencode($query) . '&post_type=anime');
                if ($html === null) {
                    break 2;
                }
                if ($html === '') {
                    continue;
                }

                foreach ($this->parseSearchResults($html) as $item) {
                    $cleanName = $this->cleanOtakudesuTitle($item['title']);
                    $score = 0.0;
                    foreach ($titles as $t) {
                        $s = $this->adjustForSeason($t, $cleanName, $this->titleScore($t, $cleanName));
                        if ($s > $score) {
                            $score = $s;
                        }
                    }

                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestSlug = $item['slug'];
                    }
                }

                if ($bestScore >= 0.95) {
                    break 2;
                }
            }
        }

        if ($bestSlug !== null && $bestScore >= 0.6) {
            Cache::put($cacheKey, $bestSlug, 604800);

            return $bestSlug;
        }

        Cache::put($cacheKey, '', 600);

        return null;
    }

    /**
     * Parse search result cards from Otakudesu search HTML.
     *
     * @return array<int, array{slug: string, title: string}>
     */
    public function parseSearchResults(string $html): array
    {
        $results = [];
        $seen = [];

        if (preg_match_all(
            '#<h2[^>]*>\s*<a[^>]+href="https?://[^/]+/anime/([^/"\']+)/?"[^>]*>(.*?)</a>\s*</h2>#is',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $row) {
                $slug = trim((string) $row[1]);
                $title = trim(html_entity_decode(strip_tags((string) $row[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($slug !== '' && $title !== '' && ! isset($seen[$slug])) {
                    $seen[$slug] = true;
                    $results[] = ['slug' => $slug, 'title' => $title];
                }
            }
        }

        return $results;
    }

    /**
     * Fetch and cache the episode URL map (episodeNumber => url) for a series slug.
     *
     * @return array<int, string>
     */
    protected function seriesEpisodes(string $slug): array
    {
        $cacheKey = 'otakudesu_series_v1_' . md5($slug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached)) {
            return $cached;
        }

        $html = $this->fetch($this->base . '/anime/' . rawurlencode($slug) . '/');
        if ($html === null || $html === '') {
            return [];
        }

        $episodes = $this->parseSeriesEpisodes($html);
        if (! empty($episodes)) {
            Cache::put($cacheKey, $episodes, 7200);
        }

        return $episodes;
    }

    /**
     * Parse episode links from an Otakudesu series page.
     *
     * @return array<int, string>
     */
    public function parseSeriesEpisodes(string $html): array
    {
        $episodes = [];

        if (! preg_match_all(
            '#<a[^>]+href="(https?://[^/]+/episode/[^"]+)"[^>]*>(.*?)</a>#is',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            return [];
        }

        foreach ($matches as $row) {
            $url = trim((string) $row[1]);
            $label = trim(html_entity_decode(strip_tags((string) $row[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $lowerUrl = strtolower($url);
            $lowerLabel = strtolower($label);

            if (
                str_contains($lowerUrl, 'batch')
                || str_contains($lowerLabel, 'batch')
                || preg_match('/\b(ova|oad|special|movie|lengkap)\b/i', $lowerLabel)
            ) {
                continue;
            }

            $epNum = null;
            if (preg_match('/\bepisode\s+(\d+(?:\.\d+)?)\b/i', $label, $m)) {
                $epNum = (float) $m[1];
            } elseif (preg_match('/episode-(\d+(?:-\d+)?)/i', $url, $m)) {
                $epNum = (float) str_replace('-', '.', $m[1]);
            }

            if ($epNum === null || $epNum < 1 || floor($epNum) !== $epNum) {
                continue;
            }

            $intEp = (int) $epNum;
            if (! isset($episodes[$intEp])) {
                $episodes[$intEp] = $url;
            }
        }

        ksort($episodes);

        return $episodes;
    }

    /**
     * Resolve direct MP4 sources from an Otakudesu episode page.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveEpisode(string $episodeUrl, string $slug): ?array
    {
        $cacheKey = 'otakudesu_ep_v1_' . md5($episodeUrl);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached['sources'])) {
            return $cached;
        }

        $html = $this->fetch($episodeUrl);
        if ($html === null || $html === '') {
            return null;
        }

        $mirrors = $this->parseMirrorPayloads($html);
        $sources = [];

        if (! empty($mirrors)) {
            $nonce = $this->fetchNonce($episodeUrl);
            if ($nonce !== null) {
                // Sort mirrors highest quality first (720p > 480p > 360p) and
                // cap AJAX calls to 4 so a missing episode never stalls.
                usort($mirrors, fn ($a, $b) => $this->embedQualityRank($b['q']) <=> $this->embedQualityRank($a['q']));
                $tried = 0;

                foreach ($mirrors as $mirror) {
                    if ($tried >= 4) {
                        break;
                    }
                    $tried++;

                    $iframeUrl = $this->resolveMirrorIframe($mirror, $nonce, $episodeUrl);
                    if ($iframeUrl === null) {
                        continue;
                    }

                    $extracted = $this->extractSourcesFromEmbed($iframeUrl, $mirror['q'], $episodeUrl);
                    foreach ($extracted as $src) {
                        $sources[] = $src;
                    }

                    if (! empty($sources)) {
                        break;
                    }
                }
            }
        }

        if (empty($sources)) {
            return null;
        }

        // Deduplicate by URL
        $deduped = [];
        $seen = [];
        foreach ($sources as $s) {
            if (! isset($seen[$s['url']])) {
                $seen[$s['url']] = true;
                $deduped[] = $s;
            }
        }

        $result = [
            'provider' => 'otakudesu',
            'kind' => 'mp4',
            'hard_sub' => true,
            'hard_sub_lang' => 'id',
            'sources' => $deduped,
            'subtitles' => [],
            'referer' => $deduped[0]['referer'] ?? ($this->base . '/'),
            'intro' => null,
            'outro' => null,
        ];

        Cache::put($cacheKey, $result, 1800);

        return $result;
    }

    /**
     * Extract base64-encoded mirror payloads from an episode page.
     *
     * @return array<int, array{id: int, i: int, q: string}>
     */
    public function parseMirrorPayloads(string $html): array
    {
        $mirrors = [];
        $seen = [];

        if (preg_match_all('/data-content="([^"]+)"/i', $html, $matches)) {
            foreach ($matches[1] as $raw) {
                $decoded = base64_decode($raw, true);
                if ($decoded === false) {
                    continue;
                }
                $payload = json_decode($decoded, true);
                if (! is_array($payload) || ! isset($payload['id'], $payload['i'], $payload['q'])) {
                    continue;
                }
                $key = $payload['id'] . '|' . $payload['i'] . '|' . $payload['q'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $mirrors[] = [
                    'id' => (int) $payload['id'],
                    'i' => (int) $payload['i'],
                    'q' => (string) $payload['q'],
                ];
            }
        }

        return $mirrors;
    }

    protected function fetchNonce(string $referer): ?string
    {
        return Cache::remember('otakudesu_nonce_v1', 900, function () use ($referer) {
            $raw = $this->post(
                $this->base . '/wp-admin/admin-ajax.php',
                ['action' => self::NONCE_ACTION],
                ['Referer: ' . $referer]
            );
            if ($raw === null) {
                return null;
            }
            $data = json_decode($raw, true);
            $nonce = is_array($data) ? trim((string) ($data['data'] ?? '')) : '';

            return $nonce !== '' ? $nonce : null;
        });
    }

    /**
     * @param  array{id: int, i: int, q: string}  $mirror
     */
    protected function resolveMirrorIframe(array $mirror, string $nonce, string $referer): ?string
    {
        $raw = $this->post(
            $this->base . '/wp-admin/admin-ajax.php',
            [
                'id' => $mirror['id'],
                'i' => $mirror['i'],
                'q' => $mirror['q'],
                'nonce' => $nonce,
                'action' => self::MIRROR_ACTION,
            ],
            ['Referer: ' . $referer]
        );
        if ($raw === null) {
            return null;
        }

        $data = json_decode($raw, true);
        $b64 = is_array($data) ? (string) ($data['data'] ?? '') : '';
        if ($b64 === '') {
            return null;
        }

        $html = base64_decode($b64, true);
        if ($html === false || ! preg_match('/<iframe[^>]+src="([^"]+)"/i', $html, $m)) {
            return null;
        }

        $url = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return str_starts_with($url, 'http') ? $url : null;
    }

    /**
     * Extract direct MP4 URLs from a mirror iframe (Desustream, Blogger, YourUpload).
     *
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer: ?string}>
     */
    public function extractSourcesFromEmbed(string $embedUrl, string $quality, string $referer): array
    {
        $lower = strtolower($embedUrl);

        if (str_contains($lower, 'blogger.com/video.g')) {
            return $this->extractBloggerMp4s($embedUrl, fn (string $u, array $h) => $this->fetch($u, $h));
        }

        if (str_contains($lower, 'yourupload.com')) {
            $yu = $this->extractYourUploadMp4($embedUrl, $referer, fn (string $u, array $h) => $this->fetch($u, $h));

            return $yu !== null ? [$yu] : [];
        }

        if (! str_contains($lower, 'desustream.')) {
            return [];
        }

        $html = $this->fetch($embedUrl, ['Referer: ' . ($this->base . '/')]);
        if ($html === null || $html === '') {
            return [];
        }

        return $this->parseDesustreamHtml($html, $quality);
    }

    /**
     * Parse direct MP4 / GoogleVideo / Archive.org links from a Desustream player page.
     *
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer: ?string}>
     */
    public function parseDesustreamHtml(string $html, string $quality = '720p'): array
    {
        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace(['\\/', '\\u0026', '\\u003d'], ['/', '&', '='], $decoded);

        $sources = [];

        // 1. Direct GoogleVideo playback URL
        if (preg_match_all('#https://[^"\'\s<>\\\\]+googlevideo\.com/videoplayback\?[^"\'\s<>\\\\]+#i', $decoded, $m)) {
            foreach (array_unique($m[0]) as $url) {
                $sources[] = [
                    'url' => trim($url),
                    'quality' => $quality ?: '720p',
                    'isM3U8' => false,
                    'referer' => null,
                ];
            }
        }

        // 2. Direct MP4 URLs (e.g. archive.org/download/.../*.mp4 or direct CDN MP4)
        if (preg_match_all('#https?://[^"\'\s<>\\\\]+\.mp4(?:\?[^"\'\s<>\\\\]*)?#i', $decoded, $m)) {
            foreach (array_unique($m[0]) as $url) {
                $sources[] = [
                    'url' => trim($url),
                    'quality' => $quality ?: '720p',
                    'isM3U8' => false,
                    'referer' => null,
                ];
            }
        }

        return $sources;
    }

    protected function cleanOtakudesuTitle(string $title): string
    {
        $clean = preg_replace('/\s*\(Episode[^)]*\)/i', '', $title) ?? $title;
        $clean = preg_replace('/\bsubtitle\s+indonesia\b/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\bsub\s+indo\b/i', '', $clean) ?? $clean;

        return trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
    }

    /**
     * @param  array<int, string>  $headers
     */
    protected function fetch(string $url, array $headers = []): ?string
    {
        try {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            curl_setopt($ch, CURLOPT_USERAGENT, self::UA);
            if (! empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($body === false || $code >= 400) {
                return null;
            }

            return (string) $body;
        } catch (\Throwable $e) {
            Log::debug('OtakudesuSource fetch failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<int, string>  $headers
     */
    protected function post(string $url, array $fields, array $headers = []): ?string
    {
        try {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            curl_setopt($ch, CURLOPT_USERAGENT, self::UA);
            if (! empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($body === false || $code >= 400) {
                return null;
            }

            return (string) $body;
        } catch (\Throwable $e) {
            Log::debug('OtakudesuSource post failed: ' . $e->getMessage());

            return null;
        }
    }
}
