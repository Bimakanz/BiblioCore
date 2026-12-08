<?php

namespace App\Services\Manga\Providers;

use App\Services\Manga\Support\ChapterLabel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * AllAnime GraphQL — English manga/manhwa/manhua chapter source.
 *
 * Uses the same GraphQL backend (`api.allanime.day/api`) as AllAnimeSource,
 * returning structured JSON chapter lists and image URLs without brittle HTML
 * scraping.
 */
class AllAnimeMangaProvider
{
    protected string $apiUrl;

    protected string $referer = 'https://allmanga.to';

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    public function __construct()
    {
        $this->apiUrl = rtrim((string) env('ALLANIME_API_URL', 'https://api.allanime.day/api'), '/');
    }

    /**
     * English chapter list for a title, resolved by name.
     *
     * @param  array<int, string>  $altTitles
     * @return array<int, array<string, mixed>>
     */
    public function getChapters(string $title, array $altTitles = []): array
    {
        if (! filter_var(env('ALLANIME_ENABLED', true), FILTER_VALIDATE_BOOL)) {
            return [];
        }

        $cacheKey = 'aam_chapters_v1_' . md5(strtolower(trim($title)));

        $result = Cache::remember($cacheKey, 43200, function () use ($title, $altTitles) {
            try {
                $manga = $this->findManga($title, $altTitles);
                if (! $manga || empty($manga['_id'])) {
                    return [];
                }

                $mangaId = (string) $manga['_id'];
                $list = $manga['availableChaptersDetail']['sub'] ?? [];
                if (! is_array($list) || empty($list)) {
                    return [];
                }

                $chapters = [];
                foreach ($list as $idx => $chapStr) {
                    $chapStr = trim((string) $chapStr);
                    if ($chapStr === '') {
                        continue;
                    }

                    $number = ChapterLabel::number($chapStr, $idx + 1);
                    $id = 'aam_' . md5($mangaId . '|' . $chapStr);

                    Cache::put('aam_meta_' . $id, [
                        'mangaId' => $mangaId,
                        'chapterString' => $chapStr,
                        'number' => $number,
                    ], 2592000);

                    $chapters[] = [
                        'id' => $id,
                        'chapter' => $number,
                        'title' => 'Chapter ' . $number,
                        'language' => 'en',
                        'group' => 'AllAnime',
                        'provider' => 'AllAnime',
                        'publishAt' => null,
                        'externalUrl' => null,
                        'readPath' => $this->referer . '/manga/' . $mangaId,
                    ];
                }

                return $chapters;
            } catch (\Throwable $e) {
                Log::warning('AllAnimeManga chapter fetch error: ' . $e->getMessage());

                return [];
            }
        });

        if (empty($result)) {
            Cache::forget($cacheKey);
        }

        return $result;
    }

    /**
     * Readable pages for one AllAnime manga chapter.
     *
     * @return array<string, mixed>|null
     */
    public function getChapterPages(string $chapterId): ?array
    {
        $cacheKey = 'aam_pages_' . md5($chapterId);

        return Cache::remember($cacheKey, 604800, function () use ($chapterId) {
            $meta = Cache::get('aam_meta_' . $chapterId);
            if (! is_array($meta) || empty($meta['mangaId']) || empty($meta['chapterString'])) {
                return null;
            }

            $gql = 'query ($mangaId: String!, $translationType: VaildTranslationTypeMangaEnumType!, $chapterString: String!) {
                chapterPages(mangaId: $mangaId, translationType: $translationType, chapterString: $chapterString) {
                    edges {
                        pictureUrls
                        pictureUrlHead
                    }
                }
            }';

            $data = $this->graphql($gql, [
                'mangaId' => (string) $meta['mangaId'],
                'translationType' => 'sub',
                'chapterString' => (string) $meta['chapterString'],
            ]);

            $edges = $data['data']['chapterPages']['edges'] ?? [];
            if (! is_array($edges) || empty($edges)) {
                return null;
            }

            $edge = $edges[0] ?? null;
            if (! is_array($edge) || empty($edge['pictureUrls']) || ! is_array($edge['pictureUrls'])) {
                return null;
            }

            $head = rtrim((string) ($edge['pictureUrlHead'] ?? 'https://wp.youtube-anime.com/aln.youtube-anime.com'), '/');
            if (! str_starts_with($head, 'http')) {
                $head = 'https://' . ltrim($head, '/');
            }

            $out = [];
            foreach ($edge['pictureUrls'] as $index => $pic) {
                $path = is_array($pic) ? (string) ($pic['url'] ?? '') : (string) $pic;
                $path = trim($path);
                if ($path === '') {
                    continue;
                }

                $directUrl = str_starts_with($path, 'http')
                    ? $path
                    : $head . '/' . ltrim($path, '/');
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
     * Find closest matching AllAnime manga entry.
     *
     * @param  array<int, string>  $altTitles
     * @return array<string, mixed>|null
     */
    protected function findManga(string $title, array $altTitles): ?array
    {
        $gql = 'query ($search: SearchInput, $limit: Int, $page: Int, $translationType: VaildTranslationTypeMangaEnumType, $countryOrigin: VaildCountryOriginEnumType) {
            mangas(search: $search, limit: $limit, page: $page, translationType: $translationType, countryOrigin: $countryOrigin) {
                edges {
                    _id
                    name
                    englishName
                    nativeName
                    availableChaptersDetail
                }
            }
        }';

        $normalize = fn (string $s) => strtolower(trim((string) preg_replace('/[^a-z0-9]/i', '', $s)));
        $targets = array_values(array_unique(array_filter(array_merge([$title], $altTitles))));
        $targetNorms = array_values(array_filter(array_map($normalize, $targets)));

        foreach (array_slice($targets, 0, 2) as $query) {
            $data = $this->graphql($gql, [
                'search' => [
                    'allowAdult' => false,
                    'allowUnknown' => false,
                    'query' => $query,
                ],
                'limit' => 15,
                'page' => 1,
                'translationType' => 'sub',
                'countryOrigin' => 'ALL',
            ]);

            $edges = $data['data']['mangas']['edges'] ?? [];
            if (! is_array($edges) || empty($edges)) {
                continue;
            }

            $best = null;
            $bestScore = 0.0;
            foreach ($edges as $edge) {
                if (! is_array($edge) || empty($edge['availableChaptersDetail']['sub'])) {
                    continue;
                }
                $cands = array_filter([
                    $edge['name'] ?? null,
                    $edge['englishName'] ?? null,
                    $edge['nativeName'] ?? null,
                ]);
                foreach ($cands as $c) {
                    $nc = $normalize((string) $c);
                    if ($nc === '') {
                        continue;
                    }
                    foreach ($targetNorms as $nt) {
                        if ($nt === $nc) {
                            return $edge;
                        }
                        similar_text($nt, $nc, $pct);
                        if ($pct > $bestScore) {
                            $bestScore = $pct;
                            $best = $edge;
                        }
                    }
                }
            }

            if ($best !== null && $bestScore >= 72.0) {
                return $best;
            }
        }

        return null;
    }

    protected function graphql(string $query, array $variables): ?array
    {
        $url = $this->apiUrl . '?' . http_build_query([
            'variables' => json_encode($variables),
            'query' => $query,
        ]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'Referer: ' . $this->referer,
        ]);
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
