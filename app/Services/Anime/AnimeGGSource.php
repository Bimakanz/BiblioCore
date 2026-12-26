<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * AnimeGG: English burned-in multi-quality MP4 source (360p/480p/720p/1080p).
 *
 * Flow:
 *   GET /search/?q={query}      -> href="/series/{slug}"
 *   GET /series/{slug}          -> href="/{slug}-episode-{n}"
 *   GET /{slug}-episode-{n}     -> iframe src="/embed/{embedId}"
 *   GET /embed/{embedId}        -> videoSources = [{file:"/play/.../video.mp4", label:"1080p"}, ...]
 *
 * Episode references: ag|{slug}|{episodeNumber}
 */
class AnimeGGSource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct()
    {
        $base = trim((string) env('ANIMEGG_URL', 'https://www.animegg.org'));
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

        $slug = $this->resolveSlug($anime);
        if ($slug === null) {
            return [];
        }

        $episodes = $this->episodeMap($slug);
        if (empty($episodes)) {
            return [];
        }

        $out = [];
        foreach ($episodes as $number => $path) {
            $out[] = [
                'id' => 'ag|'.$slug.'|'.$number,
                'number' => (int) $number,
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
        if (count($parts) < 3 || $parts[0] !== 'ag') {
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
     * @param  array<string, mixed>  $anime
     */
    protected function resolveSlug(array $anime): ?string
    {
        $titles = $this->titleCandidates($anime, 3);
        if (empty($titles)) {
            return null;
        }

        $cacheKey = 'animegg_slug_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $bestSlug = null;
        $bestScore = 0.0;

        foreach ($titles as $query) {
            $html = $this->fetch($this->base.'/search/?q='.rawurlencode($query));
            if ($html === null) {
                // Host timed out or blocked; don't burn 10+ more seconds retrying it.
                break;
            }

            if (! preg_match_all('#<a[^>]+href="(/series/([a-z0-9-]+))"[^>]*>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER)) {
                continue;
            }

            $seen = [];
            foreach ($matches as $row) {
                $slug = strtolower(trim($row[2]));
                if ($slug === '' || isset($seen[$slug])) {
                    continue;
                }
                $seen[$slug] = true;

                $label = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($row[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
                if ($label === '') {
                    $label = str_replace('-', ' ', $slug);
                }

                $score = 0.0;
                foreach ($titles as $candidateTitle) {
                    $s = $this->adjustForSeason($candidateTitle, $label, $this->titleScore($candidateTitle, $label));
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
        $cacheKey = 'animegg_eps_v1_'.md5($slug);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $html = $this->fetch($this->base.'/series/'.$slug);
        if ($html === null) {
            return [];
        }

        $episodes = [];
        $quotedSlug = preg_quote($slug, '#');
        if (preg_match_all('#href="(/' . $quotedSlug . '-episode-(\d+)[^"]*)"#i', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $row) {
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
    protected function resolveEpisode(string $slug, int $number, string $episodePath): ?array
    {
        $cacheKey = 'animegg_stream_v1_'.md5($slug.'|'.$number);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $epHtml = $this->fetch($this->base.$episodePath);
        if ($epHtml === null) {
            return null;
        }

        if (! preg_match('#<iframe[^>]+src="(/embed/[A-Za-z0-9_-]+)"#i', $epHtml, $m)) {
            return null;
        }

        $embedUrl = $this->base.$m[1];
        $embedHtml = $this->fetch($embedUrl, ['Referer: '.$this->base.$episodePath]);
        if ($embedHtml === null) {
            return null;
        }

        $sources = $this->parseVideoSources($embedHtml, $embedUrl);
        if (empty($sources)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $stream = [
            'sources' => $sources,
            'subtitles' => [],
            'kind' => 'mp4',
            'embed' => null,
            'referer' => $embedUrl,
            'intro' => null,
            'outro' => null,
            'provider' => 'animegg',
            'server' => 'animegg',
            'hard_sub_lang' => 'en',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer: string}>
     */
    public function parseVideoSources(string $embedHtml, string $embedUrl): array
    {
        if (! preg_match('#videoSources\s*=\s*\[(.*?)\];#s', $embedHtml, $block)) {
            return [];
        }

        $sources = [];
        if (preg_match_all('#\{[^}]*file\s*:\s*["\']([^"\']+)["\'][^}]*label\s*:\s*["\']([^"\']+)["\'][^}]*\}#i', $block[1], $rows, PREG_SET_ORDER)) {
            foreach ($rows as $row) {
                $file = trim($row[1]);
                $label = strtolower(trim($row[2]));
                if ($file === '') {
                    continue;
                }
                if (str_starts_with($file, '/')) {
                    $file = $this->base.$file;
                }
                if (! str_starts_with($file, 'http')) {
                    continue;
                }
                $sources[] = [
                    'url' => $file,
                    'quality' => $label !== '' ? $label : 'auto',
                    'isM3U8' => str_contains(strtolower($file), '.m3u8'),
                    'referer' => $embedUrl,
                ];
            }
        }

        usort($sources, fn ($a, $b) => $this->embedQualityRank($b['quality']) <=> $this->embedQualityRank($a['quality']));

        return $sources;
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
                'Accept: text/html,application/xhtml+xml,*/*;q=0.8',
                'Referer: '.$this->base.'/',
            ], $headers),
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            $this->lastError = $code > 0 ? "http_{$code}" : ($err ?: 'curl_err');
            Log::debug("AnimeGG request failed ({$this->lastError}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
