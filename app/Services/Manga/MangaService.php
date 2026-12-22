<?php

namespace App\Services\Manga;

use App\Services\Manga\Contracts\MangaProviderInterface;
use App\Services\Manga\Providers\AllAnimeMangaProvider;
use App\Services\Manga\Providers\AniListProvider;
use App\Services\Manga\Providers\AsuraScansProvider;
use App\Services\Manga\Providers\AtsumaruProvider;
use App\Services\Manga\Providers\BatoProvider;
use App\Services\Manga\Providers\KiryuuProvider;
use App\Services\Manga\Providers\MangaDexProvider;
use App\Services\Manga\Providers\KomikuProvider;
use App\Services\Manga\Providers\KomikIndoProvider;
use App\Services\Manga\Providers\MangaPillProvider;
use App\Services\Manga\Providers\MangaNatoProvider;
use App\Services\Manga\Providers\MultiSourceProvider;
use App\Services\Manga\Providers\ShinigamiProvider;
use App\Services\Metadata\JikanFallbackService;
use App\Services\Metadata\KitsuCatalogService;
use App\Services\Metadata\MangaUpdatesCatalogService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MangaService
{
    /** Cache namespace for aggregated chapter lists. Bump after parser changes. */
    public const CACHE_VERSION = 'v15';

    protected AniListProvider $aniListProvider;
    protected MangaDexProvider $mangaDexProvider;
    protected KomikuProvider $komikuProvider;
    protected KomikIndoProvider $komikIndoProvider;
    protected MangaPillProvider $mangaPillProvider;
    protected MangaNatoProvider $mangaNatoProvider;
    protected MultiSourceProvider $multiSourceProvider;
    protected AsuraScansProvider $asuraScansProvider;
    protected AtsumaruProvider $atsumaruProvider;
    protected AllAnimeMangaProvider $allAnimeMangaProvider;
    protected BatoProvider $batoProvider;
    protected ShinigamiProvider $shinigamiProvider;
    protected KiryuuProvider $kiryuuProvider;
    protected JikanFallbackService $jikanFallback;
    protected KitsuCatalogService $kitsuCatalog;
    protected MangaUpdatesCatalogService $mangaUpdatesCatalog;

    public function __construct(
        ?AniListProvider $aniList = null,
        ?MangaDexProvider $mangaDex = null,
        ?KomikuProvider $komiku = null,
        ?KomikIndoProvider $komikIndo = null,
        ?MangaPillProvider $mangaPill = null,
        ?MangaNatoProvider $mangaNato = null,
        ?MultiSourceProvider $multiSource = null,
        ?AsuraScansProvider $asuraScans = null,
        ?AtsumaruProvider $atsumaru = null,
        ?AllAnimeMangaProvider $allAnimeManga = null,
        ?BatoProvider $bato = null,
        ?ShinigamiProvider $shinigami = null,
        ?JikanFallbackService $jikan = null,
        ?KiryuuProvider $kiryuu = null,
        ?KitsuCatalogService $kitsu = null,
        ?MangaUpdatesCatalogService $mangaUpdates = null
    ) {
        $this->aniListProvider = $aniList ?? new AniListProvider();
        $this->mangaDexProvider = $mangaDex ?? new MangaDexProvider();
        $this->komikuProvider = $komiku ?? new KomikuProvider();
        $this->komikIndoProvider = $komikIndo ?? new KomikIndoProvider();
        $this->mangaPillProvider = $mangaPill ?? new MangaPillProvider();
        $this->mangaNatoProvider = $mangaNato ?? new MangaNatoProvider();
        $this->multiSourceProvider = $multiSource ?? new MultiSourceProvider();
        $this->asuraScansProvider = $asuraScans ?? new AsuraScansProvider();
        $this->atsumaruProvider = $atsumaru ?? new AtsumaruProvider();
        $this->allAnimeMangaProvider = $allAnimeManga ?? new AllAnimeMangaProvider();
        $this->batoProvider = $bato ?? new BatoProvider();
        $this->shinigamiProvider = $shinigami ?? new ShinigamiProvider();
        $this->kiryuuProvider = $kiryuu ?? new KiryuuProvider();
        $this->jikanFallback = $jikan ?? new JikanFallbackService();
        $this->kitsuCatalog = $kitsu ?? new KitsuCatalogService();
        $this->mangaUpdatesCatalog = $mangaUpdates ?? new MangaUpdatesCatalogService();
    }

    /**
     * Get popular manga with fallback.
     */
    public function getPopular(int $page = 1, int $limit = 24, ?string $category = 'popular', ?string $genre = null): array
    {
        // 1. Primary Global Catalog: AniList GraphQL (Fast, 100% reliable covers, never blocked by Cloudflare/datacenter IPs)
        try {
            $result = $this->aniListProvider->getPopular($page, $limit, $category, $genre);
            if (!empty($result['data'])) {
                return $result;
            }
        } catch (\Throwable $e) {
            Log::warning("AniList getPopular failed: " . $e->getMessage());
        }

        // 2. Secondary Catalog: MangaDex
        try {
            $result = $this->mangaDexProvider->getPopular($page, $limit, $category, $genre);
            if (!empty($result['data'])) {
                return $result;
            }
        } catch (\Throwable $e) {
            Log::warning("MangaDex getPopular failed: " . $e->getMessage());
        }

        // 3. Tertiary Catalog: Jikan v4 (MyAnimeList fallback)
        if (!$genre) {
            try {
                $result = $this->jikanFallback->getPopularManga($page, $limit, (string) ($category ?? 'popular'));
                if (!empty($result['data'])) {
                    return $result;
                }
            } catch (\Throwable $e) {
                Log::warning("Jikan getPopularManga failed: " . $e->getMessage());
            }
        }

        return $this->getFallbackCatalog($page, $limit);
    }

    /**
     * Search manga with query and optional category/genre filter.
     */
    public function search(string $query, int $page = 1, int $limit = 24, ?string $category = null, ?string $genre = null): array
    {
        $result = null;
        try {
            $result = $this->aniListProvider->search($query, $page, $limit, $category, $genre);
        } catch (\Throwable $e) {
            Log::warning("AniList search failed: " . $e->getMessage());
        }

        if (empty($result['data'])) {
            try {
                $result = $this->mangaDexProvider->search($query, $page, $limit, $category, $genre);
            } catch (\Throwable $e) {
                Log::warning("MangaDex search failed: " . $e->getMessage());
                $result = null;
            }
        }

        if (empty($result['data']) && !$genre) {
            try {
                $result = $this->jikanFallback->searchManga($query, $page, $limit);
            } catch (\Throwable $e) {
                Log::warning("MangaService Jikan search error: " . $e->getMessage());
            }
        }

        // Enrich with MangaUpdates (huge Manhwa/Manhua coverage) & Kitsu when
        // primary catalogs returned nothing or only a handful of hits on page 1.
        if (! $genre && ! app()->runningUnitTests() && (empty($result['data']) || ($page === 1 && count($result['data']) < 6))) {
            $extraItems = [];
            try {
                $mu = $this->mangaUpdatesCatalog->searchManga($query, $page, min(12, $limit));
                $extraItems = array_merge($extraItems, $mu['data'] ?? []);
            } catch (\Throwable $e) {
                Log::warning("MangaService MangaUpdates search error: " . $e->getMessage());
            }

            if (empty($result['data']) && empty($extraItems)) {
                try {
                    $kitsu = $this->kitsuCatalog->searchManga($query, $page, min(12, $limit));
                    $extraItems = array_merge($extraItems, $kitsu['data'] ?? []);
                } catch (\Throwable $e) {
                    Log::warning("MangaService Kitsu search error: " . $e->getMessage());
                }
            }

            if (! empty($extraItems)) {
                if (empty($result['data'])) {
                    $result = [
                        'data' => $extraItems,
                        'total' => count($extraItems),
                        'page' => $page,
                        'limit' => $limit,
                        'totalPages' => 1,
                    ];
                } else {
                    $result['data'] = array_merge($result['data'], $extraItems);
                }
            }
        }

        if (!empty($result['data'])) {
            // Deduplicate cards by normalized title AND format across sources
            // (If both Manga and Novel exist: keep 2 results; duplicate sources are merged into 1)
            $deduped = [];
            $seenKeys = [];
            foreach ($result['data'] as $item) {
                $normTitle = strtolower(preg_replace('/[^a-z0-9]/', '', $item['title'] ?? ''));
                $formatKey = strtolower($item['format'] ?? 'manga');
                $key = "{$normTitle}_{$formatKey}";

                if (!empty($normTitle) && !isset($seenKeys[$key])) {
                    $seenKeys[$key] = true;
                    $deduped[] = $item;
                } elseif (empty($normTitle)) {
                    $deduped[] = $item;
                }
            }
            $result['data'] = $deduped;
            return $result;
        }

        return [
            'data' => [],
            'total' => 0,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => 1,
        ];
    }

    /**
     * Get manga detail.
     */
    public function getDetail(string $id): ?array
    {
        $cacheKey = "manga_detail_{$id}";

        return Cache::remember($cacheKey, 86400, function () use ($id) {
            if (str_starts_with($id, 'jikan_')) {
                $malId = (int) substr($id, 6);
                if ($malId > 0) {
                    $manga = $this->jikanFallback->getMangaDetail($malId);
                    if ($manga) {
                        return $manga;
                    }
                }
            }

            if (str_starts_with($id, 'mu_')) {
                $muId = (int) substr($id, 3);
                if ($muId > 0) {
                    $manga = $this->mangaUpdatesCatalog->getMangaDetail($muId);
                    if ($manga) {
                        return $manga;
                    }
                }
            }

            if (str_starts_with($id, 'kitsu_m_')) {
                $kitsuId = (int) substr($id, 8);
                if ($kitsuId > 0) {
                    $manga = $this->kitsuCatalog->getMangaDetail($kitsuId);
                    if ($manga) {
                        return $manga;
                    }
                }
            }

            if (str_starts_with($id, 'al_') || is_numeric($id)) {
                try {
                    $manga = $this->aniListProvider->getDetail($id);
                    if ($manga) {
                        return $manga;
                    }
                } catch (\Throwable $e) {
                    Log::warning("AniList getDetail failed for {$id}: " . $e->getMessage());
                }
            }

            try {
                $manga = $this->mangaDexProvider->getDetail($id);
                if ($manga && !empty($manga['title'])) {
                    return $manga;
                }
            } catch (\Throwable $e) {
                Log::warning("MangaDex getDetail failed for {$id}: " . $e->getMessage());
            }

            // Fallback detail from catalog to prevent 404
            foreach ($this->getFallbackCatalog(1, 50)['data'] as $item) {
                if ($item['id'] === $id) {
                    return [
                        'id' => $item['id'],
                        'title' => $item['title'],
                        'format' => $item['format'] ?? 'MANGA',
                        'altTitles' => [$item['title']],
                        'description' => $item['description'],
                        'coverUrl' => $item['coverUrl'],
                        'status' => $item['status'],
                        'year' => $item['year'],
                        'contentRating' => $item['contentRating'],
                        'tags' => $item['tags'],
                        'authors' => 'Official Creator',
                        'artists' => 'Official Creator',
                        'hasIndo' => true,
                        'hasEnglish' => true,
                        'externalLinks' => [],
                    ];
                }
            }

            return null;
        });
    }

    /**
     * Multi-Source Hybrid Aggregator:
     * Combines English sources (MangaDex, MangaPill, WeebCentral/MangaHere,
     * Asura Scans, Atsumaru, MangaNato) and Indonesian sources (Komiku,
     * KomikIndo, Bacakomik, WestManga, Shinigami ID).
     * If one source has missing or DMCA'd chapters, other sources complement each other.
     */
    public function getChapters(string $id, ?string $language = null, ?bool &$partial = null): array
    {
        $partial = false;
        $langKey = $language ?: 'all';
        $v = self::CACHE_VERSION;
        $cacheKey = "aggregated_{$v}_chapters_{$id}_{$langKey}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! empty($cached)) {
            return $cached;
        }

        // If the combined list is already cached, derive a single-language view
        // from it instead of scraping every provider again. This is what makes
        // the parallel per-language requests on the detail page instant.
        if ($language && in_array($language, ['id', 'en'], true)) {
            $allCached = Cache::get("aggregated_{$v}_chapters_{$id}_all");
            if (is_array($allCached) && ! empty($allCached)) {
                $filtered = array_values(array_filter(
                    $allCached,
                    fn ($c) => ($c['language'] ?? '') === $language
                ));
                if (! empty($filtered)) {
                    Cache::put($cacheKey, $filtered, 43200);

                    return $filtered;
                }
            }
        }

        // An empty array is a deliberate short-lived "nothing found" marker.
        if (is_array($cached)) {
            return $cached;
        }

        // Hard time budget: we would rather return a partial list than let the
        // serverless function hit its timeout (which produces a 504 and no
        // cache at all). Provider-level caches make the next attempt much
        // cheaper, so partial results still converge quickly.
        $startedAt = microtime(true);
        $budget = (float) env('CHAPTERS_TIME_BUDGET', 15);
        $deadlineHit = false;
        $hasTime = function () use ($startedAt, $budget, &$deadlineHit): bool {
            if ((microtime(true) - $startedAt) >= $budget) {
                $deadlineHit = true;

                return false;
            }

            return true;
        };

        $chapters = (function () use ($id, $language, $hasTime, &$deadlineHit) {
            $manga = $this->getDetail($id);
            $title = $manga['title'] ?? '';
            $altTitles = $manga['altTitles'] ?? [];

            // 1. Primary Source: MangaDex Chapters (EN & ID)
            $dexChapters = [];
            if ($hasTime()) {
                try {
                    $dexId = $id;
                    if (str_starts_with($id, 'al_') || is_numeric($id)) {
                        $search = $this->mangaDexProvider->search($title, 1, 5);
                        if (! empty($search['data'])) {
                            $normalize = fn (string $s) => strtolower(trim(preg_replace('/[^a-z0-9]/', '', $s)));
                            $targetNorm = $normalize($title);
                            foreach ($search['data'] as $cand) {
                                $candNorm = $normalize($cand['title'] ?? '');
                                similar_text($targetNorm, $candNorm, $pct);
                                if ($targetNorm === $candNorm || $pct >= 65) {
                                    $dexId = $cand['id'];
                                    break;
                                }
                            }
                        }
                    }
                    if ($dexId && ! str_starts_with($dexId, 'al_')) {
                        $dexChapters = $this->mangaDexProvider->getChapters($dexId, $language);
                        foreach ($dexChapters as &$dc) {
                            $dc['provider'] = 'MangaDex';
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("MangaDex chapter fetch failed for {$id}: ".$e->getMessage());
                }
            }

            // Count what MangaDex already delivered with directly readable pages.
            // External links (e.g. MangaPlus without direct images) don't count
            // as complete coverage so readers get working panels from our archive providers.
            $dexIndoCount = count(array_filter($dexChapters, fn ($c) => ($c['language'] ?? '') === 'id' && empty($c['externalUrl'])));
            $dexEnCount = count(array_filter($dexChapters, fn ($c) => ($c['language'] ?? '') === 'en' && empty($c['externalUrl'])));
            $enoughChapters = 35;

            // 2. Indonesian Sources (Komiku + KomikIndo + WestManga + Bacakomik + Shinigami ID)
            $indoChapters = [];
            if ((! $language || $language === 'id') && $dexIndoCount < $enoughChapters && $hasTime()) {
                // Indonesian Source 1: Komiku
                try {
                    if ($hasTime() && count($indoChapters) + $dexIndoCount < $enoughChapters) {
                        $komiku = $this->komikuProvider->getChapters($title, $altTitles);
                        $indoChapters = array_merge($indoChapters, $komiku);
                    }
                } catch (\Throwable $e) {
                    Log::warning("Komiku chapter fetch failed: " . $e->getMessage());
                }

                // Indonesian Source 2: KomikIndo
                try {
                    if ($hasTime() && count($indoChapters) + $dexIndoCount < $enoughChapters) {
                        $komikindo = $this->komikIndoProvider->getChapters($title, $altTitles);
                        $indoChapters = array_merge($indoChapters, $komikindo);
                    }
                } catch (\Throwable $e) {
                    Log::warning("KomikIndo chapter fetch failed: " . $e->getMessage());
                }

                // Indonesian Source 3: Shinigami ID / Custom Indo Manga API (Manhwa/Manhua ID)
                try {
                    if ($hasTime() && count($indoChapters) + $dexIndoCount < $enoughChapters) {
                        $shinigami = $this->shinigamiProvider->getChapters($title, $altTitles);
                        $indoChapters = array_merge($indoChapters, $shinigami);
                    }
                } catch (\Throwable $e) {
                    Log::warning("Shinigami chapter fetch failed: " . $e->getMessage());
                }

                // Indonesian Source 4: Kiryuu (Manga/Manhwa/Manhua ID)
                try {
                    if ($hasTime() && count($indoChapters) + $dexIndoCount < $enoughChapters) {
                        $kiryuu = $this->kiryuuProvider->getChapters($title, $altTitles);
                        $indoChapters = array_merge($indoChapters, $kiryuu);
                    }
                } catch (\Throwable $e) {
                    Log::warning("Kiryuu chapter fetch failed: " . $e->getMessage());
                }

                // Indonesian Source 4: MultiSource (Bacakomik, WestManga)
                try {
                    if ($hasTime() && count($indoChapters) + $dexIndoCount < $enoughChapters) {
                        $multiId = $this->multiSourceProvider->getIndoChapters($title, $altTitles);
                        $indoChapters = array_merge($indoChapters, $multiId);
                    }
                } catch (\Throwable $e) {
                    Log::warning("MultiSource Indo chapter fetch failed: " . $e->getMessage());
                }
            }

            // 3. English Sources (MangaPill + WeebCentral/MangaHere + Asura + Atsumaru + MangaNato)
            $enChapters = [];
            if ((! $language || $language === 'en') && $dexEnCount < $enoughChapters && $hasTime()) {
                // English Source 1: MangaPill (comprehensive English archive)
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $mp = $this->mangaPillProvider->getChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $mp);
                    }
                } catch (\Throwable $e) {
                    Log::warning("MangaPill chapter fetch failed: " . $e->getMessage());
                }

                // English Source 2: WeebCentral & MangaHere
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $multiEn = $this->multiSourceProvider->getEnglishChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $multiEn);
                    }
                } catch (\Throwable $e) {
                    Log::warning("MultiSource EN chapter fetch failed: " . $e->getMessage());
                }

                // English Source 3: Asura Scans (manhwa/manhua catalogue)
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $asura = $this->asuraScansProvider->getChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $asura);
                    }
                } catch (\Throwable $e) {
                    Log::warning("Asura Scans chapter fetch failed: " . $e->getMessage());
                }

                // English Source 4: Atsumaru (WebP pages, modern catalogue)
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $atsu = $this->atsumaruProvider->getChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $atsu);
                    }
                } catch (\Throwable $e) {
                    Log::warning("Atsumaru chapter fetch failed: " . $e->getMessage());
                }

                // English Source 5: AllAnime GraphQL (EN Manga/Manhwa/Manhua)
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $aam = $this->allAnimeMangaProvider->getChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $aam);
                    }
                } catch (\Throwable $e) {
                    Log::warning("AllAnimeManga chapter fetch failed: " . $e->getMessage());
                }

                // English Source 6: Bato.to (Manhwa/Manhua & Official Rips)
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $bato = $this->batoProvider->getChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $bato);
                    }
                } catch (\Throwable $e) {
                    Log::warning("Bato chapter fetch failed: " . $e->getMessage());
                }

                // English Source 7: MangaNato (fallback)
                try {
                    if ($hasTime() && count($enChapters) + $dexEnCount < $enoughChapters) {
                        $nato = $this->mangaNatoProvider->getChapters($title, $altTitles);
                        $enChapters = array_merge($enChapters, $nato);
                    }
                } catch (\Throwable $e) {
                    Log::warning("MangaNato chapter fetch failed: " . $e->getMessage());
                }
            }

            // 4. Merge all sources together and deduplicate
            $all = array_merge($dexChapters, $indoChapters, $enChapters);
            // Explicitly filter out any legacy MangaHere / foreign chapters
            $all = array_values(array_filter($all, fn ($c) => ($c['provider'] ?? '') !== 'MangaHere' && ! str_starts_with($c['id'] ?? '', 'mh_')));

            // Deduplicate by language + normalised chapter number. Labels such as
            // "Extra 36" and "Chapter 36" are different entries even though
            // they share a number, so keep the label kind in the key when
            // they collide.
            $uniqueMap = [];
            foreach ($all as $chap) {
                $lang = $chap['language'] ?? 'en';
                $rawNum = trim((string) ($chap['chapter'] ?? '0'));
                if ($rawNum !== '' && is_numeric($rawNum)) {
                    $num = (string) ((float) $rawNum);
                    if (str_contains($num, '.')) {
                        $num = rtrim(rtrim($num, '0'), '.');
                    }
                    $chap['chapter'] = $num;
                } else {
                    $num = $rawNum !== '' ? $rawNum : '0';
                }
                $baseKey = "{$lang}_{$num}";
                $key = $baseKey;

                $kind = $this->chapterKind($chap['title'] ?? '') ?: 'main';
                if (isset($uniqueMap[$baseKey])) {
                    $existingKind = $this->chapterKind($uniqueMap[$baseKey]['title'] ?? '') ?: 'main';
                    if ($kind !== $existingKind) {
                        $key = $baseKey.'_'.$kind;
                    }
                }

                if (!isset($uniqueMap[$key])) {
                    $uniqueMap[$key] = $chap;
                } else {
                    // If existing item is an external redirect (e.g. MangaPlus without direct images)
                    // and the incoming chapter has direct readable pages, replace it!
                    if (!empty($uniqueMap[$key]['externalUrl']) && empty($chap['externalUrl'])) {
                        $uniqueMap[$key] = $chap;
                    } elseif (empty($uniqueMap[$key]['title']) && !empty($chap['title'])) {
                        $uniqueMap[$key]['title'] = $chap['title'];
                    }
                }
            }

            $merged = array_values($uniqueMap);

            // Natural sort descending by chapter number with deterministic tie-breakers
            usort($merged, function ($a, $b) {
                $numA = (float) ($a['chapter'] ?? 0);
                $numB = (float) ($b['chapter'] ?? 0);
                if ($numA != $numB) {
                    return ($numA < $numB) ? 1 : -1;
                }
                $kindA = $this->chapterKind($a['title'] ?? '') ?: 'main';
                $kindB = $this->chapterKind($b['title'] ?? '') ?: 'main';
                if ($kindA !== $kindB) {
                    return $kindA === 'main' ? -1 : 1;
                }
                $langCmp = strcmp($a['language'] ?? '', $b['language'] ?? '');
                if ($langCmp !== 0) {
                    return $langCmp;
                }

                return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
            });

            $ttl = $deadlineHit ? 300 : 43200;

            // If fetching all languages, also prime individual language caches
            if (! $language) {
                $indoCh = array_values(array_filter($merged, fn ($c) => ($c['language'] ?? '') === 'id'));
                $enCh = array_values(array_filter($merged, fn ($c) => ($c['language'] ?? '') === 'en'));
                $v = self::CACHE_VERSION;
                Cache::put("aggregated_{$v}_chapters_{$id}_id", $indoCh, $ttl);
                Cache::put("aggregated_{$v}_chapters_{$id}_en", $enCh, $ttl);
            }

            // Filter by requested language if specified
            if ($language && in_array($language, ['id', 'en'])) {
                $merged = array_values(array_filter($merged, fn ($c) => ($c['language'] ?? '') === $language));
            }

            return $merged;
        })();

        // Never keep an empty aggregation around for long: a transient upstream
        // failure should be retried soon, but re-scraping on every single page
        // view of a manga with no sources is far worse. Five minutes is the
        // compromise.
        if (empty($chapters)) {
            Cache::put($cacheKey, [], 300);
        } else {
            // Partial results expire quickly so the next request can finish the job.
            Cache::put($cacheKey, $chapters, $deadlineHit ? 300 : 43200);
        }

        $partial = $deadlineHit;

        return $chapters;
    }

    /**
     * Distinguish main chapters from extras/side stories so that
     * "Chapter 36" and "Extra 36" are not collapsed into one entry.
     */
    protected function chapterKind(string $title): string
    {
        $label = strtolower(trim($title));
        if ($label === '') {
            return 'main';
        }
        if (preg_match('/^(extra|side\s*story|special|bonus)\b/', $label)) {
            return 'extra';
        }
        if (preg_match('/^(chapter|ch\.?|episode|ep\.?)\b/', $label)) {
            return 'main';
        }

        return '';
    }

    /**
     * Get chapter pages dynamically based on provider prefix or direct source.
     */
    public function getChapterPages(string $chapterId, ?string $source = null): ?array
    {
        try {
            if ($source === 'Komiku' || str_starts_with($chapterId, 'kmk_')) {
                return $this->komikuProvider->getChapterPages($chapterId);
            }
            if ($source === 'MangaPill' || str_starts_with($chapterId, 'mp_')) {
                return $this->mangaPillProvider->getChapterPages($chapterId);
            }
            if ($source === 'MangaNato' || str_starts_with($chapterId, 'nato_')) {
                return $this->mangaNatoProvider->getChapterPages($chapterId);
            }
            if ($source === 'KomikIndo' || str_starts_with($chapterId, 'kmd_')) {
                return $this->komikIndoProvider->getChapterPages($chapterId);
            }
            if ($source === 'Kiryuu' || str_starts_with($chapterId, 'kry_')) {
                return $this->kiryuuProvider->getChapterPages($chapterId);
            }
            if (str_starts_with($chapterId, 'shn2_') || $source === 'Komikcast') {
                return $this->shinigamiProvider->getChapterPages($chapterId);
            }
            if (in_array($source, ['WeebCentral', 'MangaHere', 'WestManga', 'Bacakomik', 'Shinigami ID']) || preg_match('/^(wb_|mh_|wm_|bk_|shn_)/', $chapterId)) {
                return $this->multiSourceProvider->getChapterPages($chapterId);
            }
            if ($source === 'Asura Scans' || str_starts_with($chapterId, 'as_')) {
                return $this->asuraScansProvider->getChapterPages($chapterId);
            }
            if ($source === 'Atsumaru' || str_starts_with($chapterId, 'atsu_')) {
                return $this->atsumaruProvider->getChapterPages($chapterId);
            }
            if ($source === 'AllAnime' || str_starts_with($chapterId, 'aam_')) {
                return $this->allAnimeMangaProvider->getChapterPages($chapterId);
            }
            if ($source === 'Bato.to' || str_starts_with($chapterId, 'bato_')) {
                return $this->batoProvider->getChapterPages($chapterId);
            }

            return $this->mangaDexProvider->getChapterPages($chapterId);
        } catch (\Throwable $e) {
            Log::error("MangaService getChapterPages error for {$chapterId}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Proxy fetch image with multi-domain DoH support.
     */
    public function fetchImage(string $url): ?array
    {
        return $this->mangaDexProvider->fetchImage($url);
    }

    /**
     * List of popular genres for quick filtering.
     */
    public function getGenres(): array
    {
        return [
            'Action',
            'Adventure',
            'Comedy',
            'Drama',
            'Fantasy',
            'Horror',
            'Isekai',
            'Mystery',
            'Psychological',
            'Romance',
            'Sci-Fi',
            'Slice of Life',
            'Supernatural',
            'Thriller',
        ];
    }

    /**
     * Fallback mock catalog in case external API is temporarily unreachable.
     */
    protected function getFallbackCatalog(int $page, int $limit): array
    {
        $mock = [
            [
                'id' => 'a77742b1-befd-49a4-bff5-1ad4e6b0ef7b',
                'title' => 'Chainsaw Man',
                'description' => 'Denji has a simple dream—to live a happy and peaceful life with the girl he likes. But harsh reality forces him to work as a devil hunter alongside a chainsaw dog devil named Pochita.',
                'coverUrl' => '/images/covers/chainsaw-man.png',
                'status' => 'Ongoing',
                'year' => 2018,
                'contentRating' => 'Safe',
                'tags' => ['Action', 'Comedy', 'Supernatural'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => '32d76d19-8a05-4db0-9fc2-e0b0648fe9d0',
                'title' => 'Solo Leveling (Na Honjaman Level-Up)',
                'description' => 'In a world where hunters with magical powers fight deadly monsters, Sung Jinwoo is the weakest hunter of all—until he gains access to a mysterious quest that lets him level up without limit.',
                'coverUrl' => '/images/covers/solo-leveling.jpg',
                'status' => 'Completed',
                'year' => 2018,
                'contentRating' => 'Safe',
                'tags' => ['Action', 'Fantasy', 'Adventure'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => 'e78a489b-6632-4d61-b069-52341f236239',
                'title' => 'One Piece',
                'description' => 'Gol D. Roger, the Pirate King, revealed the existence of his greatest treasure, the "One Piece". Monkey D. Luffy sets out to sail the Grand Line and become the next Pirate King.',
                'coverUrl' => '/images/covers/one-piece.jpg',
                'status' => 'Ongoing',
                'year' => 1997,
                'contentRating' => 'Safe',
                'tags' => ['Action', 'Adventure', 'Comedy', 'Fantasy'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => 'c52b2ce3-7f95-469c-96b0-479524fb7a1a',
                'title' => 'Jujutsu Kaisen',
                'description' => 'Yuuji Itadori is a high school student with extraordinary physical strength who accidentally swallows the cursed finger of Ryomen Sukuna and is drawn into the world of Jujutsu sorcerers.',
                'coverUrl' => '/images/covers/jujutsu-kaisen.jpg',
                'status' => 'Completed',
                'year' => 2018,
                'contentRating' => 'Safe',
                'tags' => ['Action', 'Supernatural', 'Fantasy'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => 'a96676e5-8ae2-425e-b549-7f15dd34a6d8',
                'title' => 'Komi-san wa Komyushou Desu.',
                'description' => 'Komi Shouko is the most elegant and popular girl in her school, but she suffers from extreme social anxiety that makes it difficult for her to communicate.',
                'coverUrl' => '/images/covers/komi-san.png',
                'status' => 'Ongoing',
                'year' => 2016,
                'contentRating' => 'Safe',
                'tags' => ['Comedy', 'Romance', 'Slice of Life'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => 'b76735be-5ce2-4752-b883-93cf0e81e9f2',
                'title' => 'Sousou no Frieren',
                'description' => 'The elf mage Frieren defeated the Demon King alongside her party of heroes. As an immortal being, she begins a new journey to understand the meaning of human life and the feelings her companions left behind.',
                'coverUrl' => '/images/covers/frieren.jpg',
                'status' => 'Ongoing',
                'year' => 2020,
                'contentRating' => 'Safe',
                'tags' => ['Adventure', 'Drama', 'Fantasy'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => '6b1eb93e-473a-4ab3-9922-1a66d2a29a4a',
                'title' => 'SPY x FAMILY',
                'description' => 'To complete a secret mission to preserve world peace, the number-one spy Twilight must form a fake family by marrying an assassin and adopting a telepathic child.',
                'coverUrl' => '/images/covers/spy-family.jpg',
                'status' => 'Ongoing',
                'year' => 2019,
                'contentRating' => 'Safe',
                'tags' => ['Action', 'Comedy', 'Slice of Life'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
            [
                'id' => '304ceac3-8cdb-4fe7-acf7-2b6ff7a60613',
                'title' => 'Tokyo Ghoul',
                'description' => 'Ken Kaneki becomes a half-ghoul after a deadly date, forcing him to live a secret life between humans and flesh-eating monsters.',
                'coverUrl' => '/images/covers/tokyo-ghoul.png',
                'status' => 'Completed',
                'year' => 2011,
                'contentRating' => 'Safe',
                'tags' => ['Action', 'Horror', 'Psychological'],
                'hasIndo' => true,
                'hasEnglish' => true,
            ],
        ];

        return [
            'data' => $mock,
            'total' => count($mock),
            'page' => $page,
            'limit' => $limit,
            'totalPages' => 1,
        ];
    }
}
