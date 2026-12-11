<?php

namespace App\Services\Manga\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kiryuu Indonesian Manga, Manhwa & Manhua provider (v7.kiryuu.to).
 *
 * Uses Kiryuu's public WordPress REST JSON search endpoint to resolve the
 * series slug quickly, then parses the series chapter list and chapter reader
 * CDN images (`cdn.kiryuu.io`).
 *
 * Chapter IDs use a stateless `kry_` + base64url(path) encoding so serverless
 * containers never fail on a cold cache when loading chapter pages.
 */
class KiryuuProvider
{
    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $configured = $baseUrl ?? (string) env('KIRYUU_BASE_URL', 'https://v7.kiryuu.to');
        $this->baseUrl = rtrim(trim($configured), '/') ?: 'https://v7.kiryuu.to';
    }

    /**
     * Fetch Indonesian chapters for a manga/manhwa/manhua title.
     *
     * @param  array<int, string>  $altTitles
     * @return array<int, array<string, mixed>>
     */
    public function getChapters(string $title, array $altTitles = []): array
    {
        $cacheKey = 'kiryuu_chapters_v1_' . md5(strtolower(trim($title)));

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $seriesUrl = $this->resolveSeriesUrl($title, $altTitles);
            if ($seriesUrl === null) {
                Cache::put($cacheKey, [], 600);

                return [];
            }

            $html = $this->request($seriesUrl);
            if ($html === null || $html === '') {
                return [];
            }

            $chapters = $this->parseSeriesChapters($html);
            if (! empty($chapters)) {
                Cache::put($cacheKey, $chapters, 43200);
            } else {
                Cache::put($cacheKey, [], 600);
            }

            return $chapters;
        } catch (\Throwable $e) {
            Log::warning('Kiryuu chapter fetch failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Fetch image pages for a Kiryuu chapter (`kry_{base64urlPath}`).
     *
     * @return array<string, mixed>|null
     */
    public function getChapterPages(string $chapterId): ?array
    {
        $cacheKey = 'kiryuu_pages_v1_' . md5($chapterId);

        return Cache::remember($cacheKey, 604800, function () use ($chapterId) {
            $path = $this->decodeChapterPath($chapterId);
            if ($path === null) {
                return null;
            }

            $url = $this->baseUrl . '/' . ltrim($path, '/');
            $html = $this->request($url);
            if ($html === null || $html === '') {
                return null;
            }

            $rawImgs = $this->parseChapterImages($html);
            if (empty($rawImgs)) {
                return null;
            }

            $pages = [];
            foreach ($rawImgs as $idx => $directUrl) {
                $proxyUrl = 'https://wsrv.nl/?url=' . urlencode($directUrl) . '&n=-1';
                $pages[] = [
                    'page' => $idx + 1,
                    'directUrl' => $directUrl,
                    'saverUrl' => $directUrl,
                    'proxyUrl' => $proxyUrl,
                    'proxySaverUrl' => $proxyUrl,
                ];
            }

            return [
                'chapterId' => $chapterId,
                'pages' => $pages,
            ];
        });
    }

    /**
     * Resolve the Kiryuu series page URL via WP REST JSON search.
     *
     * @param  array<int, string>  $altTitles
     */
    protected function resolveSeriesUrl(string $title, array $altTitles = []): ?string
    {
        $candidates = array_values(array_unique(array_filter(array_map(
            fn ($t) => trim((string) $t),
            array_merge([$title], array_slice($altTitles, 0, 2))
        ))));

        $bestUrl = null;
        $bestScore = 0.0;

        foreach (array_slice($candidates, 0, 2) as $query) {
            $apiUrl = $this->baseUrl
                . '/wp-json/wp/v2/manga?search=' . rawurlencode($query)
                . '&per_page=8&_fields=id,slug,link,title';

            $raw = $this->request($apiUrl, ['Accept: application/json']);
            if ($raw === null || $raw === '') {
                continue;
            }

            $items = json_decode($raw, true);
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $link = trim((string) ($item['link'] ?? ''));
                $itemTitle = html_entity_decode(
                    strip_tags((string) ($item['title']['rendered'] ?? '')),
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8'
                );
                if ($link === '' || $itemTitle === '') {
                    continue;
                }

                $score = $this->titleMatchScore($candidates, $itemTitle);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestUrl = $link;
                }
            }

            if ($bestScore >= 90.0) {
                break;
            }
        }

        return ($bestUrl !== null && $bestScore >= 65.0) ? $bestUrl : null;
    }

    /**
     * Parse chapter links from a Kiryuu series page HTML.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseSeriesChapters(string $html): array
    {
        $chapters = [];
        $seenNums = [];

        if (! preg_match_all(
            '#<a[^>]+href="(https?://[^/]+(/manga/[^/]+/chapter-[^"\']+))"#i',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            return [];
        }

        foreach ($matches as $row) {
            $path = (string) $row[2];
            $chapNum = null;

            if (preg_match('/\/chapter-(\d+(?:-\d+)?)(?:\.\d+)?\/?$/i', $path, $nm)) {
                // Kiryuu chapter slugs look like "chapter-1.147848/" (post ID suffix after dot)
                // or "chapter-10-5.147848/" (decimal chapter with hyphen).
                $rawNum = $nm[1];
                if (preg_match('/^(\d+)-(\d+)$/', $rawNum, $dm)) {
                    $chapNum = (ltrim($dm[1], '0') ?: '0') . '.' . $dm[2];
                } else {
                    $chapNum = ltrim($rawNum, '0') ?: '0';
                }
            } elseif (preg_match('/chapter-(\d+)/i', $path, $nm)) {
                $chapNum = ltrim($nm[1], '0') ?: '0';
            }

            if ($chapNum === null || isset($seenNums[$chapNum])) {
                continue;
            }
            $seenNums[$chapNum] = true;

            $id = $this->encodeChapterPath($path);
            $chapters[] = [
                'id' => $id,
                'chapter' => $chapNum,
                'title' => 'Chapter ' . $chapNum,
                'language' => 'id',
                'group' => 'Kiryuu',
                'provider' => 'Kiryuu',
                'publishAt' => 'Kiryuu Archive',
                'externalUrl' => null,
            ];
        }

        return $chapters;
    }

    /**
     * Extract manga reader image URLs from a Kiryuu chapter HTML page.
     *
     * @return array<int, string>
     */
    public function parseChapterImages(string $html): array
    {
        $imgs = [];
        if (preg_match_all(
            '#<img[^>]+(?:data-src|src)="(https?://[^"]+\.(?:jpg|jpeg|png|webp)(?:\?[^"]*)?)"#i',
            $html,
            $matches
        )) {
            foreach ($matches[1] as $url) {
                $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $lower = strtolower($url);
                if (
                    str_contains($lower, 'wp-content/uploads')
                    || str_contains($lower, 'logo')
                    || str_contains($lower, 'icon')
                    || str_contains($lower, 'avatar')
                    || str_contains($lower, 'banner')
                    || str_contains($lower, 'iklan')
                    || str_contains($lower, 'promo')
                    || str_contains($lower, 'gravatar')
                ) {
                    continue;
                }
                $imgs[] = $url;
            }
        }

        // Prefer CDN reader images when present so any stray theme thumbnails are excluded.
        $cdnImgs = array_values(array_filter(
            array_unique($imgs),
            fn (string $u) => str_contains(strtolower($u), 'cdn.kiryuu.') || str_contains(strtolower($u), '/imgsc/')
        ));

        return ! empty($cdnImgs) ? $cdnImgs : array_values(array_unique($imgs));
    }

    public function encodeChapterPath(string $path): string
    {
        $clean = '/' . ltrim(trim($path), '/');

        return 'kry_' . rtrim(strtr(base64_encode($clean), '+/', '-_'), '=');
    }

    public function decodeChapterPath(string $chapterId): ?string
    {
        if (! str_starts_with($chapterId, 'kry_')) {
            return null;
        }
        $payload = substr($chapterId, 4);
        $padded = strtr($payload, '-_', '+/') . str_repeat('=', (4 - strlen($payload) % 4) % 4);
        $decoded = base64_decode($padded, true);
        if ($decoded === false || ! str_starts_with($decoded, '/manga/')) {
            return null;
        }

        return $decoded;
    }

    /**
     * @param  array<int, string>  $targets
     */
    protected function titleMatchScore(array $targets, string $candidate): float
    {
        $norm = fn (string $s) => strtolower(trim((string) preg_replace('/[^a-z0-9]/', '', $s)));
        $candNorm = $norm($candidate);
        if ($candNorm === '') {
            return 0.0;
        }

        $best = 0.0;
        foreach ($targets as $target) {
            $tNorm = $norm($target);
            if ($tNorm === '') {
                continue;
            }
            if ($tNorm === $candNorm) {
                return 100.0;
            }
            similar_text($tNorm, $candNorm, $pct);
            if ($pct > $best) {
                $best = (float) $pct;
            }
        }

        return $best;
    }

    /**
     * @param  array<int, string>  $headers
     */
    protected function request(string $url, array $headers = []): ?string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_USERAGENT, self::UA);
        curl_setopt($ch, CURLOPT_REFERER, $this->baseUrl . '/');
        if (! empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return ($res !== false && $code >= 200 && $code < 400) ? (string) $res : null;
    }
}
