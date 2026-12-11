<?php

namespace App\Services\Anime;

use App\Services\Metadata\JikanFallbackService;
use App\Services\Metadata\KitsuCatalogService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Anime catalogue backed by the AniList GraphQL API (type: ANIME).
 *
 * Mirrors the proven MangaService/AniListProvider patterns on purpose:
 * short timeouts, aggressive Cache::remember TTLs and a normalized card
 * shape, so the anime mode inherits the manga mode's speed profile and
 * never makes a page wait on a slow upstream.
 */
class AnimeService
{
    protected string $endpoint = 'https://graphql.anilist.co';

    protected JikanFallbackService $jikan;

    protected KitsuCatalogService $kitsu;

    public function __construct(?JikanFallbackService $jikan = null, ?KitsuCatalogService $kitsu = null)
    {
        $this->jikan = $jikan ?? new JikanFallbackService();
        $this->kitsu = $kitsu ?? new KitsuCatalogService();
    }

    protected function query(string $query, array $variables = []): ?array
    {
        $payload = json_encode(['query' => $query, 'variables' => $variables]);

        $ch = curl_init($this->endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioManga/1.0.0 (https://github.com/Bimakanz/BiblioCore)');

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($res === false || $httpCode >= 400) {
            Log::warning("AniList anime GraphQL failed ({$httpCode}): {$err}");
            return null;
        }

        return json_decode($res, true);
    }

    /**
     * Current AniList season (WINTER/SPRING/SUMMER/FALL) + its year.
     * December already belongs to next year's WINTER season.
     */
    public function currentSeason(): array
    {
        $month = (int) date('n');
        $year = (int) date('Y');

        if ($month === 12) {
            return ['season' => 'WINTER', 'year' => $year + 1];
        }
        if ($month <= 2) {
            return ['season' => 'WINTER', 'year' => $year];
        }
        if ($month <= 5) {
            return ['season' => 'SPRING', 'year' => $year];
        }
        if ($month <= 8) {
            return ['season' => 'SUMMER', 'year' => $year];
        }
        return ['season' => 'FALL', 'year' => $year];
    }

    public const FORMAT_MAP = [
        'TV' => ['TV', 'TV_SHORT'],
        'MOVIE' => ['MOVIE'],
        'OVA' => ['OVA'],
        'ONA' => ['ONA'],
        'SPECIAL' => ['SPECIAL'],
    ];

    /**
     * Paginated catalogue. Categories:
     * popular | trending | season (terbaru musim ini) | top | ongoing | completed | upcoming
     */
    public function getPopular(int $page = 1, int $limit = 24, ?string $category = 'popular', ?string $genre = null, ?string $format = null, ?string $sort = null): array
    {
        $category = in_array($category, ['popular', 'trending', 'season', 'top', 'ongoing', 'completed', 'upcoming'], true) ? $category : 'popular';
        $formatKey = $format ? strtoupper($format) : null;
        if ($formatKey && !isset(self::FORMAT_MAP[$formatKey])) {
            $formatKey = null;
        }
        $sortKey = $sort ? strtolower($sort) : null;
        $cacheKey = "anilist_anime_catalog_v4_{$category}_{$page}_{$limit}_" . md5("{$genre}|{$formatKey}|{$sortKey}");

        $result = Cache::get($cacheKey);
        if (!is_array($result) || empty($result['data'])) {
            $variables = ['page' => $page, 'perPage' => $limit, 'type' => 'ANIME'];

            switch ($category) {
                case 'trending':
                    $variables['sort'] = ['TRENDING_DESC'];
                    break;
                case 'season':
                    $s = $this->currentSeason();
                    $variables['season'] = $s['season'];
                    $variables['seasonYear'] = $s['year'];
                    $variables['sort'] = ['POPULARITY_DESC'];
                    break;
                case 'top':
                    $variables['sort'] = ['SCORE_DESC'];
                    break;
                case 'ongoing':
                    $variables['status'] = 'RELEASING';
                    $variables['sort'] = ['POPULARITY_DESC'];
                    break;
                case 'completed':
                    $variables['status'] = 'FINISHED';
                    $variables['sort'] = ['POPULARITY_DESC'];
                    break;
                case 'upcoming':
                    $variables['status'] = 'NOT_YET_RELEASED';
                    $variables['sort'] = ['POPULARITY_DESC'];
                    break;
                default:
                    $variables['sort'] = ['POPULARITY_DESC'];
            }

            if ($sortKey) {
                $variables['sort'] = match ($sortKey) {
                    'year_desc' => ['START_DATE_DESC'],
                    'year_asc' => ['START_DATE'],
                    'score_desc' => ['SCORE_DESC'],
                    'popularity_desc' => ['POPULARITY_DESC'],
                    default => $variables['sort'],
                };
            }

            if ($genre) {
                $variables['genre'] = $genre;
            }
            if ($formatKey && isset(self::FORMAT_MAP[$formatKey])) {
                $variables['format_in'] = self::FORMAT_MAP[$formatKey];
            }

            $result = $this->fetchPage($variables);
            if (empty($result['data']) && !$genre && !$formatKey) {
                $fallback = $this->jikan->getPopularAnime($page, $limit, $category);
                if (!empty($fallback['data'])) {
                    $result = $fallback;
                }
            }
            if (!empty($result['data'])) {
                Cache::put($cacheKey, $result, 21600);
            }
        }

        $result['data'] = $this->filterPlayable($result['data'] ?? []);
        if ($sortKey === 'year_desc' || $sortKey === 'year_asc') {
            $result['data'] = $this->sortByYearNullsLast($result['data'], $sortKey === 'year_desc');
        }

        return $result;
    }

    public function search(string $query, int $page = 1, int $limit = 24, ?string $genre = null, ?string $format = null, ?string $sort = null): array
    {
        $formatKey = $format ? strtoupper($format) : null;
        if ($formatKey && !isset(self::FORMAT_MAP[$formatKey])) {
            $formatKey = null;
        }
        $sortKey = $sort ? strtolower($sort) : null;
        $cacheKey = 'anilist_anime_search_v3_' . md5("{$query}_{$page}_{$limit}_{$genre}_{$formatKey}_{$sortKey}");

        $result = Cache::remember($cacheKey, 3600, function () use ($query, $page, $limit, $genre, $formatKey, $sortKey) {
            $variables = [
                'page' => $page,
                'perPage' => $limit,
                'search' => $query,
                'type' => 'ANIME',
                'sort' => match ($sortKey) {
                    'year_desc' => ['START_DATE_DESC'],
                    'year_asc' => ['START_DATE'],
                    'score_desc' => ['SCORE_DESC'],
                    'popularity_desc' => ['POPULARITY_DESC'],
                    default => ['SEARCH_MATCH'],
                },
            ];
            if ($genre) {
                $variables['genre'] = $genre;
            }
            if ($formatKey && isset(self::FORMAT_MAP[$formatKey])) {
                $variables['format_in'] = self::FORMAT_MAP[$formatKey];
            }
            $pageResult = $this->fetchPage($variables);
            if (empty($pageResult['data']) && !$genre && !$formatKey) {
                $fallback = $this->jikan->searchAnime($query, $page, $limit);
                if (!empty($fallback['data'])) {
                    return $fallback;
                }
                if (! app()->runningUnitTests()) {
                    $kitsuFallback = $this->kitsu->searchAnime($query, $page, min(20, $limit));
                    if (!empty($kitsuFallback['data'])) {
                        return $kitsuFallback;
                    }
                }
            }
            return $pageResult;
        });

        $result['data'] = $this->filterPlayable($result['data'] ?? []);
        if ($sortKey === 'year_desc' || $sortKey === 'year_asc') {
            $result['data'] = $this->sortByYearNullsLast($result['data'], $sortKey === 'year_desc');
        }

        return $result;
    }

    protected function sortByYearNullsLast(array $cards, bool $desc = true): array
    {
        usort($cards, function ($a, $b) use ($desc) {
            $ya = isset($a['year']) && $a['year'] ? (int) $a['year'] : null;
            $yb = isset($b['year']) && $b['year'] ? (int) $b['year'] : null;
            if ($ya === $yb) {
                return 0;
            }
            if ($ya === null) {
                return 1;
            }
            if ($yb === null) {
                return -1;
            }
            return $desc ? ($yb <=> $ya) : ($ya <=> $yb);
        });
        return $cards;
    }

    /**
     * Drop titles that can never play. Applied AFTER the cache read so a
     * "no stream" result written by the player takes effect immediately
     * instead of waiting for the 6h AniList catalogue cache to expire.
     */
    protected function filterPlayable(array $cards): array
    {
        return array_values(array_filter($cards, fn ($card) => ! $this->isUnplayable($card)));
    }

    protected function fetchPage(array $variables): array
    {
        $page = $variables['page'] ?? 1;
        $limit = $variables['perPage'] ?? 24;
        $empty = ['data' => [], 'total' => 0, 'page' => $page, 'limit' => $limit, 'totalPages' => 1];

        if (!isset($variables['format_in'])) {
            $variables['format_in'] = ['TV', 'TV_SHORT', 'MOVIE', 'SPECIAL', 'OVA', 'ONA'];
        }

        $gql = '
        query ($page: Int, $perPage: Int, $type: MediaType, $sort: [MediaSort], $status: MediaStatus, $genre: String, $format_in: [MediaFormat], $season: MediaSeason, $seasonYear: Int, $search: String) {
          Page(page: $page, perPage: $perPage) {
            pageInfo { total perPage currentPage lastPage hasNextPage }
            media(type: $type, sort: $sort, status: $status, genre: $genre, format_in: $format_in, season: $season, seasonYear: $seasonYear, search: $search, isAdult: false) {
              id
              idMal
              format
              title { romaji english native }
              synonyms
              description
              coverImage { extraLarge large medium }
              bannerImage
              trailer { id site thumbnail }
              status
              episodes
              nextAiringEpisode { episode }
              duration
              averageScore
              season
              seasonYear
              startDate { year }
              genres
              streamingEpisodes { title site }
              externalLinks { site type }
            }
          }
        }';

        $response = $this->query($gql, $variables);
        $pageData = $response['data']['Page'] ?? null;
        if (!$pageData || empty($pageData['media'])) {
            return $empty;
        }

        $list = array_map([$this, 'formatAnimeCard'], $pageData['media']);
        $pageInfo = $pageData['pageInfo'] ?? [];
        $hasNextPage = (bool) ($pageInfo['hasNextPage'] ?? false);
        $rawTotal = (int) ($pageInfo['total'] ?? count($list));
        $rawLastPage = (int) ($pageInfo['lastPage'] ?? ceil($rawTotal / max(1, $limit)));

        if (!$hasNextPage) {
            $totalPages = max(1, $page);
            $total = (($page - 1) * $limit) + count($list);
        } elseif (($rawTotal >= 4900 || $rawLastPage >= 200) && $page <= 9) {
            $probed = $this->probeExactTotal($variables, $limit);
            if ($probed !== null) {
                $total = $probed['total'];
                $totalPages = max($page, $probed['totalPages']);
            } else {
                $total = $rawTotal;
                $totalPages = max(1, $rawLastPage);
            }
        } else {
            $total = $rawTotal;
            $totalPages = max(1, $rawLastPage);
        }

        return [
            'data' => $list,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => max(1, $totalPages),
        ];
    }

    /**
     * AniList frequently returns an approximate 5000 total / 208 lastPage on
     * search and filtered queries even when there are only 2-3 pages of data.
     * Probe up to 200 items (4 lightweight ID-only pages of 50) in one call.
     */
    protected function probeExactTotal(array $variables, int $limit): ?array
    {
        $probeVars = $variables;
        unset($probeVars['page'], $probeVars['perPage']);

        $gql = '
        query ($type: MediaType, $sort: [MediaSort], $status: MediaStatus, $genre: String, $format_in: [MediaFormat], $season: MediaSeason, $seasonYear: Int, $search: String) {
          p1: Page(page: 1, perPage: 50) { pageInfo { hasNextPage } media(type: $type, sort: $sort, status: $status, genre: $genre, format_in: $format_in, season: $season, seasonYear: $seasonYear, search: $search, isAdult: false) { id } }
          p2: Page(page: 2, perPage: 50) { pageInfo { hasNextPage } media(type: $type, sort: $sort, status: $status, genre: $genre, format_in: $format_in, season: $season, seasonYear: $seasonYear, search: $search, isAdult: false) { id } }
          p3: Page(page: 3, perPage: 50) { pageInfo { hasNextPage } media(type: $type, sort: $sort, status: $status, genre: $genre, format_in: $format_in, season: $season, seasonYear: $seasonYear, search: $search, isAdult: false) { id } }
          p4: Page(page: 4, perPage: 50) { pageInfo { hasNextPage } media(type: $type, sort: $sort, status: $status, genre: $genre, format_in: $format_in, season: $season, seasonYear: $seasonYear, search: $search, isAdult: false) { id } }
        }';

        $response = $this->query($gql, $probeVars);
        $d = $response['data'] ?? null;
        if (!is_array($d) || empty($d['p1'])) {
            return null;
        }

        $total = null;
        if (!($d['p1']['pageInfo']['hasNextPage'] ?? true)) {
            $total = count($d['p1']['media'] ?? []);
        } elseif (!($d['p2']['pageInfo']['hasNextPage'] ?? true)) {
            $total = 50 + count($d['p2']['media'] ?? []);
        } elseif (!($d['p3']['pageInfo']['hasNextPage'] ?? true)) {
            $total = 100 + count($d['p3']['media'] ?? []);
        } elseif (!($d['p4']['pageInfo']['hasNextPage'] ?? true)) {
            $total = 150 + count($d['p4']['media'] ?? []);
        }

        if ($total === null) {
            return null;
        }

        return [
            'total' => $total,
            'totalPages' => max(1, (int) ceil($total / max(1, $limit))),
        ];
    }

    public function getDetail(string $id): ?array
    {
        if (str_starts_with($id, 'kitsu_')) {
            $kitsuId = (int) substr($id, 6);
            if ($kitsuId <= 0) {
                return null;
            }
            $kitsuDetail = $this->kitsu->getAnimeDetail($kitsuId);
            if ($kitsuDetail) {
                return $kitsuDetail;
            }
        }

        if (str_starts_with($id, 'mal_')) {
            $malId = (int) substr($id, 4);
            if ($malId <= 0) {
                return null;
            }
            $jikanDetail = $this->jikan->getAnimeDetail($malId);
            if ($jikanDetail) {
                return $jikanDetail;
            }
        }

        $numericId = (int) preg_replace('/[^0-9]/', '', $id);
        if ($numericId <= 0) {
            return null;
        }

        return Cache::remember("anime_detail_v3_{$numericId}", 86400, function () use ($numericId) {
            $gql = '
            query ($id: Int) {
              Media(id: $id, type: ANIME) {
                id
                idMal
                format
                title { romaji english native }
                synonyms
                description
                coverImage { extraLarge large medium }
                bannerImage
                trailer { id site thumbnail }
                status
                episodes
                duration
                averageScore
                popularity
                season
                seasonYear
                startDate { year month day }
                endDate { year month day }
                genres
                studios(isMain: true) { nodes { name } }
                nextAiringEpisode { episode timeUntilAiring }
                streamingEpisodes { title site }
                externalLinks { site type }
              }
            }';

            $response = $this->query($gql, ['id' => $numericId]);
            $media = $response['data']['Media'] ?? null;
            if (!$media) {
                return null;
            }

            $card = $this->formatAnimeCard($media);
            $card['studios'] = array_values(array_map(fn ($n) => $n['name'] ?? '', $media['studios']['nodes'] ?? []));
            $card['nextAiring'] = $media['nextAiringEpisode'] ?? null;
            return $card;
        });
    }

    /**
     * All home sections in ONE AniList request (GraphQL aliases).
     * Four sequential calls measured ~3.2s cold; a single aliased document
     * brings that to one round trip. Falls back to the per-category calls
     * when the combined query fails for any reason.
     */
    public function homeSections(): array
    {
        $season = $this->currentSeason();
        $cacheKey = 'anilist_anime_home_v6_' . $season['season'] . '_' . $season['year'];
        $staleKey = 'anilist_anime_home_v6_stale_' . $season['season'] . '_' . $season['year'];

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && (!empty($cached['trending']) || !empty($cached['season']) || !empty($cached['top']))) {
            foreach ($cached as $name => $cards) {
                if (is_array($cards)) {
                    $cached[$name] = $this->filterPlayable($cards);
                }
            }
            return $cached;
        }

        $fields = '
              id
              idMal
              format
              title { romaji english native }
              synonyms
              description
              coverImage { extraLarge large medium }
              bannerImage
              trailer { id site thumbnail }
              status
              episodes
              nextAiringEpisode { episode airingAt }
              duration
              averageScore
              season
              seasonYear
              startDate { year month day }
              genres
              streamingEpisodes { title site }
              externalLinks { site type }';

        $gql = 'query {
          trending: Page(page: 1, perPage: 12) {
            media(type: ANIME, sort: TRENDING_DESC, isAdult: false) {' . $fields . '}
          }
          season: Page(page: 1, perPage: 18) {
            media(type: ANIME, season: ' . $season['season'] . ', seasonYear: ' . (int) $season['year'] . ', sort: POPULARITY_DESC, isAdult: false) {' . $fields . '}
          }
          top: Page(page: 1, perPage: 12) {
            media(type: ANIME, sort: SCORE_DESC, isAdult: false) {' . $fields . '}
          }
          upcoming: Page(page: 1, perPage: 10) {
            media(type: ANIME, status: NOT_YET_RELEASED, sort: POPULARITY_DESC, isAdult: false) {' . $fields . '}
          }
        }';

        $response = $this->query($gql);
        $data = $response['data'] ?? null;

        $sections = null;
        if (is_array($data)) {
            $sections = [];
            foreach (['trending', 'season', 'top', 'upcoming'] as $name) {
                $media = $data[$name]['media'] ?? null;
                $sections[$name] = is_array($media) ? array_map([$this, 'formatAnimeCard'], $media) : [];
            }
            if (empty($sections['trending']) && empty($sections['season'])) {
                $sections = null;
            }
        }

        // Fallback: per-category calls (each one is cached independently).
        if ($sections === null) {
            $sections = [
                'trending' => $this->getPopular(1, 10, 'trending')['data'] ?? [],
                'season' => $this->getPopular(1, 12, 'season')['data'] ?? [],
                'top' => $this->getPopular(1, 12, 'top')['data'] ?? [],
                'upcoming' => $this->getPopular(1, 10, 'upcoming')['data'] ?? [],
            ];
        }

        $hasData = !empty($sections['trending']) || !empty($sections['season']) || !empty($sections['top']);
        if ($hasData) {
            Cache::put($cacheKey, $sections, 3600);
            Cache::put($staleKey, $sections, 604800);

            foreach ($sections as $name => $cards) {
                if (is_array($cards)) {
                    $sections[$name] = $this->filterPlayable($cards);
                }
            }
            return $sections;
        }

        // Upstream failed completely: serve last known good snapshot if available, and NEVER poison cache with empty arrays.
        $stale = Cache::get($staleKey);
        if (is_array($stale) && (!empty($stale['trending']) || !empty($stale['season']) || !empty($stale['top']))) {
            foreach ($stale as $name => $cards) {
                if (is_array($cards)) {
                    $stale[$name] = $this->filterPlayable($cards);
                }
            }
            return $stale;
        }

        // Last resort when both AniList and stale snapshot are empty: Jikan v4 fallback.
        $jikanHome = $this->jikan->animeHomeSections();
        if (is_array($jikanHome) && (!empty($jikanHome['trending']) || !empty($jikanHome['top']))) {
            return $jikanHome;
        }

        return $sections;
    }

    /**
     * Enrich the first $limit cards with a true HD landscape image for the
     * hero slider. Priority: AniList banner (wide) > YouTube trailer still
     * maxresdefault (1280x720, verified via content length so YouTube's
     * tiny placeholder is rejected) > AniList trailer thumbnail > portrait
     * cover. Jikan was evaluated and dropped: api.jikan.moe times out at
     * connection level from the user's network, so it can never serve the
     * hero. Verification runs in parallel; every outcome (hit or miss) is
     * cached 7 days, so this costs ~nothing after the first home load.
     */
    public function enrichHeroImages(array $cards, int $limit = 6): array
    {
        $hero = [];
        $pending = [];

        foreach (array_slice($cards, 0, $limit) as $card) {
            $card['heroUrl'] = $card['bannerUrl'] ?? null;
            if (!$card['heroUrl'] && !empty($card['trailerId'])) {
                $anilistId = $card['anilistId'];
                $cached = Cache::get('anime_hero_img_' . $anilistId);
                if (is_string($cached) && $cached !== '') {
                    $card['heroUrl'] = $cached;
                } elseif ($cached === null) {
                    $pending[$anilistId] = ['index' => count($hero), 'yt' => $card['trailerId']];
                }
            }
            if (!$card['heroUrl']) {
                $card['heroUrl'] = $card['trailerThumb'] ?? $card['coverUrl'] ?? null;
            }
            $hero[] = $card;
        }

        if ($pending) {
            $resolved = $this->resolveYoutubeStills($pending);
            foreach ($resolved as $anilistId => $url) {
                Cache::put('anime_hero_img_' . $anilistId, $url ?? '', 604800);
                if ($url) {
                    $hero[$pending[$anilistId]['index']]['heroUrl'] = $url;
                }
            }
        }

        return $hero;
    }

    /** HEAD-check YouTube maxres stills in parallel; returns anilistId => url|null. */
    protected function resolveYoutubeStills(array $pending): array
    {
        $result = [];
        $mh = curl_multi_init();
        $handles = [];
        foreach ($pending as $anilistId => $info) {
            $ch = curl_init('https://i.ytimg.com/vi/' . $info['yt'] . '/maxresdefault.jpg');
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$anilistId] = $ch;
        }
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0);
        foreach ($handles as $anilistId => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $len = (float) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
            // A real maxres still is tens of KB; YouTube's missing-image
            // placeholder is only ~1-2 KB despite returning HTTP 200.
            $result[$anilistId] = ($code === 200 && $len > 15000)
                ? 'https://i.ytimg.com/vi/' . $pending[$anilistId]['yt'] . '/maxresdefault.jpg'
                : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);

        return $result;
    }

    public function getGenres(): array
    {
        return ['Action', 'Adventure', 'Comedy', 'Drama', 'Fantasy', 'Horror', 'Mecha', 'Music', 'Mystery', 'Psychological', 'Romance', 'Sci-Fi', 'Slice of Life', 'Sports', 'Supernatural', 'Thriller'];
    }

    public function formatAnimeCard(array $m): array
    {
        $title = $m['title']['english'] ?? $m['title']['romaji'] ?? $m['title']['native'] ?? 'Untitled';
        $altTitles = array_values(array_filter(array_unique(array_merge(array_values($m['title'] ?? []), $m['synonyms'] ?? []))));

        $titles = array_filter([
            'romaji' => $m['title']['romaji'] ?? null,
            'english' => $m['title']['english'] ?? null,
            'native' => $m['title']['native'] ?? null,
        ]);
        $seenNames = array_map(fn ($t) => mb_strtolower(trim((string) $t)), array_values($titles));
        $synonyms = [];
        foreach (($m['synonyms'] ?? []) as $syn) {
            $syn = trim((string) $syn);
            $key = mb_strtolower($syn);
            if ($syn === '' || in_array($key, $seenNames, true)) {
                continue;
            }
            $seenNames[] = $key;
            $synonyms[] = $syn;
        }

        $rawDesc = (string) ($m['description'] ?? '');
        $cleanDesc = html_entity_decode(trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $rawDesc))));
        if ($cleanDesc === '') {
            $cleanDesc = 'No synopsis available.';
        }

        $statusMap = [
            'RELEASING' => 'Ongoing',
            'FINISHED' => 'Finished',
            'NOT_YET_RELEASED' => 'Coming Soon',
            'CANCELLED' => 'Cancelled',
            'HIATUS' => 'Hiatus',
        ];

        $startDateLabel = null;
        $sdYear = $m['startDate']['year'] ?? null;
        $sdMonth = $m['startDate']['month'] ?? null;
        $sdDay = $m['startDate']['day'] ?? null;
        if ($sdYear && $sdMonth) {
            $monthNames = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            $mName = $monthNames[(int) $sdMonth] ?? null;
            if ($mName) {
                $startDateLabel = $sdDay
                    ? "{$mName} {$sdDay}, {$sdYear}"
                    : "{$mName} {$sdYear}";
            }
        }

        return [
            'id' => 'al_' . $m['id'],
            'anilistId' => (int) $m['id'],
            'malId' => isset($m['idMal']) && $m['idMal'] ? (int) $m['idMal'] : null,
            'title' => $title,
            'altTitles' => $altTitles,
            'titles' => $titles,
            'synonyms' => $synonyms,
            'description' => $cleanDesc,
            'coverUrl' => $m['coverImage']['extraLarge'] ?? $m['coverImage']['large'] ?? $m['coverImage']['medium'] ?? '',
            'bannerUrl' => $m['bannerImage'] ?? null,
            'trailerId' => (($m['trailer']['site'] ?? '') === 'youtube' && !empty($m['trailer']['id'])) ? $m['trailer']['id'] : null,
            'trailerThumb' => $m['trailer']['thumbnail'] ?? null,
            'heroUrl' => null,
            'status' => $statusMap[$m['status'] ?? ''] ?? ($m['status'] ?? 'Unknown'),
            'statusRaw' => $m['status'] ?? null,
            'format' => $m['format'] ?? 'TV',
            'year' => $sdYear ?? $m['seasonYear'] ?? null,
            'startDate' => $startDateLabel,
            'season' => isset($m['season']) ? trim(ucfirst(strtolower($m['season'])) . ' ' . ($m['seasonYear'] ?? '')) : null,
            'episodes' => $m['episodes'] ?? null,
            'airedEpisodes' => isset($m['nextAiringEpisode']['episode'])
                ? max(0, (int) $m['nextAiringEpisode']['episode'] - 1)
                : null,
            'nextAiringEp' => isset($m['nextAiringEpisode']['episode'])
                ? (int) $m['nextAiringEpisode']['episode']
                : null,
            'nextAiringAt' => isset($m['nextAiringEpisode']['airingAt'])
                ? (int) $m['nextAiringEpisode']['airingAt']
                : null,
            'duration' => $m['duration'] ?? null,
            'score' => isset($m['averageScore']) && $m['averageScore'] ? round($m['averageScore'] / 10, 1) : null,
            'genres' => $m['genres'] ?? [],
            'tags' => $m['genres'] ?? [],
            // Digital-release signals straight from AniList. A title with any
            // of these is known to exist on a streaming platform, which means
            // at least one provider can usually serve it. Titles with none of
            // them are either cinema-only, music videos, or unreleased.
            'streamingSites' => array_values(array_filter(array_map(
                fn ($s) => $s['site'] ?? null,
                $m['streamingEpisodes'] ?? []
            ))),
            'streamingLinks' => array_values(array_filter(array_map(
                fn ($l) => (($l['type'] ?? '') === 'STREAMING') ? ($l['site'] ?? null) : null,
                $m['externalLinks'] ?? []
            ))),
        ];
    }

    /**
     * Whether a title can never be played by any provider we use.
     *
     * AniList lists everything, including cinema-only films that have no
     * digital release at all (e.g. a 2026 theatrical movie). Providers only
     * carry titles that were released digitally, so listing such titles leads
     * to a dead player and a useless "try another server" loop.
     *
     * The check is intentionally conservative:
     *  - an explicit cache flag written after a real playback/success wins;
     *  - music videos are never carried by anime providers;
     *  - only *recent* finished movies with zero streaming signals are
     *    hidden, so older catalogue films are never dropped by mistake.
     */
    public function isUnplayable(array $anime): bool
    {
        $id = (int) ($anime['anilistId'] ?? 0);
        if ($id > 0) {
            if (Cache::get("anime_available_{$id}") === true) {
                return false;
            }
            if (Cache::get("anime_unavailable_{$id}") === true) {
                return true;
            }
        }

        $format = $anime['format'] ?? '';
        if ($format === 'MUSIC') {
            return true;
        }

        $hasStreamingSignal = ! empty($anime['streamingSites']) || ! empty($anime['streamingLinks']);
        if ($hasStreamingSignal) {
            return false;
        }

        $year = (int) ($anime['year'] ?? 0);
        if ($format === 'MOVIE'
            && ($anime['statusRaw'] ?? '') === 'FINISHED'
            && $year > 0
            && $year >= (int) date('Y') - 1) {
            return true;
        }

        return false;
    }

    /** Remember that a title really did resolve a playable stream. */
    public function markAvailable(int $anilistId): void
    {
        if ($anilistId <= 0) {
            return;
        }
        Cache::put("anime_available_{$anilistId}", true, 604800);
        Cache::forget("anime_unavailable_{$anilistId}");
    }

    /** Remember that every provider failed, so listings can hide the title. */
    public function markUnavailable(int $anilistId): void
    {
        if ($anilistId <= 0) {
            return;
        }
        // Short TTL: a provider outage must not hide a good title forever.
        Cache::put("anime_unavailable_{$anilistId}", true, 21600);
    }
}
