<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sankavollerei Anime REST API (https://www.sankavollerei.web.id):
 * Fast Indonesian burned-in anime aggregator exposing clean JSON endpoints for:
 *   1. Winbu (`/anime/winbu/*`)           -> 1080p / 720p direct Pixeldrain MP4
 *   2. Otakudesu (`/anime/search/*`, ...) -> 1080p / 720p Pixeldrain + 720p OndesuHD + 720p Filedon
 *   3. Samehadaku (`/anime/samehadaku/*`) -> 1080p / 720p / 480p Blogger / Pixeldrain / Filedon
 *   4. AnimeKompi (`/anime/animekompi/*`) -> 720p YourUpload + classic catalogue (Lucky Star, etc.)
 *   5. AnimeIndo Stream (`/anime/stream/*`) -> direct HLS .m3u8 via xtwap + YourUpload fallback
 *
 * Episode references:
 *   sk|winbu|{episodeId}
 *   sk|otaku|{episodeId}
 *   sk|samehadaku|{episodeId}
 *   sk|animekompi|{episodeSlug}
 *   sk|stream|{episodeSlug}
 */
class SankavollereiSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

    protected bool $rateLimited = false;

    protected const RATE_LIMIT_CACHE_KEY = 'sankavollerei_rl_v1';

    public function __construct()
    {
        $base = trim((string) env('SANKAVOLLEREI_URL', 'https://www.sankavollerei.web.id'));
        $this->base = $base === '' ? null : rtrim($base, '/');
    }

    public function enabled(): bool
    {
        return $this->base !== null;
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    protected function isRateLimited(): bool
    {
        if ($this->rateLimited) {
            return true;
        }
        if (Cache::get(self::RATE_LIMIT_CACHE_KEY)) {
            $this->rateLimited = true;
            $this->lastError = 'http_429';

            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function episodesFor(array $anime): array
    {
        if (! $this->enabled() || $this->isRateLimited()) {
            return [];
        }

        $deadline = microtime(true) + 3.5;

        foreach ([
            fn () => $this->otakudesuEpisodes($anime),
            fn () => $this->winbuEpisodes($anime),
            fn () => $this->streamApiEpisodes($anime),
            fn () => $this->samehadakuEpisodes($anime),
            fn () => $this->animeKompiEpisodes($anime),
        ] as $idx => $provider) {
            if ($this->isRateLimited() || ($idx > 0 && microtime(true) >= $deadline)) {
                break;
            }
            $eps = $provider();
            if (! empty($eps)) {
                return $eps;
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference, 3);
        if (count($parts) < 3 || $parts[0] !== 'sk') {
            return null;
        }

        return match ($parts[1]) {
            'winbu' => $this->resolveWinbuEpisode($parts[2]),
            'otaku' => $this->resolveOtakudesuEpisode($parts[2]),
            'samehadaku' => $this->resolveSamehadakuEpisode($parts[2]),
            'animekompi' => $this->resolveAnimeKompiEpisode($parts[2]),
            default => $this->resolveStreamApiEpisode($parts[2]),
        };
    }

    /**
     * Walk Sankavollerei's HD routes in quality-first order (Winbu 1080p/720p ->
     * Otakudesu 1080p/720p -> Samehadaku 1080p/720p -> AnimeKompi 720p -> Stream)
     * and return immediately once an HD (>= 720p) playable stream is resolved.
     *
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function streamForEpisode(array $anime, int $number): ?array
    {
        if (! $this->enabled() || $number < 1 || $this->isRateLimited()) {
            return null;
        }

        $bestStream = null;
        $bestRank = -1;
        $deadline = microtime(true) + 5.0;

        // Order: Otakudesu (broad HD catalog) -> Winbu (1080p/720p Pixeldrain) ->
        // Stream (AnimeIndo HLS, fast for classics like Lucky Star) -> Samehadaku -> AnimeKompi.
        foreach ([
            ['name' => 'otaku', 'fn' => fn () => $this->otakudesuEpisodes($anime)],
            ['name' => 'winbu', 'fn' => fn () => $this->winbuEpisodes($anime)],
            ['name' => 'stream', 'fn' => fn () => $this->streamApiEpisodes($anime)],
            ['name' => 'samehadaku', 'fn' => fn () => $this->samehadakuEpisodes($anime)],
            ['name' => 'animekompi', 'fn' => fn () => $this->animeKompiEpisodes($anime)],
        ] as $idx => $entry) {
            if ($this->isRateLimited() || ($idx > 0 && microtime(true) >= $deadline)) {
                break;
            }
            $eps = ($entry['fn'])();
            foreach ($eps as $ep) {
                if ((int) ($ep['number'] ?? 0) !== $number) {
                    continue;
                }
                $stream = $this->streamFor((string) $ep['id']);
                if (! is_array($stream) || empty($stream['sources'])) {
                    break;
                }
                $rank = $this->streamMaxRank($stream);
                if ($rank >= 720) {
                    return $stream;
                }
                if ($bestStream === null || $rank > $bestRank) {
                    $bestStream = $stream;
                    $bestRank = $rank;
                }
                // Once Otakudesu & Winbu already missed and Stream returned a playable
                // HLS/MP4 copy, return it immediately instead of probing slow Samehadaku/Kompi.
                if ($entry['name'] === 'stream') {
                    return $bestStream;
                }
                break;
            }
        }

        return $bestStream;
    }

    /**
     * @param  array<string, mixed>  $stream
     */
    protected function streamMaxRank(array $stream): int
    {
        $max = 0;
        foreach ((array) ($stream['sources'] ?? []) as $src) {
            $r = $this->embedQualityRank((string) ($src['quality'] ?? ''));
            if ($r > $max) {
                $max = $r;
            }
        }

        if (($stream['kind'] ?? '') === 'hls' && $max <= 100) {
            return ($stream['server'] ?? '') === 'sankavollerei-stream' ? 480 : 720;
        }

        return $max;
    }

    /* =====================================================================
     * 1. Winbu (`/anime/winbu/*`) — 1080p & 720p direct Pixeldrain MP4
     * ===================================================================== */

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function winbuEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'sk_winbu_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $bestId = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            if ($this->isRateLimited()) {
                break;
            }
            $res = $this->fetchJson("{$this->base}/anime/winbu/search?q=".rawurlencode($query));
            if ($res === null) {
                break;
            }
            $items = $res['results'] ?? $res['data'] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $type = strtolower(trim((string) ($item['type'] ?? 'anime')));
                if ($type !== '' && $type !== 'anime' && $type !== 'series') {
                    continue;
                }
                $id = trim((string) ($item['id'] ?? $item['slug'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                if ($id === '' || $title === '' || preg_match('/\bbatch\b/i', $title)) {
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

        if ($bestId === null || $bestScore < 0.65) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $detail = $this->fetchJson("{$this->base}/anime/winbu/anime/".rawurlencode($bestId));
        $list = $detail['data']['episodes'] ?? $detail['episodes'] ?? [];
        if (! is_array($list) || empty($list)) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $epId = trim((string) ($row['id'] ?? $row['slug'] ?? ''));
            $epTitle = trim((string) ($row['title'] ?? ''));
            $num = 0;
            if (preg_match('/(?:episode|eps?)[-\s]*(\d+)/i', $epTitle !== '' ? $epTitle : $epId, $m)) {
                $num = (int) $m[1];
            } elseif (preg_match('/\b(\d+)\b/', $epTitle, $m)) {
                $num = (int) $m[1];
            }
            if ($epId === '' || $num < 1) {
                continue;
            }
            $out[$num] = [
                'id' => 'sk|winbu|'.$epId,
                'number' => $num,
                'title' => $epTitle,
                'image' => null,
                'duration' => null,
            ];
        }

        ksort($out);
        $episodes = array_values($out);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveWinbuEpisode(string $episodeId): ?array
    {
        $cacheKey = 'sk_winbu_stream_v1_'.md5($episodeId);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $res = $this->fetchJson("{$this->base}/anime/winbu/episode/".rawurlencode($episodeId));
        $data = $res['data'] ?? $res;
        if (! is_array($data)) {
            return null;
        }

        $sources = [];
        $seenUrls = [];
        $fetcher = fn (string $u, array $h = []): ?string => $this->fetchRaw($u, $h);
        $addSource = static function (array $src) use (&$sources, &$seenUrls): void {
            $u = trim((string) ($src['url'] ?? ''));
            if ($u === '' || isset($seenUrls[$u])) {
                return;
            }
            $seenUrls[$u] = true;
            $sources[] = $src;
        };

        $downloads = is_array($data['downloads'] ?? null) ? $data['downloads'] : [];
        usort($downloads, fn ($a, $b) => $this->embedQualityRank((string) ($b['resolution'] ?? '')) <=> $this->embedQualityRank((string) ($a['resolution'] ?? '')));

        foreach ($downloads as $group) {
            if (! is_array($group)) {
                continue;
            }
            $format = strtolower(trim((string) ($group['format'] ?? '')));
            if ($format !== '' && str_contains($format, 'mkv')) {
                continue;
            }
            $qLabel = strtolower(trim((string) ($group['resolution'] ?? '720p')));
            foreach ((array) ($group['links'] ?? []) as $link) {
                if (! is_array($link)) {
                    continue;
                }
                $u = trim((string) ($link['url'] ?? ''));
                if ($u === '') {
                    continue;
                }
                $lower = strtolower($u);
                if (str_contains($lower, 'pixeldrain.com/')) {
                    $pd = $this->extractPixeldrainMp4($u, $qLabel);
                    if ($pd !== null) {
                        $addSource($pd);
                    }
                } elseif (str_contains($lower, 'filedon.co/')) {
                    $fd = $this->extractFiledonMp4($u, $fetcher, $qLabel);
                    if ($fd !== null) {
                        $addSource($fd);
                    }
                }
            }
        }

        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank((string) ($b['quality'] ?? '')) <=> $this->embedQualityRank((string) ($a['quality'] ?? '')));

        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => ! empty($sources[0]['isM3U8']) ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $sources[0]['referer'] ?? null,
            'intro' => null,
            'outro' => null,
            'provider' => 'sankavollerei',
            'server' => 'sankavollerei-winbu',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /* =====================================================================
     * 2. Otakudesu Root (`/anime/search/*`, `/anime/anime/*`, `/anime/episode/*`)
     *    1080p/720p Pixeldrain + 720p OndesuHD + 720p Filedon
     * ===================================================================== */

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function otakudesuEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'sk_otaku_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $bestId = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            if ($this->isRateLimited()) {
                break;
            }
            $res = $this->fetchJson("{$this->base}/anime/search/".rawurlencode($query));
            if ($res === null) {
                break;
            }
            $items = $res['data']['animeList'] ?? $res['animeList'] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $id = trim((string) ($item['animeId'] ?? $item['slug'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                if ($id === '' || $title === '' || preg_match('/\bbatch\b/i', $title)) {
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

        if ($bestId === null || $bestScore < 0.65) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $detail = $this->fetchJson("{$this->base}/anime/anime/".rawurlencode($bestId));
        $list = $detail['data']['episodeList'] ?? $detail['episodeList'] ?? [];
        if (! is_array($list) || empty($list)) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $epId = trim((string) ($row['episodeId'] ?? $row['slug'] ?? ''));
            $epTitle = trim((string) ($row['title'] ?? ''));
            $num = (int) ($row['eps'] ?? $row['episode'] ?? 0);
            if ($num < 1 && preg_match('/(?:episode|eps?)[-\s]*(\d+)/i', $epTitle !== '' ? $epTitle : $epId, $m)) {
                $num = (int) $m[1];
            }
            if ($epId === '' || $num < 1) {
                continue;
            }
            $out[$num] = [
                'id' => 'sk|otaku|'.$epId,
                'number' => $num,
                'title' => $epTitle,
                'image' => null,
                'duration' => null,
            ];
        }

        ksort($out);
        $episodes = array_values($out);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveOtakudesuEpisode(string $episodeId): ?array
    {
        $cacheKey = 'sk_otaku_stream_v1_'.md5($episodeId);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $res = $this->fetchJson("{$this->base}/anime/episode/".rawurlencode($episodeId));
        $data = $res['data'] ?? $res;
        if (! is_array($data)) {
            return null;
        }

        $sources = [];
        $seenUrls = [];
        $fetcher = fn (string $u, array $h = []): ?string => $this->fetchRaw($u, $h);
        $addSource = static function (array $src) use (&$sources, &$seenUrls): void {
            $u = trim((string) ($src['url'] ?? ''));
            if ($u === '' || isset($seenUrls[$u])) {
                return;
            }
            $seenUrls[$u] = true;
            $sources[] = $src;
        };

        // 1. Download MP4 qualities: 1080p & 720p Pixeldrain via link.desustream.com 302
        $dlQualities = $data['downloadUrl']['qualities'] ?? [];
        if (is_array($dlQualities)) {
            usort($dlQualities, fn ($a, $b) => $this->embedQualityRank((string) ($b['title'] ?? '')) <=> $this->embedQualityRank((string) ($a['title'] ?? '')));

            foreach ($dlQualities as $group) {
                if (! is_array($group)) {
                    continue;
                }
                $gTitle = strtolower(trim((string) ($group['title'] ?? '')));
                if ($gTitle === '' || str_contains($gTitle, 'mkv')) {
                    continue;
                }
                $qLabel = preg_match('/(\d{3,4}p)/i', $gTitle, $qm) ? strtolower($qm[1]) : '720p';
                foreach ((array) ($group['urls'] ?? []) as $uRow) {
                    if (! is_array($uRow)) {
                        continue;
                    }
                    $hostTitle = strtolower(trim((string) ($uRow['title'] ?? '')));
                    $href = trim((string) ($uRow['url'] ?? ''));
                    if ($href === '') {
                        continue;
                    }
                    if (str_contains($hostTitle, 'pdrain') || str_contains($hostTitle, 'pixel')) {
                        $pd = str_contains(strtolower($href), 'pixeldrain.com/')
                            ? $this->extractPixeldrainMp4($href, $qLabel)
                            : $this->extractDesustreamPixeldrain($href, $qLabel);
                        if ($pd !== null) {
                            $addSource($pd);
                        }
                    } elseif (str_contains(strtolower($href), 'filedon.co/')) {
                        $fd = $this->extractFiledonMp4($href, $fetcher, $qLabel);
                        if ($fd !== null) {
                            $addSource($fd);
                        }
                    }
                }
            }
        }

        // 2. Server qualities: 720p OndesuHD (GoogleVideo itag=22) & Filedon R2
        $srvQualities = $data['server']['qualities'] ?? [];
        $hasHd = false;
        foreach ($sources as $sItem) {
            if ($this->embedQualityRank((string) ($sItem['quality'] ?? '')) >= 720) {
                $hasHd = true;
                break;
            }
        }
        if (is_array($srvQualities) && ! $hasHd) {
            usort($srvQualities, fn ($a, $b) => $this->embedQualityRank((string) ($b['title'] ?? '')) <=> $this->embedQualityRank((string) ($a['title'] ?? '')));

            $probes = 0;
            $seenEmbeds = [];
            foreach ($srvQualities as $group) {
                if (! is_array($group) || $probes >= 2 || $this->isRateLimited()) {
                    break;
                }
                $qLabel = strtolower(trim((string) ($group['title'] ?? '720p')));
                foreach ((array) ($group['serverList'] ?? []) as $srv) {
                    if (! is_array($srv) || $probes >= 2 || $this->isRateLimited()) {
                        break;
                    }
                    $srvTitle = strtolower(trim((string) ($srv['title'] ?? '')));
                    $srvId = trim((string) ($srv['serverId'] ?? ''));
                    if ($srvId === '' || ! preg_match('/ondesu|filedon|pdrain|blog/i', $srvTitle)) {
                        continue;
                    }
                    $probes++;
                    $srvRes = $this->fetchJson("{$this->base}/anime/server/".rawurlencode($srvId));
                    $embedUrl = trim((string) ($srvRes['data']['url'] ?? $srvRes['url'] ?? ''));
                    if ($embedUrl !== '' && ! isset($seenEmbeds[$embedUrl])) {
                        $seenEmbeds[$embedUrl] = true;
                        $this->extractFromEmbedUrl($embedUrl, $qLabel, $fetcher, $addSource, 'https://otakudesu.show/');
                        foreach ($sources as $sItem) {
                            if ($this->embedQualityRank((string) ($sItem['quality'] ?? '')) >= 720) {
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank((string) ($b['quality'] ?? '')) <=> $this->embedQualityRank((string) ($a['quality'] ?? '')));

        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => ! empty($sources[0]['isM3U8']) ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $sources[0]['referer'] ?? null,
            'intro' => null,
            'outro' => null,
            'provider' => 'sankavollerei',
            'server' => 'sankavollerei-otakudesu',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /* =====================================================================
     * 3. Samehadaku (`/anime/samehadaku/*`) — 1080p/720p/480p MP4
     * ===================================================================== */

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function samehadakuEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'sk_same_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $animeId = $this->findSamehadakuAnimeId($titles);
        if ($animeId === null) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $detail = $this->fetchJson("{$this->base}/anime/samehadaku/anime/".rawurlencode($animeId));
        $list = $detail['data']['episodeList'] ?? $detail['episodeList'] ?? [];
        if (! is_array($list) || empty($list)) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $epId = trim((string) ($row['episodeId'] ?? $row['slug'] ?? ''));
            $num = (int) ($row['eps'] ?? $row['episode'] ?? 0);
            if ($num < 1 && preg_match('/(?:episode|eps?)[-\s]*(\d+)/i', (string) ($row['title'] ?? $epId), $m)) {
                $num = (int) $m[1];
            }
            if ($epId === '' || $num < 1) {
                continue;
            }
            $out[$num] = [
                'id' => 'sk|samehadaku|'.$epId,
                'number' => $num,
                'title' => (string) ($row['title'] ?? ''),
                'image' => null,
                'duration' => null,
            ];
        }

        ksort($out);
        $episodes = array_values($out);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * @param  array<int, string>  $titles
     */
    protected function findSamehadakuAnimeId(array $titles): ?string
    {
        $bestId = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            if ($this->isRateLimited()) {
                break;
            }
            $res = $this->fetchJson("{$this->base}/anime/samehadaku/search?q=".rawurlencode($query));
            if ($res === null) {
                break;
            }
            $items = $res['data']['animeList'] ?? $res['animeList'] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $id = trim((string) ($item['animeId'] ?? $item['slug'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                if ($id === '' || $title === '' || preg_match('/\bbatch\b/i', $title)) {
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

        return $bestScore >= 0.60 ? $bestId : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveSamehadakuEpisode(string $episodeId): ?array
    {
        $cacheKey = 'sk_same_stream_v1_'.md5($episodeId);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $res = $this->fetchJson("{$this->base}/anime/samehadaku/episode/".rawurlencode($episodeId));
        $data = $res['data'] ?? $res;
        if (! is_array($data)) {
            return null;
        }

        $sources = [];
        $seenUrls = [];
        $fetcher = fn (string $u, array $h = []): ?string => $this->fetchRaw($u, $h);

        $addSource = static function (array $src) use (&$sources, &$seenUrls): void {
            $u = trim((string) ($src['url'] ?? ''));
            if ($u === '' || isset($seenUrls[$u])) {
                return;
            }
            $seenUrls[$u] = true;
            $sources[] = $src;
        };

        // 1. Default streaming URL if it's already Blogger/Pixeldrain/Filedon/OK.ru
        $defaultUrl = trim((string) ($data['defaultStreamingUrl'] ?? ''));
        if ($defaultUrl !== '') {
            $this->extractFromEmbedUrl($defaultUrl, '720p', $fetcher, $addSource);
        }

        // 2. Walk quality server groups (preferring 1080p, 720p, 480p, skipping Mega/iframe-only)
        $qualities = $data['server']['qualities'] ?? [];
        $hasHd = false;
        foreach ($sources as $sItem) {
            if ($this->embedQualityRank((string) ($sItem['quality'] ?? '')) >= 720) {
                $hasHd = true;
                break;
            }
        }
        if (is_array($qualities) && ! $hasHd) {
            usort($qualities, fn ($a, $b) => $this->embedQualityRank((string) ($b['title'] ?? '')) <=> $this->embedQualityRank((string) ($a['title'] ?? '')));

            $probes = 0;
            $seenEmbeds = [];
            if ($defaultUrl !== '') {
                $seenEmbeds[$defaultUrl] = true;
            }
            foreach ($qualities as $group) {
                if (! is_array($group) || $probes >= 2 || $this->isRateLimited()) {
                    break;
                }
                $qLabel = strtolower(trim((string) ($group['title'] ?? '720p')));
                foreach ((array) ($group['serverList'] ?? []) as $srv) {
                    if (! is_array($srv) || $probes >= 2 || $this->isRateLimited()) {
                        break;
                    }
                    $srvTitle = strtolower((string) ($srv['title'] ?? ''));
                    $srvId = trim((string) ($srv['serverId'] ?? ''));
                    if ($srvId === '' || str_contains($srvTitle, 'mega')) {
                        continue;
                    }
                    if (! preg_match('/blog|pdrain|pixel|filedon|vidhide|yourupload|okru|mp4upload|nakama|premium|wibu/i', $srvTitle)) {
                        continue;
                    }
                    $probes++;
                    $srvRes = $this->fetchJson("{$this->base}/anime/samehadaku/server/".rawurlencode($srvId));
                    $embedUrl = trim((string) ($srvRes['data']['url'] ?? $srvRes['url'] ?? ''));
                    if ($embedUrl !== '' && ! isset($seenEmbeds[$embedUrl])) {
                        $seenEmbeds[$embedUrl] = true;
                        $this->extractFromEmbedUrl($embedUrl, $qLabel, $fetcher, $addSource);
                        foreach ($sources as $sItem) {
                            if ($this->embedQualityRank((string) ($sItem['quality'] ?? '')) >= 720) {
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank((string) ($b['quality'] ?? '')) <=> $this->embedQualityRank((string) ($a['quality'] ?? '')));

        $isHls = ! empty($sources[0]['isM3U8']);
        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => $isHls ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $sources[0]['referer'] ?? null,
            'intro' => null,
            'outro' => null,
            'provider' => 'sankavollerei',
            'server' => 'sankavollerei-samehadaku',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /* =====================================================================
     * 4. AnimeKompi (`/anime/animekompi/*`) — 720p YourUpload + classics
     * ===================================================================== */

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function animeKompiEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'sk_kompi_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $queries = $titles;
        $bestSlug = null;
        $bestScore = 0.0;

        foreach (array_slice($queries, 0, 2) as $query) {
            if ($this->isRateLimited()) {
                break;
            }
            $res = $this->fetchJson("{$this->base}/anime/animekompi/search?q=".rawurlencode($query));
            if ($res === null) {
                break;
            }
            $items = $res['data'] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $slug = trim((string) ($item['slug'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                if ($slug === '' || $title === '' || preg_match('/\bbatch\b/i', $title)) {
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

        if ($bestSlug === null || $bestScore < 0.65) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $detail = $this->fetchJson("{$this->base}/anime/animekompi/detail/".rawurlencode($bestSlug));
        $list = $detail['data']['episodes'] ?? [];
        if (! is_array($list) || empty($list)) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $out = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $epSlug = trim((string) ($row['slug'] ?? ''));
            if ($epSlug === '' || str_contains(strtolower($epSlug), 'batch')) {
                continue;
            }
            $epTitle = trim((string) ($row['title'] ?? ''));
            $num = (int) ($row['num'] ?? $row['episode'] ?? 0);
            if ($num < 1 && preg_match('/(?:episode|eps?)[-\s]*(\d+)/i', $epTitle !== '' ? $epTitle : $epSlug, $m)) {
                $num = (int) $m[1];
            }
            if ($num < 1) {
                continue;
            }
            $out[$num] = [
                'id' => 'sk|animekompi|'.$epSlug,
                'number' => $num,
                'title' => $epTitle,
                'image' => null,
                'duration' => null,
            ];
        }

        ksort($out);
        $episodes = array_values($out);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveAnimeKompiEpisode(string $episodeSlug): ?array
    {
        $cacheKey = 'sk_kompi_stream_v1_'.md5($episodeSlug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $res = $this->fetchJson("{$this->base}/anime/animekompi/episode/".rawurlencode($episodeSlug));
        $data = $res['data'] ?? $res;
        if (! is_array($data)) {
            return null;
        }

        $sources = [];
        $seenUrls = [];
        $fetcher = fn (string $u, array $h = []): ?string => $this->fetchRaw($u, $h);
        $addSource = static function (array $src) use (&$sources, &$seenUrls): void {
            $u = trim((string) ($src['url'] ?? ''));
            if ($u === '' || isset($seenUrls[$u])) {
                return;
            }
            $seenUrls[$u] = true;
            $sources[] = $src;
        };

        $mirrors = array_merge(
            is_array($data['mirrors'] ?? null) ? $data['mirrors'] : [],
            is_array($data['sources'] ?? null) ? $data['sources'] : []
        );

        usort($mirrors, function ($a, $b): int {
            $la = (string) ($a['name'] ?? $a['label'] ?? $a['quality'] ?? '');
            $lb = (string) ($b['name'] ?? $b['label'] ?? $b['quality'] ?? '');

            return $this->embedQualityRank($lb) <=> $this->embedQualityRank($la);
        });

        $probes = 0;
        $seenEmbeds = [];
        foreach ($mirrors as $mirror) {
            if (! is_array($mirror) || $probes >= 3) {
                break;
            }
            $u = trim((string) ($mirror['url'] ?? ''));
            if ($u === '' || ! str_starts_with($u, 'http') || isset($seenEmbeds[$u])) {
                continue;
            }
            $label = (string) ($mirror['name'] ?? $mirror['label'] ?? $mirror['quality'] ?? '720p');
            $qHint = preg_match('/(\d{3,4}p)/i', $label, $qm) ? strtolower($qm[1]) : '720p';
            $lower = strtolower($u);
            if (! preg_match('/blogger\.com\/video\.g|yourupload\.com\/|pixeldrain\.com\/|filedon\.co\//i', $lower)) {
                continue;
            }
            $seenEmbeds[$u] = true;
            $probes++;
            $this->extractFromEmbedUrl($u, $qHint, $fetcher, $addSource, 'https://v11.animekompi.sbs/');
            if (! empty($sources)) {
                foreach ($sources as $sItem) {
                    if ($this->embedQualityRank((string) ($sItem['quality'] ?? '')) >= 720) {
                        break 2;
                    }
                }
            }
        }

        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank((string) ($b['quality'] ?? '')) <=> $this->embedQualityRank((string) ($a['quality'] ?? '')));

        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => ! empty($sources[0]['isM3U8']) ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $sources[0]['referer'] ?? null,
            'intro' => null,
            'outro' => null,
            'provider' => 'sankavollerei',
            'server' => 'sankavollerei-animekompi',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /* =====================================================================
     * 5. AnimeIndo Stream (`/anime/stream/*`) — HLS + YourUpload fallback
     * ===================================================================== */

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function streamApiEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'sk_stream_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $bestSlug = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            if ($this->isRateLimited()) {
                break;
            }
            $res = $this->fetchJson("{$this->base}/anime/stream/search/".rawurlencode($query));
            if ($res === null) {
                break;
            }
            $items = $res['data'] ?? [];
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

        if ($bestSlug === null || $bestScore < 0.60) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $detail = $this->fetchJson("{$this->base}/anime/stream/anime/".rawurlencode($bestSlug));
        $epList = $detail['data']['episodes'] ?? $detail['data']['episode_list'] ?? [];
        if (! is_array($epList) || empty($epList)) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $out = [];
        foreach ($epList as $row) {
            if (! is_array($row)) {
                continue;
            }
            $epSlug = trim((string) ($row['eps_slug'] ?? $row['slug'] ?? ''));
            $epTitle = (string) ($row['eps_title'] ?? $row['title'] ?? '');
            $num = 0;
            if (isset($row['episode']) && is_numeric($row['episode'])) {
                $num = (int) $row['episode'];
            } elseif (preg_match('/(?:episode|eps?)[-\s]*(\d+)/i', $epTitle !== '' ? $epTitle : $epSlug, $m)) {
                $num = (int) $m[1];
            }
            if ($epSlug === '' || $num < 1) {
                continue;
            }
            $out[$num] = [
                'id' => 'sk|stream|'.$epSlug,
                'number' => $num,
                'title' => $epTitle,
                'image' => null,
                'duration' => null,
            ];
        }

        ksort($out);
        $episodes = array_values($out);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveStreamApiEpisode(string $episodeSlug): ?array
    {
        $cacheKey = 'sk_stream_ep_v2_'.md5($episodeSlug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $res = $this->fetchJson("{$this->base}/anime/stream/episode/".rawurlencode($episodeSlug));
        $links = $res['data']['stream_links'] ?? [];
        if (! is_array($links) || empty($links)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $sources = [];
        $seenUrls = [];
        $fetcher = fn (string $u, array $h = []): ?string => $this->fetchRaw($u, $h);
        $addSource = static function (array $src) use (&$sources, &$seenUrls): void {
            $u = trim((string) ($src['url'] ?? ''));
            if ($u === '' || isset($seenUrls[$u])) {
                return;
            }
            $seenUrls[$u] = true;
            $sources[] = $src;
        };

        $probes = 0;
        $seenEmbeds = [];
        foreach ($links as $link) {
            if (! is_array($link) || $probes >= 3) {
                break;
            }
            $url = trim((string) ($link['url'] ?? ''));
            if ($url === '' || isset($seenEmbeds[$url])) {
                continue;
            }
            $seenEmbeds[$url] = true;
            $probes++;
            $this->extractFromEmbedUrl($url, '480p', $fetcher, $addSource, 'https://anime-indo.lol/');
            if (! empty($sources)) {
                break;
            }
        }

        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank((string) ($b['quality'] ?? '')) <=> $this->embedQualityRank((string) ($a['quality'] ?? '')));

        $isHls = ! empty($sources[0]['isM3U8']);
        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => $isHls ? 'hls' : 'mp4',
            'embed' => null,
            'referer' => $sources[0]['referer'] ?? null,
            'intro' => null,
            'outro' => null,
            'provider' => 'sankavollerei',
            'server' => 'sankavollerei-stream',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * Dispatch a discovered embed URL to the right lightweight extractor.
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @param  callable(array<string, mixed>): void  $addSource
     */
    protected function extractFromEmbedUrl(
        string $embedUrl,
        string $qualityHint,
        callable $fetcher,
        callable $addSource,
        string $referer = 'https://samehadaku.casa/'
    ): void {
        $lower = strtolower($embedUrl);

        if (str_contains($lower, 'blogger.com/video.g')) {
            foreach ($this->extractBloggerMp4s($embedUrl, $fetcher) as $src) {
                $addSource($src);
            }

            return;
        }

        if (str_contains($lower, 'desustream.net/dstream/ondesu/')) {
            foreach ($this->extractOndesuHdMp4s($embedUrl, $fetcher, $referer) as $src) {
                $addSource($src);
            }

            return;
        }

        if (str_contains($lower, 'filedon.co/')) {
            $fd = $this->extractFiledonMp4($embedUrl, $fetcher, $qualityHint);
            if ($fd !== null) {
                $addSource($fd);
            }

            return;
        }

        if (str_contains($lower, 'xtwap.top/hls.php')) {
            $hls = $this->extractXtwapHls($embedUrl, $referer, $fetcher);
            if ($hls !== null) {
                $addSource($hls);
            }

            return;
        }

        if (str_contains($lower, 'pixeldrain.com/')) {
            $pd = $this->extractPixeldrainMp4($embedUrl, $qualityHint);
            if ($pd !== null) {
                $addSource($pd);
            }

            return;
        }

        if (str_contains($lower, 'ok.ru/')) {
            foreach ($this->extractOkRuStreams($embedUrl, $fetcher) as $src) {
                $addSource($src);
            }

            return;
        }

        if (str_contains($lower, 'yourupload.com/')) {
            $yu = $this->extractYourUploadMp4($embedUrl, $referer, $fetcher, $qualityHint);
            if ($yu !== null) {
                $addSource($yu);
            }

            return;
        }

        if (preg_match('/vidhide|filelions|streamwish|filemoon|mp4upload/i', $lower)) {
            $packed = $this->extractPackedStream($embedUrl, $referer, $fetcher, $qualityHint);
            if ($packed !== null) {
                $addSource($packed);
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchJson(string $url): ?array
    {
        $raw = $this->fetchRaw($url, ['Accept: application/json']);
        if ($raw === null) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<int, string>  $headers
     */
    protected function fetchRaw(string $url, array $headers = []): ?string
    {
        $isApiHost = $this->base !== null && str_starts_with($url, $this->base);
        if ($isApiHost && $this->isRateLimited()) {
            return null;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($code === 429 && $isApiHost) {
            $this->rateLimited = true;
            $this->lastError = 'http_429';
            Cache::put(self::RATE_LIMIT_CACHE_KEY, 1, 15);
            Log::debug("Sankavollerei rate-limited (429): {$url}");

            return null;
        }

        if ($body === false || $code < 200 || $code >= 400) {
            $this->lastError = $code > 0 ? "http_{$code}" : ($err ?: 'curl_err');
            Log::debug("Sankavollerei request failed ({$this->lastError}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
