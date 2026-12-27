<?php

namespace App\Services\Account;

use App\Models\User;
use App\Models\UserLibraryState;

/**
 * Sanitizes, merges, and persists a user's anime/manga reading & watching
 * history plus favorites across devices.
 */
class LibrarySyncService
{
    public const MAX_ANIME_HISTORY = 30;

    public const MAX_MANGA_HISTORY = 50;

    public const MAX_FAVORITES = 200;

    /**
     * Return a user's normalized library payload ready for JSON responses.
     *
     * @return array{animeHistory: array<int, array<string, mixed>>, mangaHistory: array<int, array<string, mixed>>, animeFavorites: array<int, array<string, mixed>>, mangaFavorites: array<int, array<string, mixed>>, syncedAt: ?string}
     */
    public function payloadFor(User $user): array
    {
        $state = $user->libraryState;

        return [
            'animeHistory' => is_array($state?->anime_history) ? $state->anime_history : [],
            'mangaHistory' => is_array($state?->manga_history) ? $state->manga_history : [],
            'animeFavorites' => is_array($state?->anime_favorites) ? $state->anime_favorites : [],
            'mangaFavorites' => is_array($state?->manga_favorites) ? $state->manga_favorites : [],
            'syncedAt' => $state?->synced_at?->toIso8601String(),
        ];
    }

    /**
     * Import an initial guest browser snapshot (from localStorage) right when
     * a user registers a new account.
     *
     * @param  array<string, mixed>|string|null  $snapshot
     */
    public function importSnapshot(User $user, array|string|null $snapshot): UserLibraryState
    {
        if (is_string($snapshot)) {
            $decoded = json_decode($snapshot, true);
            $snapshot = is_array($decoded) ? $decoded : [];
        }

        return $this->sync($user, is_array($snapshot) ? $snapshot : [], 'merge');
    }

    /**
     * Persist library data for a user in either `merge` (default, newest
     * `updatedAt` wins per title) or `replace` (used after explicit item
     * deletion / clear actions) mode.
     *
     * @param  array<string, mixed>  $incoming
     */
    public function sync(User $user, array $incoming, string $mode = 'merge'): UserLibraryState
    {
        $state = UserLibraryState::firstOrNew(['user_id' => $user->id]);

        $prevAnimeHistory = is_array($state->anime_history) ? $state->anime_history : [];
        $prevMangaHistory = is_array($state->manga_history) ? $state->manga_history : [];
        $prevAnimeFavorites = is_array($state->anime_favorites) ? $state->anime_favorites : [];
        $prevMangaFavorites = is_array($state->manga_favorites) ? $state->manga_favorites : [];

        $incomingAnimeHistory = $this->sanitizeAnimeHistory($incoming['animeHistory'] ?? null);
        $incomingMangaHistory = $this->sanitizeMangaHistory($incoming['mangaHistory'] ?? null);
        $incomingAnimeFavs = $this->sanitizeFavorites($incoming['animeFavorites'] ?? null);
        $incomingMangaFavs = $this->sanitizeFavorites($incoming['mangaFavorites'] ?? null);

        if ($mode === 'replace') {
            $nextAnimeHistory = array_key_exists('animeHistory', $incoming) ? $incomingAnimeHistory : $prevAnimeHistory;
            $nextMangaHistory = array_key_exists('mangaHistory', $incoming) ? $incomingMangaHistory : $prevMangaHistory;
            $nextAnimeFavorites = array_key_exists('animeFavorites', $incoming) ? $incomingAnimeFavs : $prevAnimeFavorites;
            $nextMangaFavorites = array_key_exists('mangaFavorites', $incoming) ? $incomingMangaFavs : $prevMangaFavorites;
        } else {
            $nextAnimeHistory = $this->mergeHistory(
                $prevAnimeHistory,
                $incomingAnimeHistory,
                self::MAX_ANIME_HISTORY
            );
            $nextMangaHistory = $this->mergeHistory(
                $prevMangaHistory,
                $incomingMangaHistory,
                self::MAX_MANGA_HISTORY
            );
            $nextAnimeFavorites = $this->mergeFavorites(
                $prevAnimeFavorites,
                $incomingAnimeFavs,
                self::MAX_FAVORITES
            );
            $nextMangaFavorites = $this->mergeFavorites(
                $prevMangaFavorites,
                $incomingMangaFavs,
                self::MAX_FAVORITES
            );
        }

        if ($state->exists
            && $this->sameHistoryState($prevAnimeHistory, $nextAnimeHistory)
            && $this->sameHistoryState($prevMangaHistory, $nextMangaHistory)
            && $this->sameFavoritesState($prevAnimeFavorites, $nextAnimeFavorites)
            && $this->sameFavoritesState($prevMangaFavorites, $nextMangaFavorites)) {
            $user->setRelation('libraryState', $state);

            return $state;
        }

        $state->anime_history = $nextAnimeHistory;
        $state->manga_history = $nextMangaHistory;
        $state->anime_favorites = $nextAnimeFavorites;
        $state->manga_favorites = $nextMangaFavorites;
        $state->synced_at = now();
        $state->save();

        $user->setRelation('libraryState', $state);

        return $state;
    }

    /**
     * Compare two ordered history lists ignoring volatile timestamp metadata.
     *
     * @param  array<int, array<string, mixed>>  $a
     * @param  array<int, array<string, mixed>>  $b
     */
    protected function sameHistoryState(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }

        $volatile = ['updatedAt' => true, 'watchedAt' => true, 'readAt' => true];

        foreach ($a as $i => $rowA) {
            $rowB = $b[$i] ?? null;
            if (! is_array($rowA) || ! is_array($rowB)) {
                if ($rowA !== $rowB) {
                    return false;
                }
                continue;
            }

            $normA = array_diff_key($rowA, $volatile);
            $normB = array_diff_key($rowB, $volatile);
            ksort($normA);
            ksort($normB);

            if ($normA !== $normB) {
                return false;
            }
        }

        return true;
    }

    /**
     * Compare two ordered favorites lists independent of key ordering.
     *
     * @param  array<int, array<string, mixed>>  $a
     * @param  array<int, array<string, mixed>>  $b
     */
    protected function sameFavoritesState(array $a, array $b): bool
    {
        if (count($a) !== count($b)) {
            return false;
        }

        foreach ($a as $i => $rowA) {
            $rowB = $b[$i] ?? null;
            if (! is_array($rowA) || ! is_array($rowB)) {
                if ($rowA !== $rowB) {
                    return false;
                }
                continue;
            }

            $normA = $rowA;
            $normB = $rowB;
            ksort($normA);
            ksort($normB);

            if ($normA !== $normB) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, array<string, mixed>>  $existing
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    protected function mergeHistory(array $existing, array $incoming, int $limit): array
    {
        $byId = [];
        foreach (array_merge($existing, $incoming) as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $ts = (int) ($item['updatedAt'] ?? 0);
            if (! isset($byId[$id]) || $ts >= (int) ($byId[$id]['updatedAt'] ?? 0)) {
                $byId[$id] = $item;
            }
        }

        $merged = array_values($byId);
        usort($merged, fn ($a, $b) => ((int) ($b['updatedAt'] ?? 0)) <=> ((int) ($a['updatedAt'] ?? 0)));

        return array_slice($merged, 0, $limit);
    }

    /**
     * @param  array<int, array<string, mixed>>  $existing
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    protected function mergeFavorites(array $existing, array $incoming, int $limit): array
    {
        $seen = [];
        $out = [];
        // Incoming first so newly bookmarked items sit at the top.
        foreach (array_merge($incoming, $existing) as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $item;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function sanitizeAnimeHistory(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach (array_slice($raw, 0, self::MAX_ANIME_HISTORY) as $row) {
            if (! is_array($row) || empty($row['id'])) {
                continue;
            }
            $out[] = [
                'id' => mb_substr((string) $row['id'], 0, 120),
                'title' => mb_substr((string) ($row['title'] ?? 'Untitled'), 0, 255),
                'coverUrl' => mb_substr((string) ($row['coverUrl'] ?? ''), 0, 500),
                'bannerUrl' => mb_substr((string) ($row['bannerUrl'] ?? ''), 0, 500),
                'episodeId' => mb_substr((string) ($row['episodeId'] ?? ''), 0, 255),
                'episodeNumber' => max(0, (int) ($row['episodeNumber'] ?? 0)),
                'positionSec' => max(0, (int) ($row['positionSec'] ?? 0)),
                'durationSec' => max(0, (int) ($row['durationSec'] ?? 0)),
                'server' => mb_substr((string) ($row['server'] ?? ''), 0, 32),
                'audio' => ($row['audio'] ?? '') === 'dub' ? 'dub' : 'sub',
                'finished' => (bool) ($row['finished'] ?? false),
                'updatedAt' => max(0, (int) ($row['updatedAt'] ?? 0)) ?: (int) round(microtime(true) * 1000),
                'watchedAt' => mb_substr((string) ($row['watchedAt'] ?? now()->toIso8601String()), 0, 64),
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function sanitizeMangaHistory(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach (array_slice($raw, 0, self::MAX_MANGA_HISTORY) as $row) {
            if (! is_array($row) || empty($row['id'])) {
                continue;
            }
            $out[] = [
                'id' => mb_substr((string) $row['id'], 0, 120),
                'title' => mb_substr((string) ($row['title'] ?? 'Untitled'), 0, 255),
                'coverUrl' => mb_substr((string) ($row['coverUrl'] ?? ''), 0, 500),
                'chapterId' => mb_substr((string) ($row['chapterId'] ?? ''), 0, 255),
                'chapterNumber' => mb_substr((string) ($row['chapterNumber'] ?? '0'), 0, 32),
                'chapterTitle' => mb_substr((string) ($row['chapterTitle'] ?? ''), 0, 255),
                'source' => mb_substr((string) ($row['source'] ?? 'MangaDex'), 0, 64),
                'language' => mb_substr((string) ($row['language'] ?? 'id'), 0, 16),
                'readPath' => isset($row['readPath']) ? mb_substr((string) $row['readPath'], 0, 500) : null,
                'page' => max(1, (int) ($row['page'] ?? 1)),
                'totalPages' => max(0, (int) ($row['totalPages'] ?? 0)),
                'updatedAt' => max(0, (int) ($row['updatedAt'] ?? 0)) ?: (int) round(microtime(true) * 1000),
                'readAt' => mb_substr((string) ($row['readAt'] ?? ''), 0, 64),
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function sanitizeFavorites(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach (array_slice($raw, 0, self::MAX_FAVORITES) as $row) {
            if (! is_array($row) || empty($row['id'])) {
                continue;
            }
            $item = [
                'id' => mb_substr((string) $row['id'], 0, 120),
                'title' => mb_substr((string) ($row['title'] ?? 'Untitled'), 0, 255),
                'coverUrl' => mb_substr((string) ($row['coverUrl'] ?? ''), 0, 500),
                'status' => mb_substr((string) ($row['status'] ?? 'Ongoing'), 0, 64),
            ];
            if (! empty($row['format'])) {
                $item['format'] = mb_substr((string) $row['format'], 0, 32);
            }
            $out[] = $item;
        }

        return $out;
    }
}
