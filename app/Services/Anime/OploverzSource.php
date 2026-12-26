<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Oploverz: Indonesian hard-subtitled MP4 playback (non-Cloudflare catalogue).
 *
 * Oploverz uses a clean WordPress AnimeStream layout without Cloudflare bot
 * challenges. Episode pages expose base64-encoded <option> mirror embeds
 * (primarily Blogger video.g -> direct GoogleVideo MP4, plus YourUpload /
 * direct MP4 mirrors).
 *
 * Flow:
 *   /?s={title}                         -> derive the series slug
 *   /anime/{slug}/                      -> episode page URLs
 *   /{slug}-episode-{n}-.../            -> base64 mirrors -> direct MP4
 *
 * Episode references look like: op|{slug}|{episodeNumber}
 */
class OploverzSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct()
    {
        $base = trim((string) env('OPLOVERZ_URL', 'https://oploverz.am'));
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
                'id' => 'op|'.$slug.'|'.$number,
                'number' => (int) $number,
                'title' => '',
                'image' => null,
                'duration' => null,
            ];
        }

        return $out;
    }

    /**
     * Resolve an "op|{slug}|{number}" reference.
     *
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference);
        if (count($parts) < 3 || $parts[0] !== 'op') {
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
            $this->lastError = 'no_ep:'.$slug.':'.count($episodes);

            return null;
        }

        $stream = $this->resolveEpisode($episodeUrl, $slug);
        if ($stream === null) {
            $this->lastError = 'no_mp4:'.$slug;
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

        $cacheKey = 'oploverz_slug_v3_'.md5(strtolower(implode('|', $titles)));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $bestSlug = null;
        $bestScore = 0.0;

        foreach (array_slice($titles, 0, 2) as $title) {
            $this->lastError = null;
            $candidates = $this->searchSeries($title);
            if (empty($candidates) && $this->lastError !== null) {
                break;
            }
            foreach ($candidates as $cand) {
                $score = 0.0;
                foreach ($titles as $t) {
                    $s = $this->adjustForSeason($t, $cand['title'], $this->titleScore($t, $cand['title']));
                    if ($s > $score) {
                        $score = $s;
                    }
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestSlug = $cand['slug'];
                }
            }
            if ($bestScore >= 0.95) {
                break;
            }
        }

        if ($bestScore < 0.6) {
            $bestSlug = null;
        }

        Cache::put($cacheKey, $bestSlug ?? '', $bestSlug !== null ? 86400 : 1800);

        return $bestSlug;
    }

    /**
     * @return array<int, array{slug: string, title: string}>
     */
    protected function searchSeries(string $query): array
    {
        $html = $this->fetch($this->base.'/?s='.rawurlencode($query));
        if ($html === null || $html === '') {
            return [];
        }

        $found = [];
        $hostPattern = preg_quote((string) parse_url((string) $this->base, PHP_URL_HOST), '#');

        if (preg_match_all(
            '#<a[^>]+href="https?://'.$hostPattern.'/anime/([a-z0-9\-]+)/?"[^>]*title="([^"]+)"#i',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $row) {
                $slug = strtolower(trim($row[1]));
                $title = html_entity_decode(trim($row[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($slug !== '' && $title !== '' && ! isset($found[$slug])) {
                    $found[$slug] = ['slug' => $slug, 'title' => $title];
                }
            }
        }

        if (empty($found) && preg_match_all(
            '#<a[^>]+href="https?://'.$hostPattern.'/anime/([a-z0-9\-]+)/?"[^>]*>(.*?)</a>#is',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $row) {
                $slug = strtolower(trim($row[1]));
                $title = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
                if ($slug !== '' && $title !== '' && ! isset($found[$slug])) {
                    $found[$slug] = ['slug' => $slug, 'title' => $title];
                }
            }
        }

        return array_values($found);
    }

    /**
     * @return array<int, string> Map of episodeNumber => absolute episode URL
     */
    protected function seriesEpisodes(string $slug): array
    {
        $cacheKey = 'oploverz_eps_v1_'.md5($slug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $html = $this->fetch($this->base.'/anime/'.$slug.'/');
        if ($html === null || $html === '') {
            return [];
        }

        $episodes = [];
        $hostPattern = preg_quote((string) parse_url((string) $this->base, PHP_URL_HOST), '#');

        if (preg_match_all(
            '#href="(https?://'.$hostPattern.'/([a-z0-9\-]+episode-[0-9]+[^"]*))"#i',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $row) {
                $epUrl = html_entity_decode($row[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $path = strtolower($row[2]);
                if (preg_match('/\b(ova|oad|special|sp|batch|movie|trailer|pv)\b/', $path)) {
                    continue;
                }
                if (preg_match('/episode-(\d+)/', $path, $numMatch)) {
                    $num = (int) $numMatch[1];
                    if ($num >= 1 && ! isset($episodes[$num])) {
                        $episodes[$num] = $epUrl;
                    }
                }
            }
        }

        ksort($episodes);

        if (! empty($episodes)) {
            Cache::put($cacheKey, $episodes, 21600);
        }

        return $episodes;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveEpisode(string $url, string $slug): ?array
    {
        $cacheKey = 'oploverz_stream_v1_'.md5($url);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $html = $this->fetch($url, ['Referer: '.$this->base.'/anime/'.$slug.'/']);
        if ($html === null || $html === '') {
            return null;
        }

        $embedCandidates = $this->extractEmbedUrls($html);
        $sources = [];
        $seen = [];
        $fetcher = fn (string $target, array $headers = []) => $this->fetch($target, $headers);

        // 1. Direct MP4 URLs inside decoded options
        foreach ($embedCandidates as $candidate) {
            if (preg_match('#^https?://[^\s"\'<>]+\.mp4(?:\?[^\s"\'<>]*)?$#i', $candidate)) {
                $seen[$candidate] = true;
                $sources[] = [
                    'url' => $candidate,
                    'quality' => $this->qualityFromText($candidate),
                    'isM3U8' => false,
                    'referer' => $url,
                ];
            }
        }

        // 2. Blogger (direct GoogleVideo MP4, works cleanly from Vercel IPs)
        foreach ($embedCandidates as $candidate) {
            if (! str_contains(strtolower($candidate), 'blogger.com/video.g')) {
                continue;
            }
            foreach ($this->extractBloggerMp4s($candidate, $fetcher) as $entry) {
                if (! isset($seen[$entry['url']])) {
                    $seen[$entry['url']] = true;
                    $sources[] = $entry;
                }
            }
            if (! empty($sources)) {
                break;
            }
        }

        // 3. YourUpload fallback (720p MP4)
        if (empty($sources)) {
            foreach ($embedCandidates as $candidate) {
                if (! str_contains(strtolower($candidate), 'yourupload.com/embed/')) {
                    continue;
                }
                $yu = $this->extractYourUploadMp4($candidate, $url, $fetcher);
                if ($yu !== null && ! isset($seen[$yu['url']])) {
                    $seen[$yu['url']] = true;
                    $sources[] = $yu;
                    break;
                }
            }
        }

        if (empty($sources)) {
            return null;
        }

        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => 'mp4',
            'embed' => null,
            'referer' => $url,
            'intro' => null,
            'outro' => null,
            'provider' => 'oploverz',
            'hard_sub' => true,
            'hard_sub_lang' => 'id',
            'proxy_file' => true,
        ];

        Cache::put($cacheKey, $stream, 3600);

        return $stream;
    }

    /**
     * Extract embed/video URLs from base64 <option> tags and direct <iframe> tags.
     *
     * @return array<int, string>
     */
    protected function extractEmbedUrls(string $html): array
    {
        $urls = [];

        if (preg_match_all('#<option[^>]+value="([^"]+)"#i', $html, $matches)) {
            foreach ($matches[1] as $raw) {
                $raw = trim($raw);
                if ($raw === '' || strlen($raw) < 12) {
                    continue;
                }
                $decoded = base64_decode($raw, true);
                if (! is_string($decoded) || $decoded === '') {
                    continue;
                }
                if (preg_match('#(?:src|href)=["\'](https?://[^"\']+)["\']#i', $decoded, $m)) {
                    $urls[] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                } elseif (preg_match('#^https?://\S+$#i', trim($decoded))) {
                    $urls[] = trim($decoded);
                }
            }
        }

        if (preg_match_all('#<iframe[^>]+src=["\'](https?://[^"\']+)["\']#i', $html, $matches)) {
            foreach ($matches[1] as $src) {
                $urls[] = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return array_values(array_unique($urls));
    }

    protected function qualityFromText(string $text): string
    {
        if (preg_match('/(1080|720|480|360)p/i', $text, $m)) {
            return strtolower($m[1].'p');
        }

        return '720p';
    }

    /**
     * @param  array<int, string>  $headers
     */
    protected function fetch(string $url, array $headers = []): ?string
    {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 4,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => self::UA,
                CURLOPT_HTTPHEADER => array_merge(['Accept: text/html,application/xhtml+xml,*/*;q=0.8'], $headers),
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (! is_string($body) || $body === '' || $code >= 400) {
                $this->lastError = $code > 0 ? 'http_'.$code : 'curl_err';

                return null;
            }

            return $body;
        } catch (\Throwable $e) {
            Log::debug('OploverzSource fetch failed: '.$e->getMessage(), ['url' => $url]);

            return null;
        }
    }
}
