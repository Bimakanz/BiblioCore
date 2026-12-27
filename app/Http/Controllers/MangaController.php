<?php

namespace App\Http\Controllers;

use App\Services\Anime\AnimeProxyService;
use App\Services\Manga\MangaService;
use App\Services\Metadata\HeroArtworkService;
use App\Services\Security\SafeUrlGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MangaController extends Controller
{
    public const CHAPTERS_CACHE_VERSION = MangaService::CACHE_VERSION;

    protected MangaService $mangaService;

    protected HeroArtworkService $heroArtwork;

    public function __construct(MangaService $mangaService, ?HeroArtworkService $heroArtwork = null)
    {
        $this->mangaService = $mangaService;
        $this->heroArtwork = $heroArtwork ?? new HeroArtworkService();
    }

    /**
     * Instant live search API with caching for debounced search bar.
     */
    public function liveSearch(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = trim((string) $request->input('q', ''));
        if (strlen($query) < 2) {
            return response()
                ->json(['data' => []])
                ->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=3600');
        }

        $cacheKey = 'live_search_v2_'.md5(strtolower($query));
        $results = \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($query) {
            $res = $this->mangaService->search($query, 1, 8);

            return array_map(fn ($m) => [
                'id' => $m['id'] ?? '',
                'title' => $m['title'] ?? 'Untitled',
                'coverUrl' => $m['coverUrl'] ?? null,
                'status' => $m['status'] ?? 'Ongoing',
                'format' => $m['format'] ?? 'MANGA',
                'year' => $m['year'] ?? null,
                'chapters' => $m['chapters'] ?? null,
                'volumes' => $m['volumes'] ?? null,
            ], array_slice($res['data'] ?? [], 0, 8));
        });

        return response()
            ->json(['data' => $results])
            ->header('Cache-Control', 'public, max-age=120, s-maxage=600, stale-while-revalidate=3600');
    }

    /**
     * Display the public manga catalogue / explore page.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $category = $request->input('category', 'popular'); // 'popular', 'trending', 'top', 'ongoing', 'completed'
        $genre = $request->input('genre', '');
        $page = max(1, (int) $request->input('page', 1));
        $limit = 24;

        $categoryFilter = in_array($category, ['popular', 'trending', 'top', 'ongoing', 'completed'], true) ? $category : 'popular';
        $genreFilter = $genre !== '' ? $genre : null;

        if ($search !== '') {
            $result = $this->mangaService->search($search, $page, $limit, $categoryFilter, $genreFilter);
        } else {
            $result = $this->mangaService->getPopular($page, $limit, $categoryFilter, $genreFilter);
        }

        $genres = $this->mangaService->getGenres();

        $isMangaHome = $search === '' && $page === 1 && ! $request->hasAny(['category', 'genre', 'search']);
        $heroSlides = $isMangaHome
            ? $this->heroArtwork->enrichMangaHero($result['data'] ?? [], 6)
            : [];

        return response()
            ->view('manga.index', [
                'mangas' => $result['data'] ?? [],
                'heroSlides' => $heroSlides,
                'total' => $result['total'] ?? 0,
                'page' => $page,
                'totalPages' => $result['totalPages'] ?? 1,
                'search' => $search,
                'currentCategory' => $categoryFilter,
                'currentGenre' => $genre,
                'genres' => $genres,
                'chaptersVersion' => self::CHAPTERS_CACHE_VERSION,
            ])
            ->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=86400');
    }

    /**
     * Display manga details.
     *
     * The chapter list is NEVER aggregated on this request. We only read it
     * from cache (instant when warm) and otherwise render a skeleton while
     * Alpine fetches /manga/{id}/chapters.json in the background. This turns
     * the old 7-9s first paint into a single cached AniList lookup.
     */
    public function show(string $id, Request $request): Response
    {
        $manga = $this->mangaService->getDetail($id);
        if (! $manga) {
            abort(404, 'Manga not found.');
        }

        $cachedChapters = $this->preloadChapters($id);
        $payload = $this->buildChapterPayload($cachedChapters, $id);

        return response()
            ->view('manga.show', [
                'manga' => $manga,
                'chapterPayload' => $payload,
                'chaptersPreloaded' => ! empty($cachedChapters),
                'chaptersUrl' => route('manga.chapters.json', ['id' => $id]) . '?v=' . self::CHAPTERS_CACHE_VERSION,
                'activeTab' => $payload['counts']['id'] > 0 ? 'id' : ($payload['counts']['en'] > 0 ? 'en' : 'all'),
            ])
            ->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=86400');
    }

    /**
     * Async chapter list endpoint. Runs the expensive aggregation only when
     * the shared cache is cold.
     */
    public function chaptersJson(string $id, Request $request): \Illuminate\Http\JsonResponse
    {
        $language = $request->query('lang');
        if (! in_array($language, ['id', 'en'], true)) {
            $language = null;
        }

        $failed = false;
        $partial = false;
        try {
            $chapters = $this->mangaService->getChapters($id, $language, $partial) ?: [];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("chaptersJson failed for {$id}: ".$e->getMessage());
            $chapters = [];
            $failed = true;
        }

        $payload = $this->buildChapterPayload($chapters, $id);
        $payload['partial'] = $partial;

        // Do not let a transient upstream failure poison the edge cache, and
        // keep partial lists on a short TTL so the next request can enrich them.
        if ($failed) {
            $cacheControl = 'no-store';
        } elseif (empty($chapters)) {
            // A deliberate empty result is already cached for a few minutes in
            // the shared store; let the edge absorb the traffic too instead of
            // hitting the function (and Redis) on every page view.
            $cacheControl = 'public, max-age=30, s-maxage=60, stale-while-revalidate=120';
        } elseif ($partial) {
            $cacheControl = 'public, max-age=10, s-maxage=30, stale-while-revalidate=30';
        } else {
            $cacheControl = 'public, max-age=60, s-maxage=600, stale-while-revalidate=86400';
        }

        return response()
            ->json($payload)
            ->header('Cache-Control', $cacheControl);
    }

    /**
     * Enforce WARM_TOKEN authentication (fail-closed outside local environment).
     */
    protected function authorizeWarmEndpoint(Request $request): void
    {
        $expected = (string) ($_ENV['WARM_TOKEN'] ?? $_SERVER['WARM_TOKEN'] ?? getenv('WARM_TOKEN') ?: '');
        $provided = (string) $request->query('token', '');

        if (! app()->isLocal()) {
            if ($expected === '' || ! hash_equals($expected, $provided)) {
                abort(403, 'Invalid warm token.');
            }

            return;
        }

        if ($expected !== '' && ! hash_equals($expected, $provided)) {
            abort(403, 'Invalid warm token.');
        }
    }

    /**
     * Warm the shared cache for the most popular manga. Intended to be called
     * by an external cron (Vercel Hobby only allows daily crons).
     */
    public function warm(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorizeWarmEndpoint($request);

        @set_time_limit(25);

        $limit = max(1, min(12, (int) $request->query('limit', 6)));
        $start = microtime(true);
        $deadline = $start + 20;
        $warmed = [];
        $failed = [];

        try {
            $popular = $this->mangaService->getPopular(1, $limit);
            $ids = array_values(array_filter(array_column($popular['data'] ?? [], 'id')));
        } catch (\Throwable $e) {
            $ids = [];
        }

        foreach ($ids as $id) {
            if (microtime(true) > $deadline) {
                break;
            }
            try {
                $chapters = $this->mangaService->getChapters($id);
                if (! empty($chapters)) {
                    $warmed[] = $id;
                } else {
                    $failed[] = $id;
                }
            } catch (\Throwable $e) {
                $failed[] = $id;
            }
        }

        return response()
            ->json([
                'warmed' => $warmed,
                'failed' => $failed,
                'elapsed' => round(microtime(true) - $start, 2),
            ])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Token-protected timing probe. Used to find slow stages in production.
     */
    public function diag(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorizeWarmEndpoint($request);

        $id = (string) $request->query('id', 'al_105778');
        $step = (string) $request->query('step', 'redis');
        $out = [];
        $measure = function (string $label, callable $fn) use (&$out) {
            $t = microtime(true);
            try {
                $r = $fn();
                $out[$label] = [
                    'ms' => (int) round((microtime(true) - $t) * 1000),
                    'count' => is_array($r) ? count($r) : null,
                ];
            } catch (\Throwable $e) {
                $out[$label] = [
                    'ms' => (int) round((microtime(true) - $t) * 1000),
                    'error' => substr($e->getMessage(), 0, 240),
                ];
            }
        };

        if ($step === 'redis') {
            $measure('get', fn () => Cache::get('diag_missing_'.time()));
            $measure('put', function () {
                Cache::put('diag_probe', 'x', 60);

                return [1];
            });
            $measure('putmany_250', function () {
                $values = [];
                for ($i = 0; $i < 250; $i++) {
                    $values["diag_batch_{$i}"] = str_repeat('x', 80);
                }
                Cache::putMany($values, 60);

                return $values;
            });
            $measure('forget', function () {
                Cache::forget('diag_probe');
                for ($i = 0; $i < 250; $i++) {
                    Cache::forget("diag_batch_{$i}");
                }

                return [1];
            });
        } elseif ($step === 'dex') {
            $measure('search', fn () => app(\App\Services\Manga\Providers\MangaDexProvider::class)->search('Chainsaw Man', 1, 5));
            $measure('get_detail', fn () => $this->mangaService->getDetail($id));
        } elseif ($step === 'indo') {
            $manga = $this->mangaService->getDetail($id) ?? [];
            $title = $manga['title'] ?? 'Chainsaw Man';
            $alt = $manga['altTitles'] ?? [];
            $measure('komiku', fn () => app(\App\Services\Manga\Providers\KomikuProvider::class)->getChapters($title, $alt));
            $measure('komikindo', fn () => app(\App\Services\Manga\Providers\KomikIndoProvider::class)->getChapters($title, $alt));
            $measure('multisource_indo', fn () => app(\App\Services\Manga\Providers\MultiSourceProvider::class)->getIndoChapters($title, $alt));
        } elseif ($step === 'en') {
            $manga = $this->mangaService->getDetail($id) ?? [];
            $title = $manga['title'] ?? 'Chainsaw Man';
            $alt = $manga['altTitles'] ?? [];
            $measure('mangapill', fn () => app(\App\Services\Manga\Providers\MangaPillProvider::class)->getChapters($title, $alt));
            $measure('multisource_en', fn () => app(\App\Services\Manga\Providers\MultiSourceProvider::class)->getEnglishChapters($title, $alt));
            $measure('manganato', fn () => app(\App\Services\Manga\Providers\MangaNatoProvider::class)->getChapters($title, $alt));
        } else {
            $partial = false;
            $measure('full_get_chapters', function () use ($id, &$partial) {
                return $this->mangaService->getChapters($id, null, $partial);
            });
            $out['_partial'] = $partial;
        }

        return response()
            ->json(['step' => $step, 'id' => $id, 'timings' => $out])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Read whatever chapter list is already cached without triggering any
     * network aggregation. Merges the per-language caches when the "all"
     * cache has not been built yet.
     */
    protected function preloadChapters(string $id): array
    {
        $v = self::CHAPTERS_CACHE_VERSION;
        $keys = [
            "aggregated_{$v}_chapters_{$id}_all",
            "aggregated_{$v}_chapters_{$id}_id",
            "aggregated_{$v}_chapters_{$id}_en",
        ];

        // One round trip instead of three: matters with remote Redis.
        $cached = Cache::many($keys);

        $all = $cached[$keys[0]] ?? null;
        if (is_array($all) && ! empty($all)) {
            return $all;
        }

        $merged = [];
        foreach (['id', 'en'] as $language) {
            $value = $cached["aggregated_{$v}_chapters_{$id}_{$language}"] ?? null;
            if (is_array($value) && ! empty($value)) {
                $merged = array_merge($merged, $value);
            }
        }

        if (empty($merged)) {
            return [];
        }

        usort($merged, function ($a, $b) {
            $numA = (float) ($a['chapter'] ?? 0);
            $numB = (float) ($b['chapter'] ?? 0);
            if ($numA == $numB) {
                return strcmp($a['language'] ?? '', $b['language'] ?? '');
            }

            return ($numA < $numB) ? 1 : -1;
        });

        return array_values($merged);
    }

    /**
     * Build the compact JSON payload consumed by the detail page.
     */
    protected function buildChapterPayload(array $chapters, string $mangaId): array
    {
        $total = count($chapters);
        $indoCount = 0;
        $enCount = 0;
        foreach ($chapters as $chapter) {
            if (($chapter['language'] ?? '') === 'id') {
                $indoCount++;
            } elseif (($chapter['language'] ?? '') === 'en') {
                $enCount++;
            }
        }

        // Return the complete list. The old 400-entry cap made long series
        // (1000+ chapters) impossible to browse past the newest ~400 entries:
        // the counter showed the real total while the list stopped mid-series.
        // The payload is fetched asynchronously and edge-cached, so size is
        // not on the critical path.
        $visible = $chapters;

        return [
            'mangaId' => $mangaId,
            'chapters' => array_values(array_map([$this, 'chapterSummary'], $visible)),
            'counts' => [
                'all' => $total,
                'id' => $indoCount,
                'en' => $enCount,
            ],
            'first' => $total > 0 ? $this->chapterSummary(end($chapters)) : null,
            'latest' => $total > 0 ? $this->chapterSummary(reset($chapters)) : null,
            'truncated' => false,
        ];
    }

    /**
     * Only the fields the client needs to render / navigate a chapter.
     */
    protected function chapterSummary(array $chapter): array
    {
        return [
            'id' => (string) ($chapter['id'] ?? ''),
            'chapter' => (string) ($chapter['chapter'] ?? '0'),
            'title' => (string) ($chapter['title'] ?? ''),
            'language' => (string) ($chapter['language'] ?? 'en'),
            'provider' => (string) ($chapter['provider'] ?? 'MangaDex'),
            'publishAt' => (string) ($chapter['publishAt'] ?? ''),
            'externalUrl' => $chapter['externalUrl'] ?? null,
            'readPath' => $chapter['readPath'] ?? null,
        ];
    }

    /**
     * Manga chapter reader interface (vertical & single-page modes).
     */
    public function read(string $id, string $chapterId, Request $request): Response
    {
        $source = $request->query('source');
        $chNum = $request->query('ch');
        $p = $request->query('p');

        // Fast-path: immediately prime URL cache if base64 readPath parameter is present and valid
        $this->primeChapterUrlCache($chapterId, is_string($p) ? $p : null);

        // 0. Ensure URL cache exists for non-MangaDex chapters (prevent 404 from expired URL cache)
        $this->ensureChapterUrlCache($id, $chapterId, $source);

        // 1. Fetch image pages ONLY from the specific provider (fast, direct, single-provider)
        $chapterData = $this->mangaService->getChapterPages($chapterId, $source);
        if (! $chapterData || empty($chapterData['pages'])) {
            abort(404, 'The chapter page could not be loaded, or this chapter redirects to an external site.');
        }

        // 2. Fetch manga metadata quickly from cache without re-aggregating
        $manga = Cache::get("manga_detail_{$id}");
        if (! $manga) {
            $manga = $this->mangaService->getDetail($id) ?? [
                'id' => $id,
                'title' => 'Manga Reader',
                'coverUrl' => '',
            ];
            Cache::put("manga_detail_{$id}", $manga, 7200);
        }

        // 3. Current chapter metadata (refined below from the cached chapter list)
        $currentChapter = $this->buildCurrentChapter($chapterId, $chNum, $source);

        // 4. Resolve prev/next within the same language from the cached chapter list
        $navigation = $this->resolveChapterNavigation($id, $chapterId, $chNum, $currentChapter);

        return response()
            ->view('manga.read', [
                'manga' => $manga,
                'currentChapter' => $navigation['currentChapter'],
                'prevChapter' => $navigation['prevChapter'],
                'nextChapter' => $navigation['nextChapter'],
                'allChapters' => $navigation['chapters'],
                'sameLangChapters' => $navigation['sameLangChapters'],
                'pages' => $chapterData['pages'],
                'totalPages' => count($chapterData['pages']),
            ])
            ->header('Cache-Control', 'public, max-age=120, s-maxage=3600, stale-while-revalidate=86400');
    }

    /**
     * Fast JSON API endpoint for background prefetching and zero-delay chapter transitions.
     */
    public function chapterPagesJson(string $id, string $chapterId, Request $request): \Illuminate\Http\JsonResponse
    {
        $source = $request->query('source');
        $chNum = $request->query('ch');
        $p = $request->query('p');

        $this->primeChapterUrlCache($chapterId, is_string($p) ? $p : null);

        // Ensure URL cache exists for non-MangaDex chapters
        $this->ensureChapterUrlCache($id, $chapterId, $source);

        $chapterData = $this->mangaService->getChapterPages($chapterId, $source);
        if (! $chapterData || empty($chapterData['pages'])) {
            return response()->json(['error' => 'Chapter pages not found'], 404);
        }

        $currentChapter = $this->buildCurrentChapter($chapterId, $chNum, $source);
        $navigation = $this->resolveChapterNavigation($id, $chapterId, $chNum, $currentChapter);

        return response()
            ->json([
                'currentChapter' => $navigation['currentChapter'],
                'prevChapter' => $navigation['prevChapter'],
                'nextChapter' => $navigation['nextChapter'],
                'pages' => $chapterData['pages'],
                'totalPages' => count($chapterData['pages']),
                'latestChapNum' => ! empty($navigation['sameLangChapters'][0]['chapter']) ? (int) $navigation['sameLangChapters'][0]['chapter'] : null,
            ])
            ->header('Cache-Control', 'public, max-age=300, s-maxage=7200, stale-while-revalidate=86400');
    }

    /**
     * Build a provisional chapter record from the request data.
     * It is replaced by the cached record when one can be matched.
     */
    protected function buildCurrentChapter(string $chapterId, ?string $chNum, ?string $source): array
    {
        $lang = request()->query('lang');
        if (! in_array($lang, ['id', 'en'], true)) {
            $lang = preg_match('/^(kmk_|kmd_|wm_|bk_|shn_|shn2_|kry_)/', $chapterId) ? 'id' : 'en';
        }

        return [
            'id' => $chapterId,
            'chapter' => $chNum ?: '1',
            'title' => '',
            'language' => $lang,
            'provider' => $source ?: 'MangaDex',
        ];
    }

    /**
     * Load the aggregated chapter list from cache without triggering slow blocking aggregation.
     */
    protected function cachedChapters(string $mangaId, string $language): array
    {
        $v = self::CHAPTERS_CACHE_VERSION;
        $keys = [
            "aggregated_{$v}_chapters_{$mangaId}_{$language}",
            "aggregated_{$v}_chapters_{$mangaId}_all",
            "aggregated_{$v}_chapters_{$mangaId}_id",
            "aggregated_{$v}_chapters_{$mangaId}_en",
        ];

        // Single round trip instead of up to twelve sequential gets.
        $cachedValues = Cache::many($keys);

        foreach ($keys as $key) {
            $cached = $cachedValues[$key] ?? null;
            if (! empty($cached)) {
                return $cached;
            }
        }

        // Return empty array rather than blocking the reader by calling getChapters synchronously!
        return [];
    }

    /**
     * Locate the current chapter and its same-language neighbours.
     *
     * @return array{currentChapter: array, prevChapter: ?array, nextChapter: ?array, sameLangChapters: array, chapters: array}
     */
    protected function resolveChapterNavigation(string $mangaId, string $chapterId, ?string $chNum, array $currentChapter): array
    {
        $allChapters = $this->cachedChapters($mangaId, 'all');
        $chapters = ! empty($allChapters) ? $allChapters : $this->cachedChapters($mangaId, $currentChapter['language'] ?? 'en');

        if (empty($chapters)) {
            return [
                'currentChapter' => $currentChapter,
                'prevChapter' => null,
                'nextChapter' => null,
                'sameLangChapters' => [],
                'chapters' => [],
            ];
        }

        // Prefer an exact ID match, then fall back to the chapter number.
        foreach ($chapters as $chapter) {
            if (($chapter['id'] ?? null) === $chapterId) {
                $currentChapter = array_merge($currentChapter, $chapter);
                break;
            }
        }

        if (($currentChapter['id'] ?? null) !== $chapterId && $chNum !== null && $chNum !== '') {
            $targetNum = (float) $chNum;
            foreach ($chapters as $chapter) {
                if ((float) ($chapter['chapter'] ?? -999) === $targetNum
                    && ($chapter['language'] ?? '') === ($currentChapter['language'] ?? 'en')) {
                    $currentChapter = array_merge($currentChapter, $chapter);
                    break;
                }
            }
        }

        $currentLang = $currentChapter['language'] ?? 'en';
        $sameLangChapters = array_values(array_filter(
            $chapters,
            fn ($chapter) => ($chapter['language'] ?? 'id') === $currentLang
        ));

        if (empty($sameLangChapters)) {
            $sameLangChapters = $chapters;
        }

        $foundIndex = null;
        foreach ($sameLangChapters as $index => $chapter) {
            if (($chapter['id'] ?? null) === ($currentChapter['id'] ?? null)) {
                $foundIndex = $index;
                break;
            }
        }

        if ($foundIndex === null && $chNum !== null && $chNum !== '') {
            $targetNum = (float) $chNum;
            foreach ($sameLangChapters as $index => $chapter) {
                if ((float) ($chapter['chapter'] ?? -999) === $targetNum) {
                    $foundIndex = $index;
                    break;
                }
            }
        }

        $prevChapter = null;
        $nextChapter = null;

        if ($foundIndex !== null) {
            // Chapters are sorted descending (Ch. 232, 231, ... 1):
            // forward = higher number = lower index; backward = higher index.
            $nextChapter = $foundIndex > 0 ? $sameLangChapters[$foundIndex - 1] : null;
            $prevChapter = $sameLangChapters[$foundIndex + 1] ?? null;
        }

        return [
            'currentChapter' => $currentChapter,
            'prevChapter' => $prevChapter,
            'nextChapter' => $nextChapter,
            'sameLangChapters' => $sameLangChapters,
            'chapters' => $chapters,
        ];
    }

    /**
     * Allowed upstream hosts per chapter ID prefix for readPath cache priming.
     *
     * @return array<string, array{cacheKey: string, hosts: array<int, string>}>
     */
    protected function chapterUrlCacheConfig(string $chapterId): array
    {
        return [
            'kmd' => [
                'cacheKey' => "kmd_url_{$chapterId}",
                'hosts' => ['komikindo.tv', 'komikindo.ch', 'komikindo.moe', 'komikindo.id', 'komikindo.gg'],
            ],
            'bk' => [
                'cacheKey' => "bk_url_{$chapterId}",
                'hosts' => ['bacakomik.my', 'bacakomik.co', 'bacakomik.net', 'bacakomik.id'],
            ],
            'wm' => [
                'cacheKey' => "wm_url_{$chapterId}",
                'hosts' => ['westmanga.site', 'westmanga.info', 'westmanga.fun', 'westmanga.me'],
            ],
            'shn' => [
                'cacheKey' => "shn_url_{$chapterId}",
                'hosts' => ['shinigami.sh', 'shinigami.id', 'shinigami.ae', 'shinigami03.com'],
            ],
            'mh' => [
                'cacheKey' => "mh_url_{$chapterId}",
                'hosts' => ['mangahere.cc', 'www.mangahere.cc'],
            ],
            'wb' => [
                'cacheKey' => "wb_url_{$chapterId}",
                'hosts' => ['weebcentral.com'],
            ],
        ];
    }

    /**
     * Safely prime the chapter URL cache from a base64 readPath parameter.
     * Validates both SSRF safety and provider host allowlist to prevent cache poisoning.
     */
    protected function primeChapterUrlCache(string $chapterId, ?string $encodedPath): bool
    {
        if ($encodedPath === null || $encodedPath === '') {
            return false;
        }

        $prefix = explode('_', $chapterId)[0] ?? '';
        $config = $this->chapterUrlCacheConfig($chapterId)[$prefix] ?? null;
        if (! $config) {
            return false;
        }

        $decodedPath = base64_decode($encodedPath, true);
        if (! is_string($decodedPath) || $decodedPath === '') {
            return false;
        }

        if (! SafeUrlGuard::matchesAllowedHost($decodedPath, $config['hosts'])) {
            return false;
        }

        Cache::put($config['cacheKey'], $decodedPath, 604800);

        return true;
    }

    /**
     * Ensure URL cache exists for non-MangaDex chapters.
     * Prevents 404 errors when the individual URL cache has expired
     * but the aggregated chapters cache still contains the readPath.
     */
    protected function ensureChapterUrlCache(string $mangaId, string $chapterId, ?string $source): void
    {
        $prefix = explode('_', $chapterId)[0] ?? '';
        $config = $this->chapterUrlCacheConfig($chapterId)[$prefix] ?? null;

        if (! $config) {
            return; // MangaDex or Komiku (kmk_) — no URL cache needed
        }

        $cacheKey = $config['cacheKey'];

        // Already cached? Skip
        if (Cache::has($cacheKey)) {
            return;
        }

        // Fast recovery 0: Check query parameter p (validated via allowlist + SSRF guard)
        if ($this->primeChapterUrlCache($chapterId, is_string(request()->query('p')) ? request()->query('p') : null)) {
            return;
        }

        // 1. Look up readPath from the aggregated chapters cache
        $v = self::CHAPTERS_CACHE_VERSION;
        $searchKeys = [
            "aggregated_{$v}_chapters_{$mangaId}_id",
            "aggregated_{$v}_chapters_{$mangaId}_all",
            "aggregated_{$v}_chapters_{$mangaId}_en",
        ];

        $cachedChapters = \Illuminate\Support\Facades\Cache::many($searchKeys);

        foreach ($searchKeys as $searchKey) {
            foreach ((array) ($cachedChapters[$searchKey] ?? []) as $chap) {
                if ($chap['id'] === $chapterId && ! empty($chap['readPath'])) {
                    \Illuminate\Support\Facades\Cache::put($cacheKey, $chap['readPath'], 604800);

                    return;
                }
            }
        }

        // 2. Targeted single-provider recovery to eliminate 404 in <1s without freezing reader
        try {
            $manga = \Illuminate\Support\Facades\Cache::get("manga_detail_{$mangaId}")
                ?? $this->mangaService->getDetail($mangaId);
            $title = $manga['title'] ?? '';
            $altTitles = $manga['altTitles'] ?? [];

            if (in_array($prefix, ['bk', 'wm', 'shn'])) {
                $indo = app(\App\Services\Manga\Providers\MultiSourceProvider::class)->getIndoChapters($title, $altTitles);
                foreach ($indo as $chap) {
                    if ($chap['id'] === $chapterId && ! empty($chap['readPath'])) {
                        \Illuminate\Support\Facades\Cache::put($cacheKey, $chap['readPath'], 604800);

                        return;
                    }
                }
            } elseif ($prefix === 'kmd') {
                $indo = app(\App\Services\Manga\Providers\KomikIndoProvider::class)->getChapters($title, $altTitles);
                foreach ($indo as $chap) {
                    if ($chap['id'] === $chapterId && ! empty($chap['readPath'])) {
                        \Illuminate\Support\Facades\Cache::put($cacheKey, $chap['readPath'], 604800);

                        return;
                    }
                }
            } elseif ($prefix === 'wb') {
                $en = app(\App\Services\Manga\Providers\MultiSourceProvider::class)->getEnglishChapters($title, $altTitles);
                foreach ($en as $chap) {
                    if ($chap['id'] === $chapterId && ! empty($chap['readPath'])) {
                        \Illuminate\Support\Facades\Cache::put($cacheKey, $chap['readPath'], 604800);

                        return;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * Proxy image requests to bypass ISP censorship and edge restrictions.
     */
    public function proxyImage(Request $request): BinaryFileResponse|Response|\Illuminate\Http\RedirectResponse
    {
        $url = (string) $request->query('url', '');
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            abort(400, 'Invalid image URL');
        }

        if (! SafeUrlGuard::isSafe($url)) {
            abort(404, 'Access denied to private or invalid host');
        }

        // If requested as a fallback because external CDN failed, offload to Cloudflare Worker
        // when configured (avoids Vercel Fast Origin Transfer), otherwise fetch directly.
        if ($request->boolean('fallback')) {
            $workerImageUrl = app(AnimeProxyService::class)->externalImageProxyUrl($url);
            if ($workerImageUrl !== null) {
                return redirect()->away($workerImageUrl, 302);
            }

            $data = $this->mangaService->fetchImage($url);
            if ($data && ! empty($data['content'])) {
                return response($data['content'])
                    ->header('Content-Type', $data['contentType'] ?? 'image/jpeg')
                    ->header('X-Content-Type-Options', 'nosniff')
                    ->header('Content-Security-Policy', "default-src 'none'; sandbox")
                    ->header('Cache-Control', 'public, max-age=604800, s-maxage=604800, stale-while-revalidate=86400, immutable');
            }

            // Fallback was requested because wsrv.nl already failed; never 301
            // back to wsrv.nl (browsers permanently cache 301 loops).
            return response('Image unavailable', 502)
                ->header('Cache-Control', 'no-store');
        }

        return redirect('https://wsrv.nl/?url=' . urlencode($url) . '&n=-1', 301);
    }
}
