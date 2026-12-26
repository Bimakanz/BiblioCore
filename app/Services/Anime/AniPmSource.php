<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Ani.pm (`anipm.pk` -> `embed.settlar.io` -> `media.settlar.io`):
 * 1080p English burned-in (hardsub) HLS resolver keyed directly by AniList ID.
 *
 * Flow (pure JSON, unencrypted HLS, no Cloudflare challenge):
 *   1. GET /api/anime/playback-bootstrap/anilist/{anilistId}?ep={ep}&lang=sub&routes=e4
 *      -> core.episodes[], settlarSelection, anipmPackages.episodes["{ep}"].subhard
 *   2. GET /api/anime/settlar/session?selection={sel}&provider=anipm&ep={ep}&channel=subhard&telemetry=0
 *      -> embedUrl ("https://embed.settlar.io/embed/v1?t={token}")
 *   3. GET https://embed.settlar.io/api/embed/session?t={token}
 *      -> source ("https://media.settlar.io/v1/object/v2...."), kind: "hls", play.lib: "burned"
 *
 * Episode references: ap|{anilistId}|{episodeNumber}
 */
class AniPmSource
{
    use MatchesTitles;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected const EMBED_BASE = 'https://embed.settlar.io';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('ANIPM_URL', 'https://anipm.pk');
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
     * Burned-in (subhard) episodes available for an AniList title.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function episodesForAniList(int $anilistId, array $anime = []): array
    {
        if (! $this->enabled() || ($anilistId <= 0 && empty($anime))) {
            return [];
        }

        $bootstrap = $this->bootstrap($anilistId, 1, $anime);
        if (! is_array($bootstrap)) {
            return [];
        }

        $pkgEpisodes = $bootstrap['anipmPackages']['episodes'] ?? [];
        $coreEpisodes = $bootstrap['core']['episodes'] ?? [];
        $resolvedId = (int) ($bootstrap['core']['anilistId'] ?? $anilistId);
        if ($resolvedId <= 0) {
            $resolvedId = $anilistId;
        }

        $byNumber = [];
        if (is_array($coreEpisodes)) {
            foreach ($coreEpisodes as $ep) {
                if (! is_array($ep)) {
                    continue;
                }
                $num = (int) ($ep['number'] ?? 0);
                if ($num < 1) {
                    continue;
                }
                if (is_array($pkgEpisodes) && ! empty($pkgEpisodes)) {
                    $pkg = $pkgEpisodes[(string) $num] ?? null;
                    if (! is_array($pkg) || empty($pkg['subhard'])) {
                        continue;
                    }
                }
                $byNumber[$num] = [
                    'id' => 'ap|'.$resolvedId.'|'.$num,
                    'number' => $num,
                    'title' => (string) ($ep['title'] ?? ''),
                    'image' => null,
                    'duration' => isset($ep['runtimeSeconds']) ? (int) $ep['runtimeSeconds'] : null,
                ];
            }
        }

        if (empty($byNumber) && is_array($pkgEpisodes)) {
            foreach ($pkgEpisodes as $numKey => $pkg) {
                $num = (int) $numKey;
                if ($num < 1 || ! is_array($pkg) || empty($pkg['subhard'])) {
                    continue;
                }
                $byNumber[$num] = [
                    'id' => 'ap|'.$resolvedId.'|'.$num,
                    'number' => $num,
                    'title' => '',
                    'image' => null,
                    'duration' => null,
                ];
            }
        }

        ksort($byNumber);

        return array_values($byNumber);
    }

    /**
     * Resolve an "ap|{anilistId}|{episodeNumber}" reference.
     *
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference);
        if (count($parts) < 3 || $parts[0] !== 'ap') {
            return null;
        }

        $anilistId = (int) $parts[1];
        $number = (int) $parts[2];
        if ($anilistId <= 0 || $number < 1) {
            return null;
        }

        return $this->streamForEpisode($anilistId, $number);
    }

    /**
     * Resolve a 1080p English burned-in HLS stream for an AniList title + episode.
     *
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function streamForEpisode(int $anilistId, int $number, array $anime = []): ?array
    {
        if (! $this->enabled() || $number < 1 || ($anilistId <= 0 && empty($anime))) {
            return null;
        }

        $cacheKey = "anipm_subhard_v1_{$anilistId}_{$number}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $bootstrap = $this->bootstrap($anilistId, $number, $anime);
        if (! is_array($bootstrap)) {
            return null;
        }

        $selection = trim((string) ($bootstrap['settlarSelection'] ?? ''));
        if ($selection === '') {
            $this->lastError = 'no_selection';

            return null;
        }

        $pkg = $bootstrap['anipmPackages']['episodes'][(string) $number] ?? null;
        if (is_array($bootstrap['anipmPackages']['episodes'] ?? null) && (! is_array($pkg) || empty($pkg['subhard']))) {
            $this->lastError = 'no_subhard';

            return null;
        }

        $sessionUrl = $this->base.'/api/anime/settlar/session?'
            .http_build_query([
                'selection' => $selection,
                'provider' => 'anipm',
                'ep' => $number,
                'channel' => 'subhard',
                'telemetry' => '0',
            ]);
        $session = $this->fetchJson($sessionUrl, [
            'Referer: '.$this->base.'/',
            'Origin: '.$this->base,
        ]);
        $embedUrl = trim((string) ($session['embedUrl'] ?? ''));
        if ($embedUrl === '') {
            $this->lastError = 'no_embed';

            return null;
        }

        $token = $this->extractEmbedToken($embedUrl);
        if ($token === null) {
            $this->lastError = 'no_token';

            return null;
        }

        $embedOrigin = $this->originOf($embedUrl) ?: self::EMBED_BASE;
        $embedData = $this->fetchJson(
            $embedOrigin.'/api/embed/session?t='.rawurlencode($token),
            [
                'Referer: '.$embedUrl,
                'Origin: '.$embedOrigin,
            ]
        );

        $sourceUrl = trim((string) ($embedData['source'] ?? ''));
        if ($sourceUrl === '' || ! str_starts_with($sourceUrl, 'http')) {
            $this->lastError = 'no_source';

            return null;
        }

        $kind = strtolower((string) ($embedData['kind'] ?? 'hls'));
        $isHls = $kind === 'hls' || str_contains(strtolower($sourceUrl), '.m3u8');

        $skip = is_array($bootstrap['skip'] ?? null) ? $bootstrap['skip'] : [];
        $intro = $this->parseSkipWindow($skip['op'] ?? null);
        $outro = $this->parseSkipWindow($skip['ed'] ?? null);

        $stream = [
            'sources' => [[
                'url' => $sourceUrl,
                'quality' => '1080p',
                'isM3U8' => $isHls,
                'referer' => $embedOrigin.'/',
            ]],
            'subtitles' => [],
            'kind' => $isHls ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $embedOrigin.'/',
            'intro' => $intro,
            'outro' => $outro,
            'provider' => 'anipm',
            'server' => 'anipm-subhard',
            'hard_sub_lang' => 'en',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * Extract the `t` token parameter from an embed.settlar.io URL.
     */
    public function extractEmbedToken(string $embedUrl): ?string
    {
        $query = (string) parse_url($embedUrl, PHP_URL_QUERY);
        if ($query === '') {
            return null;
        }
        parse_str($query, $params);
        $token = trim((string) ($params['t'] ?? ''));

        return $token !== '' ? $token : null;
    }

    /**
     * Fetch & cache playback bootstrap metadata for an AniList title (with
     * optional title-search fallback when an AniList ID is unmapped).
     *
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    protected function bootstrap(int $anilistId, int $ep, array $anime = []): ?array
    {
        $ep = max(1, $ep);
        $cacheKey = 'anipm_boot_v1_'.($anilistId > 0 ? $anilistId : md5((string) ($anime['title'] ?? '')));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['settlarSelection']) ? null : $cached;
        }

        $headers = [
            'Referer: '.$this->base.'/',
            'Origin: '.$this->base,
        ];

        $data = null;
        if ($anilistId > 0) {
            $data = $this->fetchJson(
                "{$this->base}/api/anime/playback-bootstrap/anilist/{$anilistId}?ep={$ep}&lang=sub&routes=e4",
                $headers
            );
        }

        if ((! is_array($data) || empty($data['settlarSelection'])) && ! empty($anime)) {
            $settlarId = $this->searchSettlarId($anime);
            if ($settlarId !== null) {
                $data = $this->fetchJson(
                    "{$this->base}/api/anime/playback-bootstrap/settlar/".rawurlencode($settlarId)."?ep={$ep}&lang=sub&routes=e4",
                    $headers
                );
            }
        }

        if (! is_array($data) || empty($data['settlarSelection'])) {
            Cache::put($cacheKey, ['settlarSelection' => ''], 300);

            return null;
        }

        Cache::put($cacheKey, $data, 7200);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $anime
     */
    protected function searchSettlarId(array $anime): ?string
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return null;
        }

        $headers = [
            'Referer: '.$this->base.'/',
            'Origin: '.$this->base,
        ];

        $bestId = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            $res = $this->fetchJson($this->base.'/api/anime/search?q='.rawurlencode($query), $headers);
            $items = $res['results'] ?? $res['items'] ?? $res['data'] ?? (is_array($res) && array_is_list($res) ? $res : []);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (isset($item['source']) && strtolower((string) $item['source']) !== 'settlar') {
                    continue;
                }
                $id = trim((string) ($item['id'] ?? ''));
                $title = trim((string) ($item['title'] ?? $item['name'] ?? ''));
                if ($id === '' || $title === '') {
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
                    $bestId = $id;
                }
            }

            if ($bestScore >= 0.85) {
                break;
            }
        }

        return $bestScore >= 0.65 ? $bestId : null;
    }

    /**
     * @return array{start: int, end: int}|null
     */
    protected function parseSkipWindow(mixed $window): ?array
    {
        if (! is_array($window)) {
            return null;
        }
        $start = isset($window['start']) && is_numeric($window['start']) ? (int) round((float) $window['start']) : null;
        $end = isset($window['end']) && is_numeric($window['end']) ? (int) round((float) $window['end']) : null;
        if ($start === null || $end === null || $end <= $start) {
            return null;
        }

        return ['start' => $start, 'end' => $end];
    }

    protected function originOf(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'];
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<string, mixed>|null
     */
    protected function fetchJson(string $url, array $headers = []): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            $this->lastError = $code > 0 ? "http_{$code}" : ($err ?: 'curl_err');
            Log::debug("AniPm request failed ({$this->lastError}): {$url}");

            return null;
        }

        $decoded = json_decode((string) $body, true);

        return is_array($decoded) ? $decoded : null;
    }
}
