<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Wajik Oploverz REST API (`https://wajik-anime-api.vercel.app/oploverz/*`):
 * Non-Cloudflare Indonesian burned-in HD (720p Filedon R2 MP4 + Blogger) API.
 *
 * Flow:
 *   1. GET /oploverz/search?q={query}  -> data.animeList[].{title, slug}
 *   2. GET /oploverz/anime/{slug}      -> data.details.episodeList[].{episode, href}
 *   3. GET /oploverz/episode/{epSlug}  -> data.details.download[] (MP4 720p/1080p Filedon)
 *                                         + data.details.streamingUrl (Blogger fallback)
 *
 * Episode references: wo|{epSlug}
 */
class WajikOploverzSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('WAJIK_API_URL', 'https://wajik-anime-api.vercel.app');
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

        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'wajik_op_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $slug = $this->findSlug($titles);
        if ($slug === null) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $detail = $this->fetchJson("{$this->base}/oploverz/anime/".rawurlencode($slug));
        $list = $detail['data']['details']['episodeList'] ?? $detail['data']['episodeList'] ?? [];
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
            if ($epSlug === '' && ! empty($row['href'])) {
                $path = trim((string) parse_url((string) $row['href'], PHP_URL_PATH), '/');
                $segments = explode('/', $path);
                $epSlug = trim((string) end($segments));
            }
            $num = (int) ($row['episode'] ?? 0);
            if ($num < 1 && preg_match('/(?:episode|eps?)[-\s]*(\d+)/i', (string) ($row['title'] ?? $epSlug), $m)) {
                $num = (int) $m[1];
            }
            if ($epSlug === '' || $num < 1) {
                continue;
            }
            $out[$num] = [
                'id' => 'wo|'.$epSlug,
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
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference, 2);
        if (count($parts) < 2 || $parts[0] !== 'wo') {
            return null;
        }

        return $this->resolveEpisode(trim($parts[1]));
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

        foreach ($this->episodesFor($anime) as $ep) {
            if ((int) ($ep['number'] ?? 0) === $number) {
                return $this->streamFor((string) $ep['id']);
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $titles
     */
    protected function findSlug(array $titles): ?string
    {
        $bestSlug = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            $res = $this->fetchJson("{$this->base}/oploverz/search?q=".rawurlencode($query));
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
                $slug = trim((string) ($item['slug'] ?? ''));
                if ($slug === '' && ! empty($item['href'])) {
                    $path = trim((string) parse_url((string) $item['href'], PHP_URL_PATH), '/');
                    $segments = explode('/', $path);
                    $slug = trim((string) end($segments));
                }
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

        return $bestScore >= 0.60 ? $bestSlug : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveEpisode(string $epSlug): ?array
    {
        if ($epSlug === '') {
            return null;
        }

        $cacheKey = 'wajik_op_stream_v1_'.md5($epSlug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $res = $this->fetchJson("{$this->base}/oploverz/episode/".rawurlencode($epSlug));
        $details = $res['data']['details'] ?? $res['data'] ?? null;
        if (! is_array($details)) {
            return null;
        }

        $sources = [];
        $seen = [];
        $fetcher = fn (string $u, array $h = []): ?string => $this->fetchRaw($u, $h);
        $addSource = static function (array $src) use (&$sources, &$seen): void {
            $u = trim((string) ($src['url'] ?? ''));
            if ($u === '' || isset($seen[$u])) {
                return;
            }
            $seen[$u] = true;
            $sources[] = $src;
        };

        // 1. Prefer MP4 download links (720p / 1080p Filedon or Pixeldrain)
        $downloads = is_array($details['download'] ?? null) ? $details['download'] : [];
        foreach ($downloads as $formatBlock) {
            if (! is_array($formatBlock)) {
                continue;
            }
            $fmt = strtolower(trim((string) ($formatBlock['title'] ?? '')));
            if ($fmt !== '' && str_contains($fmt, 'mkv')) {
                continue;
            }

            $qList = is_array($formatBlock['qualityList'] ?? null) ? $formatBlock['qualityList'] : [];
            usort($qList, fn ($a, $b) => $this->embedQualityRank((string) ($b['title'] ?? '')) <=> $this->embedQualityRank((string) ($a['title'] ?? '')));

            foreach ($qList as $qBlock) {
                if (! is_array($qBlock)) {
                    continue;
                }
                $qLabel = strtolower(trim((string) ($qBlock['title'] ?? '720p')));
                foreach ((array) ($qBlock['urlList'] ?? []) as $link) {
                    if (! is_array($link)) {
                        continue;
                    }
                    $href = trim((string) ($link['href'] ?? $link['url'] ?? ''));
                    if ($href === '') {
                        continue;
                    }
                    $lower = strtolower($href);
                    if (str_contains($lower, 'filedon.co/')) {
                        $fd = $this->extractFiledonMp4($href, $fetcher, $qLabel);
                        if ($fd !== null) {
                            $addSource($fd);
                        }
                    } elseif (str_contains($lower, 'pixeldrain.com/')) {
                        $pd = $this->extractPixeldrainMp4($href, $qLabel);
                        if ($pd !== null) {
                            $addSource($pd);
                        }
                    }
                }
            }
        }

        // 2. Fallback to streamingUrl (Blogger)
        $streamingUrl = trim((string) ($details['streamingUrl'] ?? ''));
        if ($streamingUrl !== '' && str_contains(strtolower($streamingUrl), 'blogger.com/video.g')) {
            foreach ($this->extractBloggerMp4s($streamingUrl, $fetcher) as $src) {
                $addSource($src);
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
            'provider' => 'wajik',
            'server' => 'wajik-oploverz',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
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
            CURLOPT_TIMEOUT => 3,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            $this->lastError = $code > 0 ? "http_{$code}" : ($err ?: 'curl_err');
            Log::debug("WajikOploverz request failed ({$this->lastError}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
