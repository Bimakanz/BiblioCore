<?php

namespace App\Services\Metadata;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kitsu Edge API catalog service for Manga/Manhwa/Manhua and Anime.
 *
 * Used to enrich search results when primary catalogs return few hits, and as
 * a reliable fallback when AniList / MangaDex / Jikan are rate-limited.
 */
class KitsuCatalogService
{
    protected string $base;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('KITSU_API_URL', 'https://kitsu.io/api/edge');
        $this->base = rtrim(trim($configured), '/') ?: 'https://kitsu.io/api/edge';
    }

    /**
     * Search manga, manhwa, and manhua on Kitsu.
     *
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, totalPages: int}
     */
    public function searchManga(string $query, int $page = 1, int $limit = 20): array
    {
        $limit = max(1, min(20, $limit));
        $offset = max(0, ($page - 1) * $limit);
        $cacheKey = 'kitsu_manga_search_v1_' . md5(strtolower(trim($query)) . "|{$page}|{$limit}");

        return Cache::remember($cacheKey, 1800, function () use ($query, $page, $limit, $offset) {
            $res = $this->getJson('/manga', [
                'filter[text]' => $query,
                'page[limit]' => $limit,
                'page[offset]' => $offset,
            ]);

            $items = [];
            foreach ($res['data'] ?? [] as $row) {
                if (is_array($row)) {
                    $items[] = $this->formatMangaCard($row);
                }
            }

            $total = (int) ($res['meta']['count'] ?? count($items));

            return [
                'data' => $items,
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'totalPages' => max(1, (int) ceil($total / $limit)),
            ];
        });
    }

    /**
     * Get single manga detail by Kitsu numeric ID.
     *
     * @return array<string, mixed>|null
     */
    public function getMangaDetail(int $kitsuId): ?array
    {
        if ($kitsuId <= 0) {
            return null;
        }

        return Cache::remember("kitsu_manga_detail_v1_{$kitsuId}", 86400, function () use ($kitsuId) {
            $res = $this->getJson("/manga/{$kitsuId}");
            $row = $res['data'] ?? null;
            if (! is_array($row)) {
                return null;
            }

            $card = $this->formatMangaCard($row);
            $card['authors'] = 'Unknown';
            $card['artists'] = 'Unknown';
            $card['hasIndo'] = true;
            $card['hasEnglish'] = true;
            $card['externalLinks'] = [];
            $card['contentRating'] = 'safe';

            return $card;
        });
    }

    /**
     * Search anime on Kitsu.
     *
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, totalPages: int}
     */
    public function searchAnime(string $query, int $page = 1, int $limit = 20): array
    {
        $limit = max(1, min(20, $limit));
        $offset = max(0, ($page - 1) * $limit);
        $cacheKey = 'kitsu_anime_search_v1_' . md5(strtolower(trim($query)) . "|{$page}|{$limit}");

        return Cache::remember($cacheKey, 1800, function () use ($query, $page, $limit, $offset) {
            $res = $this->getJson('/anime', [
                'filter[text]' => $query,
                'page[limit]' => $limit,
                'page[offset]' => $offset,
            ]);

            $items = [];
            foreach ($res['data'] ?? [] as $row) {
                if (is_array($row)) {
                    $items[] = $this->formatAnimeCard($row);
                }
            }

            $total = (int) ($res['meta']['count'] ?? count($items));

            return [
                'data' => $items,
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'totalPages' => max(1, (int) ceil($total / $limit)),
            ];
        });
    }

    /**
     * Get single anime detail by Kitsu numeric ID.
     *
     * @return array<string, mixed>|null
     */
    public function getAnimeDetail(int $kitsuId): ?array
    {
        if ($kitsuId <= 0) {
            return null;
        }

        return Cache::remember("kitsu_anime_detail_v1_{$kitsuId}", 86400, function () use ($kitsuId) {
            $res = $this->getJson("/anime/{$kitsuId}");
            $row = $res['data'] ?? null;

            return is_array($row) ? $this->formatAnimeCard($row) : null;
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function formatMangaCard(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $attr = is_array($row['attributes'] ?? null) ? $row['attributes'] : [];
        $titles = is_array($attr['titles'] ?? null) ? $attr['titles'] : [];

        $title = (string) ($titles['en'] ?? $titles['en_us'] ?? $attr['canonicalTitle'] ?? $titles['en_jp'] ?? 'Untitled');
        $altTitles = array_values(array_unique(array_filter(array_merge(
            array_values($titles),
            [$attr['canonicalTitle'] ?? null],
            is_array($attr['abbreviatedTitles'] ?? null) ? $attr['abbreviatedTitles'] : []
        ))));

        $poster = is_array($attr['posterImage'] ?? null) ? $attr['posterImage'] : [];
        $cover = (string) ($poster['large'] ?? $poster['medium'] ?? $poster['original'] ?? '');

        $subtype = strtolower((string) ($attr['subtype'] ?? 'manga'));
        $format = match ($subtype) {
            'manhwa' => 'Manhwa',
            'manhua' => 'Manhua',
            'novel', 'oel' => 'Novel',
            'oneshot' => 'One-shot',
            default => 'Manga',
        };

        $status = match (strtolower((string) ($attr['status'] ?? ''))) {
            'current' => 'Ongoing',
            'finished' => 'Completed',
            'tba', 'unreleased', 'upcoming' => 'Upcoming',
            default => 'Ongoing',
        };

        $year = null;
        if (! empty($attr['startDate']) && preg_match('/^(\d{4})/', (string) $attr['startDate'], $ym)) {
            $year = (int) $ym[1];
        }

        $score = isset($attr['averageRating']) && is_numeric($attr['averageRating'])
            ? round(((float) $attr['averageRating']) / 10, 1)
            : null;

        return [
            'id' => 'kitsu_m_' . $id,
            'kitsuId' => $id,
            'title' => $title,
            'altTitles' => $altTitles,
            'description' => trim(strip_tags((string) ($attr['synopsis'] ?? $attr['description'] ?? ''))),
            'coverUrl' => $cover,
            'bannerUrl' => is_array($attr['coverImage'] ?? null) ? ($attr['coverImage']['large'] ?? $attr['coverImage']['original'] ?? null) : null,
            'status' => $status,
            'format' => $format,
            'year' => $year,
            'chapters' => $attr['chapterCount'] ?? null,
            'score' => $score,
            'author' => 'Unknown',
            'genres' => [],
            'tags' => [],
            'source' => 'kitsu',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function formatAnimeCard(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $attr = is_array($row['attributes'] ?? null) ? $row['attributes'] : [];
        $titles = is_array($attr['titles'] ?? null) ? $attr['titles'] : [];

        $title = (string) ($titles['en'] ?? $attr['canonicalTitle'] ?? $titles['en_jp'] ?? 'Untitled');
        $altTitles = array_values(array_unique(array_filter(array_merge(
            array_values($titles),
            [$attr['canonicalTitle'] ?? null],
            is_array($attr['abbreviatedTitles'] ?? null) ? $attr['abbreviatedTitles'] : []
        ))));

        $poster = is_array($attr['posterImage'] ?? null) ? $attr['posterImage'] : [];
        $cover = (string) ($poster['large'] ?? $poster['medium'] ?? $poster['original'] ?? '');

        $statusRaw = match (strtolower((string) ($attr['status'] ?? ''))) {
            'current' => 'RELEASING',
            'finished' => 'FINISHED',
            'tba', 'unreleased', 'upcoming' => 'NOT_YET_RELEASED',
            default => 'UNKNOWN',
        };
        $statusLabel = match ($statusRaw) {
            'RELEASING' => 'Airing',
            'FINISHED' => 'Finished',
            'NOT_YET_RELEASED' => 'Upcoming',
            default => 'Unknown',
        };

        $year = null;
        if (! empty($attr['startDate']) && preg_match('/^(\d{4})/', (string) $attr['startDate'], $ym)) {
            $year = (int) $ym[1];
        }

        $score = isset($attr['averageRating']) && is_numeric($attr['averageRating'])
            ? round(((float) $attr['averageRating']) / 10, 1)
            : null;

        return [
            'id' => 'kitsu_' . $id,
            'anilistId' => 0,
            'kitsuId' => $id,
            'title' => $title,
            'titleRomaji' => (string) ($titles['en_jp'] ?? $attr['canonicalTitle'] ?? $title),
            'titleEnglish' => $titles['en'] ?? null,
            'titleNative' => $titles['ja_jp'] ?? null,
            'altTitles' => $altTitles,
            'description' => trim(strip_tags((string) ($attr['synopsis'] ?? $attr['description'] ?? ''))),
            'coverUrl' => $cover,
            'bannerUrl' => is_array($attr['coverImage'] ?? null) ? ($attr['coverImage']['large'] ?? $attr['coverImage']['original'] ?? null) : null,
            'trailerId' => ! empty($attr['youtubeVideoId']) ? (string) $attr['youtubeVideoId'] : null,
            'trailerThumb' => null,
            'heroUrl' => null,
            'status' => $statusLabel,
            'statusRaw' => $statusRaw,
            'format' => strtoupper((string) ($attr['subtype'] ?? 'TV')),
            'year' => $year,
            'startDate' => $attr['startDate'] ?? null,
            'season' => null,
            'episodes' => $attr['episodeCount'] ?? null,
            'airedEpisodes' => null,
            'nextAiringEp' => null,
            'nextAiringAt' => null,
            'duration' => $attr['episodeLength'] ?? null,
            'score' => $score,
            'genres' => [],
            'tags' => [],
            'streamingSites' => [],
            'streamingLinks' => [],
            'source' => 'kitsu',
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    protected function getJson(string $path, array $query = []): ?array
    {
        $url = $this->base . '/' . ltrim($path, '/');
        if (! empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/vnd.api+json']);
        curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioCore/1.0');

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($res === false || $code < 200 || $code >= 400) {
            Log::debug("Kitsu API failed ({$code}): {$url}");

            return null;
        }

        $decoded = json_decode((string) $res, true);

        return is_array($decoded) ? $decoded : null;
    }
}
