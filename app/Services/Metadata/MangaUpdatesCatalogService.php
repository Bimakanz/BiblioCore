<?php

namespace App\Services\Metadata;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * MangaUpdates (Baka-Updates) v1 REST API catalog service.
 *
 * Especially strong for Korean Manhwa, Chinese Manhua, and niche indie manga
 * that are missing from AniList or MyAnimeList. Used to enrich search results
 * and resolve `mu_{seriesId}` detail pages.
 */
class MangaUpdatesCatalogService
{
    protected string $base;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('MANGAUPDATES_API_URL', 'https://api.mangaupdates.com/v1');
        $this->base = rtrim(trim($configured), '/') ?: 'https://api.mangaupdates.com/v1';
    }

    /**
     * Search manga, manhwa, and manhua on MangaUpdates.
     *
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, totalPages: int}
     */
    public function searchManga(string $query, int $page = 1, int $limit = 20): array
    {
        $limit = max(1, min(25, $limit));
        $cacheKey = 'mu_manga_search_v1_' . md5(strtolower(trim($query)) . "|{$page}|{$limit}");

        return Cache::remember($cacheKey, 1800, function () use ($query, $page, $limit) {
            $res = $this->postJson('/series/search', [
                'search' => $query,
                'page' => $page,
                'perpage' => $limit,
                'exclude_genre' => ['Hentai'],
            ]);

            $items = [];
            foreach ($res['results'] ?? [] as $entry) {
                $record = is_array($entry['record'] ?? null) ? $entry['record'] : null;
                if ($record !== null) {
                    $items[] = $this->formatMangaCard($record);
                }
            }

            $total = (int) ($res['total_hits'] ?? count($items));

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
     * Fetch single series detail by MangaUpdates series ID.
     *
     * @return array<string, mixed>|null
     */
    public function getMangaDetail(int $seriesId): ?array
    {
        if ($seriesId <= 0) {
            return null;
        }

        return Cache::remember("mu_manga_detail_v1_{$seriesId}", 86400, function () use ($seriesId) {
            $res = $this->getJson("/series/{$seriesId}");
            if (! is_array($res) || empty($res['series_id'])) {
                return null;
            }

            $card = $this->formatMangaCard($res);
            $associated = [];
            foreach ($res['associated'] ?? [] as $a) {
                if (is_array($a) && ! empty($a['title'])) {
                    $associated[] = html_entity_decode((string) $a['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
            $card['altTitles'] = array_values(array_unique(array_merge([$card['title']], $associated)));

            $authors = [];
            foreach ($res['authors'] ?? [] as $a) {
                if (is_array($a) && ! empty($a['name'])) {
                    $authors[] = (string) $a['name'];
                }
            }
            $authorStr = ! empty($authors) ? implode(', ', array_unique($authors)) : 'Unknown';
            $card['author'] = $authors[0] ?? 'Unknown';
            $card['authors'] = $authorStr;
            $card['artists'] = $authorStr;
            $card['hasIndo'] = true;
            $card['hasEnglish'] = true;
            $card['externalLinks'] = [];
            $card['contentRating'] = 'safe';

            return $card;
        });
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function formatMangaCard(array $record): array
    {
        $id = (int) ($record['series_id'] ?? 0);
        $title = html_entity_decode((string) ($record['title'] ?? 'Untitled'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $cover = (string) ($record['image']['url']['original'] ?? $record['image']['url']['thumb'] ?? '');

        $type = strtolower((string) ($record['type'] ?? 'manga'));
        $format = match ($type) {
            'manhwa' => 'Manhwa',
            'manhua' => 'Manhua',
            'novel' => 'Novel',
            'one-shot', 'oneshot' => 'One-shot',
            default => 'Manga',
        };

        $genres = [];
        foreach ($record['genres'] ?? [] as $g) {
            if (is_array($g) && ! empty($g['genre'])) {
                $genres[] = (string) $g['genre'];
            }
        }

        $status = ! empty($record['completed']) ? 'Completed' : 'Ongoing';
        $year = ! empty($record['year']) && is_numeric($record['year']) ? (int) $record['year'] : null;
        $score = isset($record['bayesian_rating']) && is_numeric($record['bayesian_rating'])
            ? round((float) $record['bayesian_rating'], 1)
            : null;

        return [
            'id' => 'mu_' . $id,
            'mangaUpdatesId' => $id,
            'title' => $title,
            'altTitles' => [$title],
            'description' => trim(strip_tags(html_entity_decode((string) ($record['description'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
            'coverUrl' => $cover,
            'bannerUrl' => null,
            'status' => $status,
            'format' => $format,
            'year' => $year,
            'chapters' => $record['latest_chapter'] ?? null,
            'score' => $score,
            'author' => 'Unknown',
            'genres' => $genres,
            'tags' => $genres,
            'source' => 'mangaupdates',
        ];
    }

    protected function getJson(string $path): ?array
    {
        $url = $this->base . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioCore/1.0');

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($res === false || $code < 200 || $code >= 400) {
            Log::debug("MangaUpdates GET failed ({$code}): {$url}");

            return null;
        }

        $decoded = json_decode((string) $res, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function postJson(string $path, array $payload): ?array
    {
        $url = $this->base . '/' . ltrim($path, '/');
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioCore/1.0');

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($res === false || $code < 200 || $code >= 400) {
            Log::debug("MangaUpdates POST failed ({$code}): {$url}");

            return null;
        }

        $decoded = json_decode((string) $res, true);

        return is_array($decoded) ? $decoded : null;
    }
}
