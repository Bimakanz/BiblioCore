<?php

namespace App\Services\Metadata;

use Illuminate\Support\Facades\Cache;

/**
 * Resolves crisp HD landscape hero banners for Home Anime and Home Manga slides
 * without hurting initial page load or TTFB.
 *
 * Strategy:
 *  - Evaluates a small pool of top trending candidates (up to 12) so titles with
 *    genuine HD landscape banners are prioritized for the 6 hero slots.
 *  - Anime priority: TMDB w1280 backdrop (optional, when TMDB_API_KEY is set)
 *    > AniList bannerImage > Kitsu coverImage (large/original)
 *    > YouTube maxresdefault (1280x720, HEAD size-verified).
 *  - Manga priority: AniList bannerImage > Kitsu coverImage (large/original).
 *  - Never stretches low-res 480x360 YouTube thumbnails or vertical posters full-bleed:
 *    unresolved slides are tagged `heroArtType = 'portrait'` so the view renders
 *    a sharp Cinematic Split layout (ambient blur backdrop + crisp framed poster).
 *  - Every lookup (hit or miss) is cached for 7 days and executed in parallel with
 *    strict timeouts so warm requests incur 0ms upstream latency.
 */
class HeroArtworkService
{
    public const CACHE_TTL = 604800; // 7 days

    protected string $kitsuBase;

    protected string $tmdbKey;

    public function __construct(?string $kitsuBase = null, ?string $tmdbKey = null)
    {
        $configuredKitsu = $kitsuBase ?? (string) env('KITSU_API_URL', 'https://kitsu.io/api/edge');
        $this->kitsuBase = rtrim(trim($configuredKitsu), '/') ?: 'https://kitsu.io/api/edge';
        $this->tmdbKey = trim((string) ($tmdbKey ?? config('services.tmdb.key', '')));
    }

    /**
     * Enrich anime trending cards and pick up to $limit hero slides,
     * prioritizing titles with true HD landscape artwork.
     *
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    public function enrichAnimeHero(array $cards, int $limit = 6): array
    {
        return $this->enrichHeroPool($cards, 'anime', $limit);
    }

    /**
     * Enrich manga catalogue cards and pick up to $limit hero slides,
     * prioritizing titles with true HD landscape artwork.
     *
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    public function enrichMangaHero(array $cards, int $limit = 6): array
    {
        return $this->enrichHeroPool($cards, 'manga', $limit);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    protected function enrichHeroPool(array $cards, string $type, int $limit): array
    {
        if (empty($cards) || $limit <= 0) {
            return [];
        }

        // Deduplicate by normalized title and inspect up to 2x limit candidates
        // so we can fill hero slots with HD landscape banners first.
        $poolSize = max($limit * 2, 12);
        $pool = [];
        $seenTitles = [];

        foreach ($cards as $card) {
            if (! is_array($card)) {
                continue;
            }
            $norm = $this->normalizeTitle((string) ($card['title'] ?? ''));
            if ($norm === '' || isset($seenTitles[$norm])) {
                continue;
            }
            $seenTitles[$norm] = true;
            $pool[] = $card;
            if (count($pool) >= $poolSize) {
                break;
            }
        }

        if (empty($pool)) {
            return [];
        }

        $pendingTmdb = [];
        $pendingKitsu = [];
        $pendingYoutube = [];

        foreach ($pool as $idx => $card) {
            $cacheId = $this->cardCacheId($card, $type);
            $cacheKey = "hero_art_v1_{$type}_{$cacheId}";

            // 1. Optional TMDB 16:9 w1280 backdrop (Anime only, highest quality)
            if ($type === 'anime' && $this->tmdbKey !== '') {
                $tmdbCacheKey = "hero_tmdb_v1_{$cacheId}";
                $cachedTmdb = Cache::get($tmdbCacheKey);
                if (is_array($cachedTmdb)) {
                    if (! empty($cachedTmdb['url'])) {
                        $pool[$idx]['heroUrl'] = $cachedTmdb['url'];
                        $pool[$idx]['heroArtType'] = 'landscape';
                        $pool[$idx]['heroSource'] = 'tmdb';
                        continue;
                    }
                } elseif (! $this->shouldSkipLiveLookups()) {
                    $pendingTmdb[$idx] = [
                        'cacheKey' => $tmdbCacheKey,
                        'title' => (string) ($card['title'] ?? ''),
                        'altTitles' => is_array($card['altTitles'] ?? null) ? $card['altTitles'] : [],
                        'year' => isset($card['year']) ? (int) $card['year'] : null,
                        'format' => (string) ($card['format'] ?? 'TV'),
                    ];
                    continue;
                }
            }

            // 2. AniList bannerImage (already available with 0 extra latency)
            $anilistBanner = trim((string) ($card['bannerUrl'] ?? ''));
            if ($anilistBanner !== '') {
                $pool[$idx]['heroUrl'] = $anilistBanner;
                $pool[$idx]['heroArtType'] = 'landscape';
                $pool[$idx]['heroSource'] = 'anilist';
                continue;
            }

            // 3. Cached Kitsu / YouTube lookup
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                if (! empty($cached['url'])) {
                    $pool[$idx]['heroUrl'] = $cached['url'];
                    $pool[$idx]['heroArtType'] = 'landscape';
                    $pool[$idx]['heroSource'] = (string) ($cached['source'] ?? 'cache');
                } else {
                    $pool[$idx]['heroUrl'] = null;
                    $pool[$idx]['heroArtType'] = 'portrait';
                    $pool[$idx]['heroSource'] = 'portrait';
                }
                continue;
            }

            // Queue live lookup for candidates without AniList banner
            if (! $this->shouldSkipLiveLookups()) {
                $pendingKitsu[$idx] = [
                    'cacheKey' => $cacheKey,
                    'title' => (string) ($card['title'] ?? ''),
                    'altTitles' => is_array($card['altTitles'] ?? null) ? $card['altTitles'] : [],
                    'type' => $type,
                ];
                if ($type === 'anime' && ! empty($card['trailerId'])) {
                    $pendingYoutube[$idx] = [
                        'cacheKey' => $cacheKey,
                        'yt' => (string) $card['trailerId'],
                    ];
                }
            } else {
                $pool[$idx]['heroUrl'] = null;
                $pool[$idx]['heroArtType'] = 'portrait';
                $pool[$idx]['heroSource'] = 'portrait';
            }
        }

        // Resolve optional TMDB batch in parallel
        if (! empty($pendingTmdb)) {
            $tmdbHits = $this->resolveTmdbBackdrops($pendingTmdb);
            foreach ($pendingTmdb as $idx => $meta) {
                $url = $tmdbHits[$idx] ?? null;
                Cache::put($meta['cacheKey'], ['url' => $url, 'source' => $url ? 'tmdb' : 'none'], self::CACHE_TTL);

                if ($url) {
                    $pool[$idx]['heroUrl'] = $url;
                    $pool[$idx]['heroArtType'] = 'landscape';
                    $pool[$idx]['heroSource'] = 'tmdb';
                    continue;
                }

                // Fall back to AniList banner if TMDB missed
                $anilistBanner = trim((string) ($pool[$idx]['bannerUrl'] ?? ''));
                if ($anilistBanner !== '') {
                    $pool[$idx]['heroUrl'] = $anilistBanner;
                    $pool[$idx]['heroArtType'] = 'landscape';
                    $pool[$idx]['heroSource'] = 'anilist';
                    continue;
                }

                // Otherwise queue Kitsu / YouTube fallback
                $cacheId = $this->cardCacheId($pool[$idx], $type);
                $cacheKey = "hero_art_v1_{$type}_{$cacheId}";
                $cached = Cache::get($cacheKey);
                if (is_array($cached)) {
                    $pool[$idx]['heroUrl'] = $cached['url'] ?? null;
                    $pool[$idx]['heroArtType'] = ! empty($cached['url']) ? 'landscape' : 'portrait';
                    $pool[$idx]['heroSource'] = ! empty($cached['url']) ? (string) ($cached['source'] ?? 'cache') : 'portrait';
                } else {
                    $pendingKitsu[$idx] = [
                        'cacheKey' => $cacheKey,
                        'title' => (string) ($pool[$idx]['title'] ?? ''),
                        'altTitles' => is_array($pool[$idx]['altTitles'] ?? null) ? $pool[$idx]['altTitles'] : [],
                        'type' => $type,
                    ];
                    if (! empty($pool[$idx]['trailerId'])) {
                        $pendingYoutube[$idx] = [
                            'cacheKey' => $cacheKey,
                            'yt' => (string) $pool[$idx]['trailerId'],
                        ];
                    }
                }
            }
        }

        // Resolve Kitsu coverImage batch in parallel (only for titles missing AniList banner)
        $kitsuHits = ! empty($pendingKitsu) ? $this->resolveKitsuBanners($pendingKitsu) : [];

        // Only check YouTube maxresdefault for anime that also missed Kitsu
        $remainingYoutube = [];
        foreach ($pendingYoutube as $idx => $meta) {
            if (empty($kitsuHits[$idx])) {
                $remainingYoutube[$idx] = $meta;
            }
        }
        $ytHits = ! empty($remainingYoutube) ? $this->resolveYoutubeStills($remainingYoutube) : [];

        foreach ($pendingKitsu as $idx => $meta) {
            $kitsuUrl = $kitsuHits[$idx] ?? null;
            $ytUrl = $ytHits[$idx] ?? null;

            if ($kitsuUrl) {
                Cache::put($meta['cacheKey'], ['url' => $kitsuUrl, 'source' => 'kitsu'], self::CACHE_TTL);
                $pool[$idx]['heroUrl'] = $kitsuUrl;
                $pool[$idx]['heroArtType'] = 'landscape';
                $pool[$idx]['heroSource'] = 'kitsu';
            } elseif ($ytUrl) {
                Cache::put($meta['cacheKey'], ['url' => $ytUrl, 'source' => 'youtube'], self::CACHE_TTL);
                $pool[$idx]['heroUrl'] = $ytUrl;
                $pool[$idx]['heroArtType'] = 'landscape';
                $pool[$idx]['heroSource'] = 'youtube';
            } else {
                Cache::put($meta['cacheKey'], ['url' => null, 'source' => 'portrait'], self::CACHE_TTL);
                $pool[$idx]['heroUrl'] = null;
                $pool[$idx]['heroArtType'] = 'portrait';
                $pool[$idx]['heroSource'] = 'portrait';
            }
        }

        // Prioritize slides with genuine HD landscape banners first, preserving
        // trending order within each group; fill remaining slots with portrait-split slides.
        $landscape = [];
        $portrait = [];

        foreach ($pool as $card) {
            if (($card['heroArtType'] ?? 'portrait') === 'landscape' && ! empty($card['heroUrl'])) {
                $landscape[] = $card;
            } else {
                $card['heroUrl'] = null;
                $card['heroArtType'] = 'portrait';
                $card['heroSource'] = $card['heroSource'] ?? 'portrait';
                $portrait[] = $card;
            }
        }

        return array_slice(array_merge($landscape, $portrait), 0, $limit);
    }

    /**
     * Whether live upstream enrichment should be bypassed (keeps unit tests fast & offline).
     */
    protected function shouldSkipLiveLookups(): bool
    {
        return app()->runningUnitTests();
    }

    /**
     * Parallel Kitsu Edge API coverImage lookup.
     *
     * @param  array<int, array<string, mixed>>  $pending
     * @return array<int, string|null>
     */
    protected function resolveKitsuBanners(array $pending): array
    {
        $results = [];
        $mh = curl_multi_init();
        $handles = [];

        foreach ($pending as $idx => $meta) {
            $title = trim((string) ($meta['title'] ?? ''));
            if ($title === '') {
                $results[$idx] = null;
                continue;
            }

            $endpoint = ($meta['type'] ?? 'anime') === 'manga' ? '/manga' : '/anime';
            $url = $this->kitsuBase . $endpoint . '?' . http_build_query([
                'filter[text]' => $title,
                'page[limit]' => 3,
                'fields[' . (($meta['type'] ?? 'anime') === 'manga' ? 'manga' : 'anime') . ']' => 'canonicalTitle,titles,abbreviatedTitles,coverImage',
            ]);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/vnd.api+json',
                    'User-Agent: BiblioCore/1.0 (+https://github.com/Bimakanz/BiblioCore)',
                ],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        $this->executeCurlMulti($mh);

        foreach ($handles as $idx => $ch) {
            $body = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $results[$idx] = null;
            if (! is_string($body) || $code < 200 || $code >= 400) {
                continue;
            }

            $decoded = json_decode($body, true);
            $rows = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
            $results[$idx] = $this->pickBestKitsuCover(
                $rows,
                (string) ($pending[$idx]['title'] ?? ''),
                is_array($pending[$idx]['altTitles'] ?? null) ? $pending[$idx]['altTitles'] : []
            );
        }

        curl_multi_close($mh);

        return $results;
    }

    /**
     * Match Kitsu results against the target title and return a crisp wide coverImage URL.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $altTitles
     */
    protected function pickBestKitsuCover(array $rows, string $targetTitle, array $altTitles): ?string
    {
        $targets = array_values(array_filter(array_unique(array_map(
            fn ($t) => $this->normalizeTitle((string) $t),
            array_merge([$targetTitle], $altTitles)
        ))));

        if (empty($targets)) {
            return null;
        }

        foreach ($rows as $row) {
            $attr = is_array($row['attributes'] ?? null) ? $row['attributes'] : [];
            $cover = is_array($attr['coverImage'] ?? null) ? $attr['coverImage'] : [];
            // Prefer Kitsu `large` (1680x400, crisp & lightweight) over `original` (3360x800)
            $bannerUrl = $cover['large'] ?? $cover['original'] ?? null;
            if (! is_string($bannerUrl) || trim($bannerUrl) === '') {
                continue;
            }

            $candidates = array_merge(
                [(string) ($attr['canonicalTitle'] ?? '')],
                is_array($attr['titles'] ?? null) ? array_values($attr['titles']) : [],
                is_array($attr['abbreviatedTitles'] ?? null) ? $attr['abbreviatedTitles'] : []
            );

            foreach ($candidates as $cand) {
                $normCand = $this->normalizeTitle((string) $cand);
                if ($normCand === '') {
                    continue;
                }
                foreach ($targets as $target) {
                    if ($this->titlesMatch($target, $normCand)) {
                        return trim($bannerUrl);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Parallel TMDB w1280 backdrop lookup (Anime only, active when TMDB_API_KEY is set).
     *
     * @param  array<int, array<string, mixed>>  $pending
     * @return array<int, string|null>
     */
    protected function resolveTmdbBackdrops(array $pending): array
    {
        $results = [];
        $mh = curl_multi_init();
        $handles = [];
        $isBearer = str_starts_with($this->tmdbKey, 'eyJ') || strlen($this->tmdbKey) > 60;

        foreach ($pending as $idx => $meta) {
            $title = trim((string) ($meta['title'] ?? ''));
            if ($title === '') {
                $results[$idx] = null;
                continue;
            }

            $isMovie = strtoupper((string) ($meta['format'] ?? 'TV')) === 'MOVIE';
            $path = $isMovie ? '/search/movie' : '/search/tv';
            $query = ['query' => $title, 'include_adult' => 'false'];
            if (! empty($meta['year'])) {
                $query[$isMovie ? 'year' : 'first_air_date_year'] = (int) $meta['year'];
            }
            if (! $isBearer) {
                $query['api_key'] = $this->tmdbKey;
            }

            $headers = ['Accept: application/json'];
            if ($isBearer) {
                $headers[] = 'Authorization: Bearer ' . $this->tmdbKey;
            }

            $ch = curl_init('https://api.themoviedb.org/3' . $path . '?' . http_build_query($query));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_HTTPHEADER => $headers,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        $this->executeCurlMulti($mh);

        foreach ($handles as $idx => $ch) {
            $body = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $results[$idx] = null;
            if (! is_string($body) || $code < 200 || $code >= 400) {
                continue;
            }

            $decoded = json_decode($body, true);
            $rows = is_array($decoded['results'] ?? null) ? $decoded['results'] : [];
            $results[$idx] = $this->pickBestTmdbBackdrop(
                $rows,
                (string) ($pending[$idx]['title'] ?? ''),
                is_array($pending[$idx]['altTitles'] ?? null) ? $pending[$idx]['altTitles'] : []
            );
        }

        curl_multi_close($mh);

        return $results;
    }

    /**
     * Pick a clean 1280x720 (w1280) TMDB backdrop from search results.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $altTitles
     */
    protected function pickBestTmdbBackdrop(array $rows, string $targetTitle, array $altTitles): ?string
    {
        $targets = array_values(array_filter(array_unique(array_map(
            fn ($t) => $this->normalizeTitle((string) $t),
            array_merge([$targetTitle], $altTitles)
        ))));

        foreach ($rows as $row) {
            $backdrop = trim((string) ($row['backdrop_path'] ?? ''));
            if ($backdrop === '') {
                continue;
            }

            // Prefer Animation genre (TMDB genre_id 16) when genre_ids are present
            $genreIds = is_array($row['genre_ids'] ?? null) ? $row['genre_ids'] : [];
            if (! empty($genreIds) && ! in_array(16, $genreIds, true)) {
                continue;
            }

            $candidates = [
                (string) ($row['name'] ?? ''),
                (string) ($row['original_name'] ?? ''),
                (string) ($row['title'] ?? ''),
                (string) ($row['original_title'] ?? ''),
            ];

            foreach ($candidates as $cand) {
                $normCand = $this->normalizeTitle($cand);
                if ($normCand === '') {
                    continue;
                }
                foreach ($targets as $target) {
                    if ($this->titlesMatch($target, $normCand)) {
                        return 'https://image.tmdb.org/t/p/w1280' . $backdrop;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Parallel HEAD-check for YouTube 1280x720 maxresdefault stills.
     * Rejects YouTube's tiny missing-image placeholder (< 15 KB).
     *
     * @param  array<int, array<string, mixed>>  $pending
     * @return array<int, string|null>
     */
    protected function resolveYoutubeStills(array $pending): array
    {
        $results = [];
        $mh = curl_multi_init();
        $handles = [];

        foreach ($pending as $idx => $meta) {
            $ytId = trim((string) ($meta['yt'] ?? ''));
            if ($ytId === '') {
                $results[$idx] = null;
                continue;
            }

            $ch = curl_init('https://i.ytimg.com/vi/' . rawurlencode($ytId) . '/maxresdefault.jpg');
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = $ch;
        }

        $this->executeCurlMulti($mh);

        foreach ($handles as $idx => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $len = (float) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
            $results[$idx] = ($code === 200 && $len > 15000)
                ? 'https://i.ytimg.com/vi/' . rawurlencode((string) $pending[$idx]['yt']) . '/maxresdefault.jpg'
                : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);

        return $results;
    }

    protected function executeCurlMulti(\CurlMultiHandle $mh): void
    {
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running > 0);
    }

    protected function cardCacheId(array $card, string $type): string
    {
        if (! empty($card['anilistId'])) {
            return 'al_' . (int) $card['anilistId'];
        }
        if (! empty($card['id'])) {
            return preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $card['id']);
        }

        return md5($type . '|' . strtolower((string) ($card['title'] ?? '')));
    }

    protected function normalizeTitle(string $title): string
    {
        $clean = strtolower(trim($title));
        $clean = preg_replace('/\b(season\s*\d+|part\s*\d+|\d+(st|nd|rd|th)\s+season)\b/i', '', $clean) ?? $clean;

        return preg_replace('/[^a-z0-9]/', '', $clean) ?? '';
    }

    protected function titlesMatch(string $a, string $b): bool
    {
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }

        $minLen = min(strlen($a), strlen($b));
        if ($minLen >= 6 && (str_contains($a, $b) || str_contains($b, $a))) {
            return true;
        }

        similar_text($a, $b, $pct);

        return $pct >= 84.0;
    }
}
