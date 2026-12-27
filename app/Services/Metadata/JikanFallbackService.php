<?php

namespace App\Services\Metadata;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Jikan API v4 (MyAnimeList) metadata fallback for both Anime and Manga.
 *
 * Only invoked when the primary AniList GraphQL catalog fails or rate-limits,
 * ensuring the homepage and search never render blank during upstream hiccups.
 * Uses short timeouts (2s connect / 4s total) and aggressive caching so it
 * stays fast on serverless runtimes like Vercel.
 */
class JikanFallbackService
{
    protected string $base;

    public function __construct()
    {
        $this->base = rtrim((string) env('JIKAN_API_URL', 'https://api.jikan.moe/v4'), '/');
    }

    protected function getJson(string $path, array $query = []): ?array
    {
        $url = $this->base . '/' . ltrim($path, '/');
        if (! empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioCore/1.0 (+https://github.com/Bimakanz/BiblioCore)');

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code < 200 || $code >= 400) {
            Log::debug("Jikan fallback failed ({$code}): {$url}");

            return null;
        }

        $decoded = json_decode($res, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Fallback anime home sections (trending, season, top, upcoming).
     *
     * @return array<string, array<int, array<string, mixed>>>|null
     */
    public function animeHomeSections(): ?array
    {
        return Cache::remember('jikan_anime_home_v1', 1800, function () {
            $airing = $this->getJson('/top/anime', ['filter' => 'airing', 'limit' => 12, 'sfw' => 'true']);
            $popular = $this->getJson('/top/anime', ['filter' => 'bypopularity', 'limit' => 12, 'sfw' => 'true']);
            $upcoming = $this->getJson('/top/anime', ['filter' => 'upcoming', 'limit' => 10, 'sfw' => 'true']);

            $trendingList = array_map([$this, 'formatAnimeCard'], $airing['data'] ?? []);
            $topList = array_map([$this, 'formatAnimeCard'], $popular['data'] ?? []);
            $upcomingList = array_map([$this, 'formatAnimeCard'], $upcoming['data'] ?? []);

            if (empty($trendingList) && empty($topList)) {
                return null;
            }

            return [
                'trending' => $trendingList,
                'season' => $trendingList,
                'top' => $topList,
                'upcoming' => $upcomingList,
            ];
        });
    }

    /**
     * Fallback paginated anime catalog.
     */
    public function getPopularAnime(int $page = 1, int $limit = 24, string $category = 'popular'): array
    {
        $limit = max(1, min(25, $limit));
        $filter = match ($category) {
            'trending', 'season', 'ongoing' => 'airing',
            'upcoming' => 'upcoming',
            'top' => null,
            default => 'bypopularity',
        };

        $params = ['page' => $page, 'limit' => $limit, 'sfw' => 'true'];
        if ($filter !== null) {
            $params['filter'] = $filter;
        }

        $json = $this->getJson('/top/anime', $params);
        $items = array_map([$this, 'formatAnimeCard'], $json['data'] ?? []);
        $pagination = $json['pagination'] ?? [];

        return [
            'data' => $items,
            'total' => (int) ($pagination['items']['total'] ?? count($items)),
            'page' => $page,
            'limit' => $limit,
            'totalPages' => max(1, (int) ($pagination['last_visible_page'] ?? 1)),
        ];
    }

    /**
     * Fallback anime search.
     */
    public function searchAnime(string $query, int $page = 1, int $limit = 24): array
    {
        $limit = max(1, min(25, $limit));
        $json = $this->getJson('/anime', [
            'q' => $query,
            'page' => $page,
            'limit' => $limit,
            'sfw' => 'true',
        ]);

        $items = array_map([$this, 'formatAnimeCard'], $json['data'] ?? []);
        $pagination = $json['pagination'] ?? [];

        return [
            'data' => $items,
            'total' => (int) ($pagination['items']['total'] ?? count($items)),
            'page' => $page,
            'limit' => $limit,
            'totalPages' => max(1, (int) ($pagination['last_visible_page'] ?? 1)),
        ];
    }

    /**
     * Fallback anime detail by MAL ID.
     */
    public function getAnimeDetail(int $malId): ?array
    {
        if ($malId <= 0) {
            return null;
        }

        return Cache::remember("jikan_anime_detail_v1_{$malId}", 86400, function () use ($malId) {
            $json = $this->getJson("/anime/{$malId}/full");
            $m = $json['data'] ?? null;
            if (! is_array($m)) {
                return null;
            }

            $card = $this->formatAnimeCard($m);
            $card['studios'] = array_values(array_filter(array_map(
                fn ($s) => $s['name'] ?? null,
                $m['studios'] ?? []
            )));
            $card['relations'] = [];
            $card['recommendations'] = [];

            return $card;
        });
    }

    /**
     * Fallback paginated manga/manhwa/manhua catalog.
     */
    public function getPopularManga(int $page = 1, int $limit = 24, string $category = 'popular'): array
    {
        $limit = max(1, min(25, $limit));
        $params = ['page' => $page, 'limit' => $limit, 'sfw' => 'true'];
        if ($category === 'ongoing' || $category === 'trending') {
            $params['filter'] = 'publishing';
        } elseif ($category === 'popular') {
            $params['filter'] = 'bypopularity';
        }
        // 'top' intentionally omits filter so Jikan /top/manga returns highest-scored titles.

        $json = $this->getJson('/top/manga', $params);
        $items = array_map([$this, 'formatMangaCard'], $json['data'] ?? []);
        $pagination = $json['pagination'] ?? [];

        return [
            'data' => $items,
            'total' => (int) ($pagination['items']['total'] ?? count($items)),
            'page' => $page,
            'limit' => $limit,
            'totalPages' => max(1, (int) ($pagination['last_visible_page'] ?? 1)),
        ];
    }

    /**
     * Fallback manga/manhwa/manhua search.
     */
    public function searchManga(string $query, int $page = 1, int $limit = 24): array
    {
        $limit = max(1, min(25, $limit));
        $json = $this->getJson('/manga', [
            'q' => $query,
            'page' => $page,
            'limit' => $limit,
            'sfw' => 'true',
        ]);

        $items = array_map([$this, 'formatMangaCard'], $json['data'] ?? []);
        $pagination = $json['pagination'] ?? [];

        return [
            'data' => $items,
            'total' => (int) ($pagination['items']['total'] ?? count($items)),
            'page' => $page,
            'limit' => $limit,
            'totalPages' => max(1, (int) ($pagination['last_visible_page'] ?? 1)),
        ];
    }

    /**
     * Fallback manga detail by MAL ID.
     */
    public function getMangaDetail(int $malId): ?array
    {
        if ($malId <= 0) {
            return null;
        }

        return Cache::remember("jikan_manga_detail_v1_{$malId}", 86400, function () use ($malId) {
            $json = $this->getJson("/manga/{$malId}/full");
            $m = $json['data'] ?? null;
            if (! is_array($m)) {
                return null;
            }

            return $this->formatMangaCard($m);
        });
    }

    protected function formatAnimeCard(array $m): array
    {
        $malId = (int) ($m['mal_id'] ?? 0);
        $title = (string) ($m['title_english'] ?: ($m['title'] ?? 'Untitled'));
        $altTitles = array_values(array_unique(array_filter([
            $m['title'] ?? null,
            $m['title_english'] ?? null,
            $m['title_japanese'] ?? null,
            ...($m['title_synonyms'] ?? []),
        ])));

        $statusRaw = match (strtolower((string) ($m['status'] ?? ''))) {
            'currently airing' => 'RELEASING',
            'finished airing' => 'FINISHED',
            'not yet aired' => 'NOT_YET_RELEASED',
            default => 'UNKNOWN',
        };

        $statusLabel = match ($statusRaw) {
            'RELEASING' => 'Airing',
            'FINISHED' => 'Finished',
            'NOT_YET_RELEASED' => 'Upcoming',
            default => (string) ($m['status'] ?? 'Unknown'),
        };

        $cover = $m['images']['webp']['large_image_url']
            ?? $m['images']['jpg']['large_image_url']
            ?? $m['images']['jpg']['image_url']
            ?? '';

        $trailerId = $m['trailer']['youtube_id'] ?? null;
        $durationMin = null;
        if (! empty($m['duration']) && preg_match('/(\d+)\s*min/i', (string) $m['duration'], $dm)) {
            $durationMin = (int) $dm[1];
        }

        $genres = array_values(array_filter(array_map(
            fn ($g) => $g['name'] ?? null,
            $m['genres'] ?? []
        )));

        return [
            'id' => 'mal_' . $malId,
            'anilistId' => 0,
            'malId' => $malId,
            'title' => $title,
            'titleRomaji' => (string) ($m['title'] ?? $title),
            'titleEnglish' => $m['title_english'] ?? null,
            'titleNative' => $m['title_japanese'] ?? null,
            'altTitles' => $altTitles,
            'description' => trim(strip_tags((string) ($m['synopsis'] ?? ''))),
            'coverUrl' => $cover,
            'bannerUrl' => null,
            'trailerId' => is_string($trailerId) && $trailerId !== '' ? $trailerId : null,
            'trailerThumb' => $m['trailer']['images']['maximum_image_url'] ?? $m['trailer']['images']['large_image_url'] ?? null,
            'heroUrl' => null,
            'status' => $statusLabel,
            'statusRaw' => $statusRaw,
            'format' => strtoupper((string) ($m['type'] ?? 'TV')),
            'year' => $m['year'] ?? ($m['aired']['prop']['from']['year'] ?? null),
            'startDate' => $m['aired']['string'] ?? null,
            'season' => ! empty($m['season']) ? trim(ucfirst((string) $m['season']) . ' ' . ($m['year'] ?? '')) : null,
            'episodes' => $m['episodes'] ?? null,
            'airedEpisodes' => null,
            'nextAiringEp' => null,
            'nextAiringAt' => null,
            'duration' => $durationMin,
            'score' => isset($m['score']) && is_numeric($m['score']) ? round((float) $m['score'], 1) : null,
            'genres' => $genres,
            'tags' => $genres,
            'streamingSites' => [],
            'streamingLinks' => [],
            'source' => 'jikan',
        ];
    }

    protected function formatMangaCard(array $m): array
    {
        $malId = (int) ($m['mal_id'] ?? 0);
        $title = (string) ($m['title_english'] ?: ($m['title'] ?? 'Untitled'));
        $altTitles = array_values(array_unique(array_filter([
            $m['title'] ?? null,
            $m['title_english'] ?? null,
            $m['title_japanese'] ?? null,
            ...($m['title_synonyms'] ?? []),
        ])));

        $cover = $m['images']['webp']['large_image_url']
            ?? $m['images']['jpg']['large_image_url']
            ?? $m['images']['jpg']['image_url']
            ?? '';

        $type = strtolower((string) ($m['type'] ?? 'manga'));
        $format = match ($type) {
            'manhwa' => 'Manhwa',
            'manhua' => 'Manhua',
            'novel', 'light novel' => 'Novel',
            'one-shot' => 'One-shot',
            default => 'Manga',
        };

        $status = match (strtolower((string) ($m['status'] ?? ''))) {
            'publishing' => 'Ongoing',
            'finished' => 'Completed',
            'on hiatus' => 'Hiatus',
            default => (string) ($m['status'] ?? 'Ongoing'),
        };

        $genres = array_values(array_filter(array_map(
            fn ($g) => $g['name'] ?? null,
            $m['genres'] ?? []
        )));

        $authors = array_values(array_filter(array_map(
            fn ($a) => $a['name'] ?? null,
            $m['authors'] ?? []
        )));

        return [
            'id' => 'jikan_' . $malId,
            'malId' => $malId,
            'title' => $title,
            'altTitles' => $altTitles,
            'description' => trim(strip_tags((string) ($m['synopsis'] ?? ''))),
            'coverUrl' => $cover,
            'bannerUrl' => null,
            'status' => $status,
            'format' => $format,
            'year' => $m['published']['prop']['from']['year'] ?? null,
            'chapters' => $m['chapters'] ?? null,
            'score' => isset($m['score']) && is_numeric($m['score']) ? round((float) $m['score'], 1) : null,
            'author' => $authors[0] ?? 'Unknown',
            'genres' => $genres,
            'tags' => $genres,
            'source' => 'jikan',
        ];
    }
}
