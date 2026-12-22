<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sankavollerei Anime REST API (https://www.sankavollerei.web.id):
 * Fast Indonesian burned-in anime aggregator exposing clean JSON endpoints
 * for both Samehadaku (multi-quality 480p/720p/1080p Blogger/Vidhide) and
 * AnimeIndo Stream (direct HLS .m3u8 via xtwap + MP4Upload fallback).
 *
 * Episode references:
 *   sk|samehadaku|{episodeId}
 *   sk|stream|{episodeSlug}
 */
class SankavollereiSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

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

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function episodesFor(array $anime): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $eps = $this->samehadakuEpisodes($anime);
        if (! empty($eps)) {
            return $eps;
        }

        return $this->streamApiEpisodes($anime);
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

        return $parts[1] === 'samehadaku'
            ? $this->resolveSamehadakuEpisode($parts[2])
            : $this->resolveStreamApiEpisode($parts[2]);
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

        // 1. Try Samehadaku JSON route first (multi-quality 480p/720p/1080p MP4)
        $sameEps = $this->samehadakuEpisodes($anime);
        foreach ($sameEps as $ep) {
            if ((int) ($ep['number'] ?? 0) === $number) {
                $stream = $this->streamFor((string) $ep['id']);
                if ($stream !== null) {
                    return $stream;
                }
                break;
            }
        }

        // 2. Fallback to AnimeIndo Stream JSON route (direct HLS .m3u8)
        $streamEps = $this->streamApiEpisodes($anime);
        foreach ($streamEps as $ep) {
            if ((int) ($ep['number'] ?? 0) === $number) {
                return $this->streamFor((string) $ep['id']);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function samehadakuEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 3);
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
            $res = $this->fetchJson("{$this->base}/anime/samehadaku/search?q=".rawurlencode($query));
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

        // 1. Default streaming URL if it's already Blogger/Pixeldrain/OK.ru
        $defaultUrl = trim((string) ($data['defaultStreamingUrl'] ?? ''));
        if ($defaultUrl !== '') {
            $this->extractFromEmbedUrl($defaultUrl, '720p', $fetcher, $addSource);
        }

        // 2. Walk quality server groups (preferring 1080p, 720p, 480p, skipping Mega/iframe-only)
        $qualities = $data['server']['qualities'] ?? [];
        if (is_array($qualities)) {
            usort($qualities, fn ($a, $b) => $this->embedQualityRank((string) ($b['title'] ?? '')) <=> $this->embedQualityRank((string) ($a['title'] ?? '')));

            $probes = 0;
            foreach ($qualities as $group) {
                if (! is_array($group) || $probes >= 5) {
                    break;
                }
                $qLabel = strtolower(trim((string) ($group['title'] ?? '720p')));
                foreach ((array) ($group['serverList'] ?? []) as $srv) {
                    if (! is_array($srv) || $probes >= 5) {
                        break;
                    }
                    $srvTitle = strtolower((string) ($srv['title'] ?? ''));
                    $srvId = trim((string) ($srv['serverId'] ?? ''));
                    if ($srvId === '' || str_contains($srvTitle, 'mega')) {
                        continue;
                    }
                    // Prioritize fast, resolvable hosts
                    if (! preg_match('/blog|pdrain|pixel|vidhide|yourupload|okru|mp4upload|nakama|premium|wibu/i', $srvTitle)) {
                        continue;
                    }
                    $probes++;
                    $srvRes = $this->fetchJson("{$this->base}/anime/samehadaku/server/".rawurlencode($srvId));
                    $embedUrl = trim((string) ($srvRes['data']['url'] ?? $srvRes['url'] ?? ''));
                    if ($embedUrl !== '') {
                        $this->extractFromEmbedUrl($embedUrl, $qLabel, $fetcher, $addSource);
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

    /**
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    protected function streamApiEpisodes(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 3);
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
            $res = $this->fetchJson("{$this->base}/anime/stream/search/".rawurlencode($query));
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
        $cacheKey = 'sk_stream_ep_v1_'.md5($episodeSlug);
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

        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }
            $url = trim((string) ($link['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $this->extractFromEmbedUrl($url, '720p', $fetcher, $addSource, 'https://anime-indo.lol/');
            if (! empty($sources)) {
                break;
            }
        }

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
        string $referer = 'https://samehadaku.email/'
    ): void {
        $lower = strtolower($embedUrl);

        if (str_contains($lower, 'blogger.com/video.g')) {
            foreach ($this->extractBloggerMp4s($embedUrl, $fetcher) as $src) {
                $addSource($src);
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
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            $this->lastError = $code > 0 ? "http_{$code}" : ($err ?: 'curl_err');
            Log::debug("Sankavollerei request failed ({$this->lastError}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
