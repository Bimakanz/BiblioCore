<?php

namespace App\Services\Manga\Providers;

use App\Services\Manga\Support\ChapterLabel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Shinigami ID & Indonesian Komik API provider (Manhwa, Manhua & Manga ID).
 *
 * Supports two modes automatically:
 *  1. Direct Shinigami public REST API (`SHINIGAMI_API_URL`, default `https://api.shngm.io/v1`)
 *     — clean JSON for search, chapter list, and chapter page CDN URLs.
 *  2. Optional self-hosted multi-provider Indo API (`INDO_MANGA_API_URL`, e.g.
 *     KanekiCraynet/api-manga or VernSG/Shinigami-Api supporting Shinigami & Komikcast).
 *
 * Only answers Indonesian ('id') chapter requests.
 */
class ShinigamiProvider
{
    protected string $shngmApi;

    protected ?string $customIndoApi;

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    public function __construct()
    {
        $this->shngmApi = rtrim((string) env('SHINIGAMI_API_URL', 'https://api.shngm.io/v1'), '/');
        $custom = trim((string) env('INDO_MANGA_API_URL', ''));
        $this->customIndoApi = $custom !== '' ? rtrim($custom, '/') : null;
    }

    /**
     * Indonesian chapter list for a title, resolved by name.
     *
     * @param  array<int, string>  $altTitles
     * @return array<int, array<string, mixed>>
     */
    public function getChapters(string $title, array $altTitles = []): array
    {
        $cacheKey = 'shn2_chapters_v1_' . md5(strtolower(trim($title)));

        $result = Cache::remember($cacheKey, 43200, function () use ($title, $altTitles) {
            try {
                // Mode 1: Direct Shinigami JSON API (api.shngm.io/v1)
                $chapters = $this->chaptersFromShinigamiApi($title, $altTitles);
                if (! empty($chapters)) {
                    return $chapters;
                }

                // Mode 2: Optional self-hosted Indo Manga API (Shinigami / Komikcast)
                if ($this->customIndoApi !== null) {
                    return $this->chaptersFromCustomIndoApi($title, $altTitles);
                }

                return [];
            } catch (\Throwable $e) {
                Log::warning('Shinigami chapter fetch error: ' . $e->getMessage());

                return [];
            }
        });

        if (empty($result)) {
            Cache::forget($cacheKey);
        }

        return $result;
    }

    /**
     * Readable pages for one Shinigami / Indo Manga chapter.
     *
     * @return array<string, mixed>|null
     */
    public function getChapterPages(string $chapterId): ?array
    {
        $cacheKey = 'shn2_pages_' . md5($chapterId);

        return Cache::remember($cacheKey, 604800, function () use ($chapterId) {
            $meta = Cache::get('shn2_meta_' . $chapterId);
            if (! is_array($meta) || empty($meta['mode'])) {
                return null;
            }

            $urls = [];
            if ($meta['mode'] === 'shngm_api' && ! empty($meta['chapterId'])) {
                $data = $this->getJson($this->shngmApi . '/chapter/detail/' . urlencode((string) $meta['chapterId']));
                $chap = $data['data'] ?? $data ?? [];
                $baseUrl = rtrim((string) ($chap['base_url'] ?? 'https://delivery.shngm.id'), '/');
                $path = trim((string) ($chap['chapter']['path'] ?? ''), '/');
                $images = $chap['chapter']['data'] ?? $chap['images'] ?? [];

                foreach ((is_array($images) ? $images : []) as $img) {
                    $file = is_array($img) ? (string) ($img['url'] ?? $img['file'] ?? '') : (string) $img;
                    $file = trim($file);
                    if ($file === '') {
                        continue;
                    }
                    $urls[] = str_starts_with($file, 'http')
                        ? $file
                        : $baseUrl . '/' . ($path !== '' ? $path . '/' : '') . ltrim($file, '/');
                }
            } elseif ($meta['mode'] === 'custom_api' && ! empty($meta['endpoint'])) {
                $data = $this->getJson((string) $meta['endpoint']);
                $images = $data['data']['images'] ?? $data['images'] ?? $data['pages'] ?? [];
                foreach ((is_array($images) ? $images : []) as $img) {
                    $u = is_array($img) ? (string) ($img['url'] ?? $img['image'] ?? '') : (string) $img;
                    if (str_starts_with($u, 'http')) {
                        $urls[] = $u;
                    }
                }
            }

            if (empty($urls)) {
                return null;
            }

            $out = [];
            foreach ($urls as $index => $directUrl) {
                $proxyUrl = 'https://wsrv.nl/?url=' . urlencode($directUrl) . '&n=-1';
                $out[] = [
                    'page' => $index + 1,
                    'directUrl' => $directUrl,
                    'saverUrl' => $directUrl,
                    'proxyUrl' => $proxyUrl,
                    'proxySaverUrl' => $proxyUrl,
                ];
            }

            return [
                'chapterId' => $chapterId,
                'count' => count($out),
                'pages' => $out,
            ];
        });
    }

    /**
     * Query Shinigami public v1 JSON API.
     *
     * @param  array<int, string>  $altTitles
     * @return array<int, array<string, mixed>>
     */
    protected function chaptersFromShinigamiApi(string $title, array $altTitles): array
    {
        if ($this->shngmApi === '') {
            return [];
        }

        $normalize = fn (string $s) => strtolower(trim((string) preg_replace('/[^a-z0-9]/i', '', $s)));
        $targets = array_values(array_unique(array_filter(array_merge([$title], $altTitles))));
        $targetNorms = array_values(array_filter(array_map($normalize, $targets)));

        $bestId = null;
        $bestScore = 0.0;

        foreach (array_slice($targets, 0, 2) as $query) {
            $search = $this->getJson($this->shngmApi . '/manga/list?' . http_build_query([
                'q' => $query,
                'page' => 1,
                'page_size' => 12,
            ]));

            $items = $search['data'] ?? [];
            if (! is_array($items) || empty($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $mid = (string) ($item['manga_id'] ?? $item['id'] ?? '');
                $mTitle = (string) ($item['title'] ?? '');
                if ($mid === '' || $mTitle === '') {
                    continue;
                }
                $nm = $normalize($mTitle);
                foreach ($targetNorms as $nt) {
                    if ($nt === $nm) {
                        $bestId = $mid;
                        $bestScore = 100.0;
                        break 3;
                    }
                    similar_text($nt, $nm, $pct);
                    if ($pct > $bestScore) {
                        $bestScore = $pct;
                        $bestId = $mid;
                    }
                }
            }
        }

        if ($bestId === null || $bestScore < 72.0) {
            return [];
        }

        $chapRes = $this->getJson($this->shngmApi . '/chapter/' . urlencode($bestId) . '/list?' . http_build_query([
            'page' => 1,
            'page_size' => 500,
            'sort_by' => 'chapter_number',
            'sort_order' => 'desc',
        ]));

        $list = $chapRes['data'] ?? [];
        if (! is_array($list) || empty($list)) {
            return [];
        }

        $chapters = [];
        foreach ($list as $idx => $ch) {
            if (! is_array($ch)) {
                continue;
            }
            $rawChapId = trim((string) ($ch['chapter_id'] ?? $ch['id'] ?? ''));
            if ($rawChapId === '') {
                continue;
            }
            $number = ChapterLabel::number(
                (string) ($ch['chapter_number'] ?? $ch['chapter_title'] ?? ''),
                $idx + 1
            );
            $id = 'shn2_' . md5($rawChapId);

            Cache::put('shn2_meta_' . $id, [
                'mode' => 'shngm_api',
                'chapterId' => $rawChapId,
                'number' => $number,
            ], 2592000);

            $chapters[] = [
                'id' => $id,
                'chapter' => $number,
                'title' => (string) ($ch['chapter_title'] ?? ('Chapter ' . $number)),
                'language' => 'id',
                'group' => 'Shinigami ID',
                'provider' => 'Shinigami ID',
                'publishAt' => $ch['release_date'] ?? $ch['created_at'] ?? null,
                'externalUrl' => null,
                'readPath' => null,
            ];
        }

        return $chapters;
    }

    /**
     * Query optional self-hosted multi-provider Indo Manga API (Shinigami / Komikcast).
     *
     * @param  array<int, string>  $altTitles
     * @return array<int, array<string, mixed>>
     */
    protected function chaptersFromCustomIndoApi(string $title, array $altTitles): array
    {
        $base = $this->customIndoApi;
        if (! $base) {
            return [];
        }

        $normalize = fn (string $s) => strtolower(trim((string) preg_replace('/[^a-z0-9]/i', '', $s)));
        $targetNorms = array_values(array_filter(array_map($normalize, array_merge([$title], $altTitles))));

        foreach (['shinigami', 'komikcast', 'aquareader'] as $prov) {
            $search = $this->getJson($base . '/search?' . http_build_query([
                'keyword' => $title,
                'provider' => $prov,
            ]));
            $items = $search['data'] ?? $search['results'] ?? [];
            if (! is_array($items) || empty($items)) {
                continue;
            }

            $bestSlug = null;
            $bestScore = 0.0;
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $slug = (string) ($item['url'] ?? $item['slug'] ?? $item['id'] ?? $item['endpoint'] ?? '');
                $mTitle = (string) ($item['title'] ?? '');
                if ($slug === '' || $mTitle === '') {
                    continue;
                }
                $nm = $normalize($mTitle);
                foreach ($targetNorms as $nt) {
                    if ($nt === $nm) {
                        $bestSlug = $slug;
                        $bestScore = 100.0;
                        break 2;
                    }
                    similar_text($nt, $nm, $pct);
                    if ($pct > $bestScore) {
                        $bestScore = $pct;
                        $bestSlug = $slug;
                    }
                }
            }

            if ($bestSlug === null || $bestScore < 72.0) {
                continue;
            }

            $detail = $this->getJson($base . '/detail/' . rawurlencode(trim($bestSlug, '/')) . '?provider=' . $prov);
            $list = $detail['data']['chapters'] ?? $detail['chapters'] ?? [];
            if (! is_array($list) || empty($list)) {
                continue;
            }

            $label = match ($prov) {
                'komikcast' => 'Komikcast',
                'aquareader' => 'AquaReader',
                default => 'Shinigami ID',
            };
            $chapters = [];
            foreach ($list as $idx => $ch) {
                if (! is_array($ch)) {
                    continue;
                }
                $chapSlug = trim((string) ($ch['url'] ?? $ch['slug'] ?? $ch['id'] ?? $ch['endpoint'] ?? ''), '/');
                if ($chapSlug === '') {
                    continue;
                }
                $number = ChapterLabel::number((string) ($ch['chapter'] ?? $ch['title'] ?? ''), $idx + 1);
                $id = 'shn2_' . md5($prov . '|' . $chapSlug);

                Cache::put('shn2_meta_' . $id, [
                    'mode' => 'custom_api',
                    'endpoint' => $base . '/read/' . rawurlencode($chapSlug) . '?provider=' . $prov,
                    'number' => $number,
                ], 2592000);

                $chapters[] = [
                    'id' => $id,
                    'chapter' => $number,
                    'title' => (string) ($ch['title'] ?? ('Chapter ' . $number)),
                    'language' => 'id',
                    'group' => $label,
                    'provider' => $label,
                    'publishAt' => null,
                    'externalUrl' => null,
                    'readPath' => null,
                ];
            }

            if (! empty($chapters)) {
                return $chapters;
            }
        }

        return [];
    }

    protected function getJson(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        curl_setopt($ch, CURLOPT_USERAGENT, self::UA);

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code < 200 || $code >= 400) {
            return null;
        }

        $decoded = json_decode($res, true);

        return is_array($decoded) ? $decoded : null;
    }
}
