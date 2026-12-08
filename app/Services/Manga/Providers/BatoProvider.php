<?php

namespace App\Services\Manga\Providers;

use App\Services\Manga\Support\ChapterLabel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Bato.to (v3x mirrors) — English manga/manhwa/manhua chapter source.
 *
 * Particularly strong for official rips, Manhwa, and Manhua titles that are
 * missing or DMCA-removed on MangaDex. Uses lightweight HTML + embedded JSON
 * extraction with mirror failover and short serverless-friendly timeouts.
 */
class BatoProvider
{
    /** @var array<int, string> */
    protected array $mirrors;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    public function __construct()
    {
        $configured = trim((string) env('BATO_BASE_URL', ''));
        $defaults = ['https://bato.to', 'https://xbato.com', 'https://zbato.org'];
        $this->mirrors = $configured !== ''
            ? array_values(array_unique(array_merge([rtrim($configured, '/')], $defaults)))
            : $defaults;
    }

    /**
     * English chapter list for a title, resolved by name.
     *
     * @param  array<int, string>  $altTitles
     * @return array<int, array<string, mixed>>
     */
    public function getChapters(string $title, array $altTitles = []): array
    {
        $cacheKey = 'bato_chapters_v1_' . md5(strtolower(trim($title)));

        $result = Cache::remember($cacheKey, 43200, function () use ($title, $altTitles) {
            try {
                $match = $this->findSeries($title, $altTitles);
                if (! $match) {
                    return [];
                }

                $seriesUrl = $match['base'] . $match['path'];
                $html = $this->getHtml($seriesUrl);
                if (! $html) {
                    return [];
                }

                // Match v3x (/title/{id}/{chapId}) and v2 (/chapter/{chapId}) links
                preg_match_all(
                    '/<a[^>]+href="(\/(?:title\/[^"\/]+\/\d+[^"]*|chapter\/\d+[^"]*))"[^>]*>(.*?)<\/a>/is',
                    $html,
                    $matches,
                    PREG_SET_ORDER
                );

                $seen = [];
                $chapters = [];
                foreach ($matches as $idx => $m) {
                    $path = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
                    $rawText = trim(preg_replace('/\s+/', ' ', strip_tags($m[2])));
                    if ($path === '' || isset($seen[$path])) {
                        continue;
                    }
                    if (! preg_match('/\b(ch(?:apter|\.)?|ep(?:isode|\.)?|\d+)\b/i', $rawText)) {
                        continue;
                    }
                    $seen[$path] = true;

                    $number = ChapterLabel::number($rawText, $idx + 1);
                    $id = 'bato_' . md5($path);
                    $fullUrl = $match['base'] . $path;

                    Cache::put('bato_meta_' . $id, [
                        'url' => $fullUrl,
                        'base' => $match['base'],
                        'number' => $number,
                    ], 2592000);

                    $chapters[] = [
                        'id' => $id,
                        'chapter' => $number,
                        'title' => $rawText !== '' ? $rawText : ('Chapter ' . $number),
                        'language' => 'en',
                        'group' => 'Bato.to',
                        'provider' => 'Bato.to',
                        'publishAt' => null,
                        'externalUrl' => null,
                        'readPath' => $fullUrl,
                    ];
                }

                return $chapters;
            } catch (\Throwable $e) {
                Log::warning('Bato chapter fetch error: ' . $e->getMessage());

                return [];
            }
        });

        if (empty($result)) {
            Cache::forget($cacheKey);
        }

        return $result;
    }

    /**
     * Readable pages for one Bato.to chapter.
     *
     * @return array<string, mixed>|null
     */
    public function getChapterPages(string $chapterId): ?array
    {
        $cacheKey = 'bato_pages_' . md5($chapterId);

        return Cache::remember($cacheKey, 604800, function () use ($chapterId) {
            $meta = Cache::get('bato_meta_' . $chapterId);
            if (! is_array($meta) || empty($meta['url'])) {
                return null;
            }

            $html = $this->getHtml((string) $meta['url']);
            if (! $html) {
                return null;
            }

            $urls = [];

            // Pattern 1: Bato v2/v3 `const imgHttps = [...]`
            if (preg_match('/imgHttps\s*=\s*(\[[^\]]+\])/s', $html, $m)) {
                $decoded = json_decode($m[1], true);
                if (is_array($decoded)) {
                    $urls = $decoded;
                }
            }

            // Pattern 2: Qwik/v3x JSON array of image CDN URLs (`mbimg.org`, `mbwbm.org`, `mbuul.org`, `bato.to/media`)
            if (empty($urls) && preg_match_all('/https?:\/\/[^"\'\\\\\s]+\.(?:webp|jpg|jpeg|png)(?:\?[^"\'\\\\\s]*)?/i', $html, $imgMatches)) {
                foreach ($imgMatches[0] as $cand) {
                    if (preg_match('/(media\/mb|mbimg|mbwbm|mbuul|mbznp|mbmyj|k\d+\.mb)/i', $cand)) {
                        $urls[] = $cand;
                    }
                }
                $urls = array_values(array_unique($urls));
            }

            if (empty($urls)) {
                return null;
            }

            $out = [];
            foreach ($urls as $index => $directUrl) {
                $directUrl = trim((string) $directUrl);
                if (! str_starts_with($directUrl, 'http')) {
                    continue;
                }
                $proxyUrl = 'https://wsrv.nl/?url=' . urlencode($directUrl) . '&n=-1';
                $out[] = [
                    'page' => $index + 1,
                    'directUrl' => $directUrl,
                    'saverUrl' => $directUrl,
                    'proxyUrl' => $proxyUrl,
                    'proxySaverUrl' => $proxyUrl,
                ];
            }

            if (empty($out)) {
                return null;
            }

            return [
                'chapterId' => $chapterId,
                'count' => count($out),
                'pages' => $out,
            ];
        });
    }

    /**
     * Find closest matching English series on Bato mirrors.
     *
     * @param  array<int, string>  $altTitles
     * @return array{base: string, path: string}|null
     */
    protected function findSeries(string $title, array $altTitles): ?array
    {
        $normalize = fn (string $s) => strtolower(trim((string) preg_replace('/[^a-z0-9]/i', '', $s)));
        $targets = array_values(array_unique(array_filter(array_merge([$title], $altTitles))));
        $targetNorms = array_values(array_filter(array_map($normalize, $targets)));

        foreach ($this->mirrors as $base) {
            $searchUrl = $base . '/v3x-search?word=' . urlencode($title) . '&lang=en';
            $html = $this->getHtml($searchUrl);
            if (! $html) {
                continue;
            }

            preg_match_all(
                '/<a[^>]+href="(\/(?:title|series)\/[^"]+)"[^>]*>(.*?)<\/a>/is',
                $html,
                $matches,
                PREG_SET_ORDER
            );

            $bestPath = null;
            $bestScore = 0.0;
            foreach ($matches as $m) {
                $path = trim($m[1]);
                // Skip direct chapter links in search cards
                if (preg_match('#^/title/[^/]+/\d+#', $path)) {
                    continue;
                }
                $label = trim(preg_replace('/\s+/', ' ', strip_tags($m[2])));
                if ($label === '' || strlen($label) < 2) {
                    continue;
                }
                $nl = $normalize($label);
                foreach ($targetNorms as $nt) {
                    if ($nt === $nl) {
                        return ['base' => $base, 'path' => $path];
                    }
                    similar_text($nt, $nl, $pct);
                    if ($pct > $bestScore) {
                        $bestScore = $pct;
                        $bestPath = $path;
                    }
                }
            }

            if ($bestPath !== null && $bestScore >= 72.0) {
                return ['base' => $base, 'path' => $bestPath];
            }
        }

        return null;
    }

    protected function getHtml(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, self::UA);

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code < 200 || $code >= 400) {
            return null;
        }

        return $res;
    }
}
