<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * AnoBoy (https://anoboy.art): fast (~190ms) non-Cloudflare Indonesian
 * burned-in anime source returning multi-quality (360p/480p/720p) Blogger MP4s.
 *
 * Episode references: ab|{encodedEpisodePath}|{episodeNumber}
 */
class AnoBoySource
{
    use MatchesTitles;
    use ResolvesVideoEmbeds;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    protected ?string $base;

    protected ?string $lastError = null;

    public function __construct()
    {
        $base = trim((string) env('ANOBOY_URL', 'https://anoboy.art'));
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

        $epMap = $this->searchEpisodeMap($anime);
        if (empty($epMap)) {
            return [];
        }

        $out = [];
        foreach ($epMap as $number => $url) {
            $out[] = [
                'id' => 'ab|'.rawurlencode($url).'|'.$number,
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

        $parts = explode('|', $reference, 3);
        if (count($parts) < 3 || $parts[0] !== 'ab') {
            return null;
        }

        $url = rawurldecode($parts[1]);
        if ($url === '' || ! str_starts_with($url, 'http')) {
            return null;
        }

        return $this->resolveEpisodePage($url);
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

        $this->lastError = null;
        $epMap = $this->searchEpisodeMap($anime);
        $url = $epMap[$number] ?? ($this->lastError === null ? $this->searchSpecificEpisode($anime, $number) : null);
        if ($url === null) {
            return null;
        }

        return $this->resolveEpisodePage($url);
    }

    /**
     * Targeted search for a specific episode when general search only returns
     * the latest season/episodes on page 1.
     *
     * @param  array<string, mixed>  $anime
     */
    protected function searchSpecificEpisode(array $anime, int $number): ?string
    {
        $titles = $this->titleCandidates($anime, 1);
        if (empty($titles)) {
            return null;
        }

        $query = $titles[0].' episode '.$number;
        $html = $this->fetch($this->base.'/?s='.rawurlencode($query));
        if ($html === null) {
            return null;
        }

        if (! preg_match_all('#<a[^>]+href="(https?://[^"]*anoboy\.[^/]+/[^"]+)"[^>]*title="([^"]+)"#i', $html, $matches, PREG_SET_ORDER)) {
            return null;
        }

        $allTitles = $this->titleCandidates($anime, 3);
        $bestUrl = null;
        $bestScore = 0.0;

        foreach ($matches as $row) {
            $href = trim($row[1]);
            $rawTitle = trim(html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (! preg_match('/\bepisode\s*(\d+)\b/i', $rawTitle, $epMatch) || (int) $epMatch[1] !== $number) {
                continue;
            }
            $seriesName = trim((string) preg_replace('/\bepisode\s*\d+.*$/i', '', $rawTitle));
            $score = 0.0;
            foreach ($allTitles as $cand) {
                $s = $this->adjustForSeason($cand, $seriesName, $this->titleScore($cand, $seriesName));
                if ($s > $score) {
                    $score = $s;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestUrl = $href;
            }
        }

        return $bestScore >= 0.65 ? $bestUrl : null;
    }

    /**
     * Search AnoBoy and return matching episode URLs keyed by episode number.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, string>
     */
    protected function searchEpisodeMap(array $anime): array
    {
        $titles = $this->titleCandidates($anime, 2);
        if (empty($titles)) {
            return [];
        }

        $cacheKey = 'anoboy_eps_v1_'.md5(implode('|', $titles));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $episodes = [];

        foreach ($titles as $query) {
            $html = $this->fetch($this->base.'/?s='.rawurlencode($query));
            if ($html === null) {
                break;
            }

            if (! preg_match_all('#<a[^>]+href="(https?://[^"]*anoboy\.[^/]+/[^"]+)"[^>]*title="([^"]+)"#i', $html, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $row) {
                $href = trim($row[1]);
                $rawTitle = trim(html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (! preg_match('/\bepisode\s*(\d+)\b/i', $rawTitle, $epMatch)) {
                    continue;
                }
                $epNum = (int) $epMatch[1];
                if ($epNum < 1 || isset($episodes[$epNum])) {
                    continue;
                }

                // Strip "Episode N ..." suffix before title similarity scoring
                $seriesName = trim((string) preg_replace('/\bepisode\s*\d+.*$/i', '', $rawTitle));
                $score = 0.0;
                foreach ($titles as $cand) {
                    $s = $this->adjustForSeason($cand, $seriesName, $this->titleScore($cand, $seriesName));
                    if ($s > $score) {
                        $score = $s;
                    }
                }

                if ($score >= 0.65) {
                    $episodes[$epNum] = $href;
                }
            }

            if (! empty($episodes)) {
                break;
            }
        }

        ksort($episodes);
        Cache::put($cacheKey, $episodes, ! empty($episodes) ? 7200 : 300);

        return $episodes;
    }

    /**
     * Extract Blogger multi-quality MP4 tokens from an AnoBoy episode page.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveEpisodePage(string $episodeUrl): ?array
    {
        $cacheKey = 'anoboy_stream_v1_'.md5($episodeUrl);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $html = $this->fetch($episodeUrl);
        if ($html === null) {
            return null;
        }

        $tokens = $this->extractBloggerTokens($html);
        if (empty($tokens)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $fetcher = fn (string $u, array $h = []): ?string => $this->fetch($u, $h);
        $sources = [];
        $seenQualities = [];

        foreach (array_slice($tokens, 0, 3) as $token) {
            $bloggerUrl = 'https://www.blogger.com/video.g?token='.rawurlencode($token);
            foreach ($this->extractBloggerMp4s($bloggerUrl, $fetcher) as $src) {
                $q = strtolower((string) ($src['quality'] ?? 'auto'));
                if (isset($seenQualities[$q])) {
                    continue;
                }
                $seenQualities[$q] = true;
                $sources[] = $src;
            }
            if (isset($seenQualities['720p']) && isset($seenQualities['360p'])) {
                break;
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
            'kind' => 'mp4',
            'embed' => null,
            'referer' => null,
            'intro' => null,
            'outro' => null,
            'provider' => 'anoboy',
            'server' => 'anoboy',
            'hard_sub_lang' => 'id',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * @return array<int, string>
     */
    public function extractBloggerTokens(string $html): array
    {
        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $tokens = [];

        if (preg_match_all('#(?:adsbatch\d*\.php\?url=|blogger\.com/video\.g\?token=)([A-Za-z0-9_-]{30,})#i', $decoded, $m)) {
            foreach ($m[1] as $tok) {
                $tok = trim($tok);
                if ($tok !== '' && ! in_array($tok, $tokens, true)) {
                    $tokens[] = $tok;
                }
            }
        }

        return $tokens;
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
            CURLOPT_TIMEOUT => 3,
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
            Log::debug("AnoBoy request failed ({$this->lastError}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
