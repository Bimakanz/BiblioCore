<?php

namespace App\Http\Controllers;

use App\Services\Anime\AnimeExtraSources;
use App\Services\Anime\AnimeProxyService;
use App\Services\Anime\AnimeService;
use App\Services\Anime\AnimeStreamProvider;
use App\Services\Anime\AniSkipService;
use App\Services\Anime\OpenSubtitlesSource;
use App\Services\Anime\SubtitleLanguageDetector;
use App\Services\Anime\SubtitleTranslator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AnimeController extends Controller
{
    public function __construct(
        protected AnimeService $animeService,
        protected AnimeStreamProvider $streamProvider,
        protected SubtitleTranslator $subtitleTranslator,
        protected SubtitleLanguageDetector $subtitleLanguageDetector,
        protected AnimeExtraSources $extraSources,
        protected AnimeProxyService $proxyService,
        protected AniSkipService $aniSkipService,
        protected OpenSubtitlesSource $openSubtitles,
    ) {}

    /** Instant live search for the header search bar (anime mode). */
    public function liveSearch(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = trim((string) $request->input('q', ''));
        if (strlen($query) < 2) {
            return response()->json(['data' => []])
                ->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=3600');
        }

        $results = Cache::remember('anime_live_search_v2_' . md5(strtolower($query)), 3600, function () use ($query) {
            $res = $this->animeService->search($query, 1, 8);

            return array_map(fn ($a) => [
                'id' => $a['id'] ?? '',
                'title' => $a['title'] ?? 'Untitled',
                'coverUrl' => $a['coverUrl'] ?? null,
                'status' => $a['status'] ?? 'Ongoing',
                'format' => $a['format'] ?? 'TV',
                'year' => $a['year'] ?? null,
                'episodes' => $a['episodes'] ?? null,
                'airedEpisodes' => $a['airedEpisodes'] ?? null,
            ], array_slice($res['data'] ?? [], 0, 8));
        });

        return response()->json(['data' => $results])
            ->header('Cache-Control', 'public, max-age=120, s-maxage=600, stale-while-revalidate=3600');
    }

    /**
     * Anime home (sectioned, wide landscape cards) or, when searching /
     * filtering / paginating, the catalogue grid.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $category = $request->input('category', 'popular');
        $genre = $request->input('genre', '');
        $format = strtoupper(trim((string) $request->input('format', '')));
        $sort = strtolower(trim((string) $request->input('sort', '')));
        $page = max(1, (int) $request->input('page', 1));
        $limit = 24;

        $categoryFilter = in_array($category, ['popular', 'trending', 'season', 'top', 'ongoing', 'completed', 'upcoming'], true) ? $category : 'popular';
        $genreFilter = $genre !== '' ? $genre : null;
        $formatFilter = array_key_exists($format, AnimeService::FORMAT_MAP) ? $format : null;
        $sortFilter = in_array($sort, ['year_desc', 'year_asc', 'score_desc', 'popularity_desc'], true) ? $sort : null;
        $isBrowse = $search !== '' || $request->has('category') || $request->has('genre') || $formatFilter !== null || $sortFilter !== null || $page > 1;

        if ($isBrowse) {
            $result = $search !== ''
                ? $this->animeService->search($search, $page, $limit, $genreFilter, $formatFilter, $sortFilter)
                : $this->animeService->getPopular($page, $limit, $categoryFilter, $genreFilter, $formatFilter, $sortFilter);

            return response()->view('anime.index', [
                'mode' => 'browse',
                'animes' => $result['data'] ?? [],
                'total' => $result['total'] ?? 0,
                'page' => $page,
                'totalPages' => $result['totalPages'] ?? 1,
                'search' => $search,
                'currentCategory' => $categoryFilter,
                'currentGenre' => $genre,
                'currentFormat' => $formatFilter ?? '',
                'currentSort' => $sortFilter ?? '',
                'genres' => $this->animeService->getGenres(),
                'seasonInfo' => $this->animeService->currentSeason(),
            ])->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=86400');
        }

        $season = $this->animeService->currentSeason();
        $sections = $this->animeService->homeSections();
        $hero = $this->animeService->enrichHeroImages($sections['trending'] ?? [], 6);
        $airingSchedule = $this->animeService->getAiringSchedule();

        // Merge any unreleased seasonal titles into Coming Soon (deduplicated)
        $upcomingMerged = [];
        $seenUpcoming = [];
        foreach (array_merge($sections['upcoming'] ?? [], $sections['season'] ?? []) as $item) {
            $itemId = $item['id'] ?? null;
            if (! $itemId || isset($seenUpcoming[$itemId])) {
                continue;
            }
            $isUpcomingItem = ($item['statusRaw'] ?? '') === 'NOT_YET_RELEASED'
                || ($item['status'] ?? '') === 'Coming Soon';
            if (! $isUpcomingItem) {
                continue;
            }
            $seenUpcoming[$itemId] = true;
            $upcomingMerged[] = $item;
        }

        $hasHomeData = !empty($hero) || !empty($sections['trending']) || !empty($sections['top']);
        $cacheHeader = $hasHomeData
            ? 'public, max-age=60, s-maxage=300, stale-while-revalidate=86400'
            : 'no-store, no-cache, must-revalidate';

        return response()->view('anime.index', [
            'mode' => 'home',
            'hero' => $hero,
            'trending' => $sections['trending'] ?? [],
            'airingSchedule' => $airingSchedule,
            'seasonPopular' => [],
            'topRated' => $sections['top'] ?? [],
            'upcoming' => $upcomingMerged,
            'genres' => $this->animeService->getGenres(),
            'seasonInfo' => $season,
            'search' => '',
            'currentCategory' => 'popular',
            'currentGenre' => '',
            'currentFormat' => '',
            'currentSort' => '',
        ])->header('Cache-Control', $cacheHeader);
    }

    /** Weekly anime airing schedule (UTC timestamps, formatted client-side in user's local timezone). */
    public function schedule(): Response
    {
        $items = $this->animeService->getAiringSchedule();
        $cacheHeader = ! empty($items)
            ? 'public, max-age=60, s-maxage=600, stale-while-revalidate=3600'
            : 'no-store, no-cache, must-revalidate';

        return response()->view('anime.schedule', [
            'scheduleItems' => $items,
            'seasonInfo' => $this->animeService->currentSeason(),
        ])->header('Cache-Control', $cacheHeader);
    }

    /** Detail page. Episodes are NEVER resolved synchronously here. */
    public function show(string $id): Response
    {
        $anime = $this->animeService->getDetail($id);
        if (!$anime) {
            abort(404, 'Anime not found.');
        }

        return response()->view('anime.show', [
            'anime' => $anime,
            'available' => ! $this->animeService->isUnplayable($anime),
            'episodesUrl' => route('anime.episodes.json', ['id' => $id]),
        ])->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=86400');
    }

    /** Async episode list (AniList id -> streaming provider slug -> episodes). */
    public function episodesJson(string $id, Request $request): \Illuminate\Http\JsonResponse
    {
        $anime = $this->animeService->getDetail($id);
        if (!$anime) {
            return response()->json(['episodes' => [], 'total' => 0], 404);
        }

        // A title the catalogue already knows is unplayable: never hand the
        // player a synthetic episode list that is guaranteed to fail.
        if ($this->animeService->isUnplayable($anime)) {
            return response()->json([
                'providerId' => null,
                'providers' => [],
                'episodes' => [],
                'total' => 0,
                'audio' => $request->query('audio') === 'dub' ? 'dub' : 'sub',
                'audioAvailable' => ['sub' => false, 'dub' => false],
                'available' => false,
            ])->header('Cache-Control', 'no-store');
        }

        $audio = $request->query('audio') === 'dub' ? 'dub' : 'sub';
        $providerId = null;
        $providers = [];
        $audioAvailable = ['sub' => false, 'dub' => false];
        $statusRaw = strtoupper((string) ($anime['statusRaw'] ?? ''));
        if (in_array($statusRaw, ['NOT_YET_RELEASED', 'CANCELLED'], true)) {
            return response()->json([
                'providerId' => null,
                'providers' => [],
                'episodes' => [],
                'total' => 0,
                'audio' => $audio,
                'audioAvailable' => ['sub' => false, 'dub' => false],
                'unreleased' => $statusRaw === 'NOT_YET_RELEASED',
            ])->header('Cache-Control', 'public, max-age=300, s-maxage=900');
        }

        try {
            $numericId = $this->resolveAnilistId($id, $anime);
            $data = $this->streamProvider->getEpisodes($numericId, $this->airedEpisodes($anime), $audio, $anime);
            $episodes = $data['episodes'] ?? [];
            $providerId = $data['provider'] ?? null;
            $providers = $data['providers'] ?? [];
            $audioAvailable = $data['audioAvailable'] ?? $audioAvailable;
        } catch (\Throwable $e) {
            Log::error("episodesJson failed for {$id}: " . $e->getMessage());
            $episodes = [];
        }

        $cacheControl = empty($episodes)
            ? 'public, max-age=30, s-maxage=60, stale-while-revalidate=120'
            : 'public, max-age=60, s-maxage=600, stale-while-revalidate=86400';

        return response()->json([
            'providerId' => $providerId,
            'providers' => $providers,
            'episodes' => $episodes,
            'total' => count($episodes),
            'audio' => $audio,
            'audioAvailable' => $audioAvailable,
        ])->header('Cache-Control', $cacheControl);
    }

    /**
     * How many episodes have already aired, straight from AniList metadata.
     * Used only as a completeness hint when picking streaming providers:
     * a provider that only lists 1 of 7 aired episodes is not good enough,
     * so the resolver keeps asking the next wave of providers.
     */
    protected function airedEpisodes(array $anime): ?int
    {
        $statusRaw = strtoupper((string) ($anime['statusRaw'] ?? ''));
        if (in_array($statusRaw, ['NOT_YET_RELEASED', 'CANCELLED'], true)) {
            return 0;
        }

        $next = $anime['nextAiring']['episode'] ?? $anime['nextAiringEp'] ?? null;
        if (is_numeric($next) && (int) $next > 0) {
            return max(0, (int) $next - 1);
        }

        $total = $anime['episodes'] ?? null;
        return is_numeric($total) && (int) $total > 0 ? (int) $total : null;
    }

    /**
     * Extract a real AniList ID without ever mistaking MAL (`mal_*`) or
     * Kitsu (`kitsu_*`) numeric IDs for AniList IDs.
     */
    protected function resolveAnilistId(string $id, ?array $anime = null): int
    {
        $fromAnime = (int) ($anime['anilistId'] ?? 0);
        if ($fromAnime > 0) {
            return $fromAnime;
        }
        if (str_starts_with($id, 'mal_') || str_starts_with($id, 'kitsu_')) {
            return 0;
        }

        return (int) preg_replace('/[^0-9]/', '', $id);
    }

    /** Watch page shell. Stream resolution happens async via streamJson. */
    /**
     * Recommendations for the watch page sidebar: popular titles sharing the
     * current anime's primary genre, topped up with top-rated/trending ones.
     * Cached server-side for an hour and loaded asynchronously by the page,
     * so it never slows the player down.
     */
    public function recommendationsJson(string $id)
    {
        $anime = $this->animeService->getDetail($id);
        if (!$anime) {
            return response()->json(['recommendations' => []], 404);
        }

        $recos = Cache::remember('anime_reco_' . $anime['anilistId'], 3600, function () use ($anime) {
            // Genre-similar ONLY (no trending/top-rated filler): pool the
            // popular titles of the watched anime's first three genres, then
            // rank by how many genres they share with it, score as tiebreak.
            $myGenres = $anime['genres'] ?? [];
            $pool = [];
            foreach (array_slice($myGenres, 0, 3) as $genre) {
                $res = $this->animeService->getPopular(1, 12, 'popular', $genre);
                foreach ($res['data'] ?? [] as $item) {
                    $pool[$item['id']] = $item;
                }
            }
            unset($pool[$anime['id']]);
            $items = array_values($pool);
            usort($items, function ($a, $b) use ($myGenres) {
                $sharedA = count(array_intersect($myGenres, $a['genres'] ?? []));
                $sharedB = count(array_intersect($myGenres, $b['genres'] ?? []));
                if ($sharedA !== $sharedB) {
                    return $sharedB <=> $sharedA;
                }
                return ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
            });
            $out = [];
            foreach (array_slice($items, 0, 8) as $item) {
                $out[] = [
                    'id' => $item['id'],
                    'title' => $item['title'],
                    'coverUrl' => $item['coverUrl'],
                    'bannerUrl' => $item['bannerUrl'],
                    'score' => $item['score'],
                    'year' => $item['year'],
                    'format' => $item['format'],
                    'episodes' => $item['episodes'],
                    'status' => $item['status'],
                    'genres' => array_slice($item['genres'] ?? [], 0, 3),
                ];
            }
            return $out;
        });

        return response()->json(['recommendations' => $recos])
            ->header('Cache-Control', 'public, max-age=300');
    }

    public function watch(string $id, Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $anime = $this->animeService->getDetail($id);
        if (!$anime) {
            abort(404, 'Anime not found.');
        }

        $episodeId = (string) $request->query('ep', '');
        if ($episodeId === '') {
            return redirect()->route('anime.show', ['id' => $id]);
        }

        // Known-dead title: send the visitor back to the detail page, which
        // now explains that it has no digital release instead of mounting a
        // player that can never load.
        if ($this->animeService->isUnplayable($anime)) {
            return redirect()->route('anime.show', ['id' => $id, 'unavailable' => 1]);
        }

        // Seed the title cache before the browser asks for the stream: a
        // burned-in request is resolved by title, not by episode id.
        $this->streamProvider->rememberTitles($anime);

        return response()->view('anime.watch', [
            'anime' => $anime,
            'episodeId' => $episodeId,
            'episodeNumber' => max(1, (int) $request->query('n', 1)),
            'audio' => $request->query('audio') === 'dub' ? 'dub' : 'sub',
            'dubAvailable' => $this->streamProvider->dubAvailable($this->resolveAnilistId($id, $anime)),
            'modes' => $this->streamProvider->modes(),
            'streamUrl' => route('anime.stream.json', ['id' => $id])
                . '?ep=' . urlencode($episodeId)
                . '&n=' . max(1, (int) $request->query('n', 1)),
            'episodesUrl' => route('anime.episodes.json', ['id' => $id]),
            'subtitleIdUrl' => route('anime.subtitle.id') . '?ep=' . urlencode($episodeId),
        ])->header('Cache-Control', 'public, max-age=60, s-maxage=300, stale-while-revalidate=3600');
    }

    /**
     * Resolve playback: direct HLS sources rewritten through our playlist
     * proxy, subtitle tracks through our subtitle proxy. No embed URLs are
     * ever returned, so no third-party page/script reaches the browser.
     */
    public function streamJson(string $id, Request $request): \Illuminate\Http\JsonResponse
    {
        $episodeId = (string) $request->query('ep', '');
        if ($episodeId === '') {
            return response()->json(['error' => 'Invalid episode'], 400);
        }
        $server = $request->query('server');
        $server = is_string($server) && $server !== '' ? $server : null;
        $numericId = $this->resolveAnilistId($id);
        $episodeNumber = max(0, (int) $request->query('n', 0));

        // Watch pages are edge-cached and serverless containers may not share
        // /tmp cache, so re-seed the title cache on demand whenever a title-based
        // burned-in mode (e.g. server=id) is requested and the cache is cold.
        // Skip for server=animeheaven because Ani.pm is keyed directly by AniList ID.
        if ($server !== null && $server !== 'animeheaven' && $numericId > 0 && (! Cache::has("anime_titles_{$numericId}") || ! Cache::has("anime_ep_count_{$numericId}"))) {
            try {
                $anime = $this->animeService->getDetail($id);
                if (is_array($anime) && ! empty($anime)) {
                    $this->streamProvider->rememberTitles($anime);
                }
            } catch (\Throwable $e) {
                Log::debug("streamJson title seed failed for {$id}: " . $e->getMessage());
            }
        }

        // Resolve the episode. getStream() already walks the episode's own
        // provider plus one alternate and falls back from dub to sub, so the
        // controller must not fan out again: every watch call costs 10-15 s
        // upstream and the request budget is 60 s.
        $stream = null;
        try {
            $stream = $this->streamProvider->getStream($episodeId, $server, $numericId ?: null, $episodeNumber ?: null);
        } catch (\Throwable $e) {
            Log::error("streamJson failed for {$episodeId}: " . $e->getMessage());
        }

        if (!$stream || empty($stream['sources'])) {
            $this->markUnavailableWhenNoEpisodes($id);
            return response()->json([
                'error' => 'This episode is not available on any provider yet.',
                'unavailable' => true,
                'reason' => 'no_stream',
            ], 404)->header('Cache-Control', 'no-store');
        }

        // Hard-subtitled sources ship one MP4 per episode: the subtitles are
        // part of the video, so there is nothing to proxy or track. If a
        // requested burned-in MP4 turns out to be dead/blocked, fall back to
        // the Standard stream instead of showing a false "unavailable" screen.
        if (($stream['kind'] ?? 'hls') === 'mp4') {
            $chosenSource = null;
            $verifiedUrls = [];
            $failedUrls = [];

            // Pre-verify up to 4 uncached MP4 quality candidates in ONE parallel wave
            // instead of sequential HEAD + GET round trips per resolution.
            if (! app()->runningUnitTests()) {
                $batchToProbe = [];
                foreach (array_slice((array) ($stream['sources'] ?? []), 0, 4) as $candidateSource) {
                    $candUrl = trim((string) ($candidateSource['url'] ?? ''));
                    if ($candUrl === '') {
                        continue;
                    }
                    $candReferer = array_key_exists('referer', $candidateSource)
                        ? $candidateSource['referer']
                        : ($stream['referer'] ?? null);
                    $sig = md5($candUrl . '|' . ($candReferer ?? ''));
                    if (isset($verifiedUrls[$sig]) || isset($failedUrls[$sig]) || isset($batchToProbe[$sig])) {
                        continue;
                    }
                    if (Cache::get('anime_mp4_ok_' . $sig)) {
                        $verifiedUrls[$sig] = true;
                        continue;
                    }
                    if (Cache::get('anime_mp4_bad_' . $sig)) {
                        $failedUrls[$sig] = true;
                        continue;
                    }
                    $batchToProbe[$sig] = ['url' => $candUrl, 'referer' => $candReferer];
                }
                if (! empty($batchToProbe)) {
                    foreach ($this->proxyService->mp4ReachableBatch($batchToProbe) as $sig => $ok) {
                        if ($ok) {
                            Cache::put('anime_mp4_ok_' . $sig, 1, 3600);
                            $verifiedUrls[$sig] = true;
                        } else {
                            Cache::put('anime_mp4_bad_' . $sig, 1, 600);
                            $failedUrls[$sig] = true;
                        }
                    }
                }
            }

            $checkMp4 = function (string $candUrl, ?string $candReferer) use (&$verifiedUrls, &$failedUrls): bool {
                $sig = md5($candUrl . '|' . ($candReferer ?? ''));
                if (isset($verifiedUrls[$sig])) {
                    return true;
                }
                if (isset($failedUrls[$sig])) {
                    return false;
                }
                if (app()->runningUnitTests()) {
                    $verifiedUrls[$sig] = true;

                    return true;
                }
                $okKey = 'anime_mp4_ok_' . $sig;
                $badKey = 'anime_mp4_bad_' . $sig;
                if (Cache::get($okKey)) {
                    $verifiedUrls[$sig] = true;

                    return true;
                }
                if (Cache::get($badKey)) {
                    $failedUrls[$sig] = true;

                    return false;
                }
                if ($this->mp4Reachable($candUrl, $candReferer)) {
                    Cache::put($okKey, 1, 3600);
                    $verifiedUrls[$sig] = true;

                    return true;
                }
                Cache::put($badKey, 1, 600);
                $failedUrls[$sig] = true;

                return false;
            };

            foreach (($stream['sources'] ?? []) as $candidateSource) {
                $candidateUrl = trim((string) ($candidateSource['url'] ?? ''));
                if ($candidateUrl === '') {
                    continue;
                }
                $candidateReferer = array_key_exists('referer', $candidateSource)
                    ? $candidateSource['referer']
                    : ($stream['referer'] ?? null);
                if ($checkMp4($candidateUrl, $candidateReferer)) {
                    $chosenSource = $candidateSource;
                    $chosenSource['url'] = $candidateUrl;
                    $chosenSource['referer'] = $candidateReferer;
                    break;
                }
            }

            if ($chosenSource === null) {
                // If the user requested a burned-in mode (e.g. server=id) and
                // its MP4 CDN is dead/blocked, transparently fall back to the
                // Standard HLS/embed chain instead of claiming the episode is
                // unavailable everywhere.
                $fallbackStream = null;
                if ($server !== null) {
                    try {
                        $candidateFallback = $this->streamProvider->getStream(
                            $episodeId,
                            null,
                            $numericId ?: null,
                            $episodeNumber ?: null
                        );
                        if (is_array($candidateFallback)
                            && ! empty($candidateFallback['sources'])
                            && ($candidateFallback['kind'] ?? 'hls') !== 'mp4') {
                            $candidateFallback['hardsub_fallback'] = $stream['hard_sub_lang']
                                ?? ($server === 'id' ? 'id' : 'en');
                            $fallbackStream = $candidateFallback;
                        }
                    } catch (\Throwable $e) {
                        Log::warning("streamJson burned-in fallback failed for {$episodeId}: " . $e->getMessage());
                    }
                }

                if ($fallbackStream !== null) {
                    $stream = $fallbackStream;
                    $server = null;
                } else {
                    if (empty($stream['sources'][0]['url'])) {
                        return response()->json([
                            'error' => 'This episode is not available on any provider yet.',
                            'unavailable' => true,
                            'reason' => 'no_stream',
                        ], 404)->header('Cache-Control', 'no-store');
                    }
                    $this->markUnavailableWhenNoEpisodes($id);

                    return response()->json([
                        'error' => 'This episode is not available on any provider yet.',
                        'unavailable' => true,
                        'reason' => 'dead_mp4',
                    ], 404)->header('Cache-Control', 'no-store');
                }
            } else {
                $url = (string) $chosenSource['url'];
                $sourceReferer = $chosenSource['referer'] ?? null;

                if ($numericId > 0) {
                    $this->animeService->markAvailable($numericId);
                }

                $wrapMp4Url = function (string $fileUrl, ?string $referer) use ($stream): string {
                    $host = strtolower((string) parse_url($fileUrl, PHP_URL_HOST));
                    $isGoogleVideo = str_ends_with($host, 'googlevideo.com');
                    // Pixeldrain serves direct 206 Partial Content with ACAO: * and
                    // blocks Cloudflare Worker egress IPs, so keep it direct here and
                    // expose a signed local /anime/proxy/file fallbackUrl below.
                    $needsFileProxy = ! empty($stream['proxy_file'])
                        || ($referer !== null && $referer !== '' && ! $isGoogleVideo)
                        || str_ends_with($host, 'animeheaven.me')
                        || str_ends_with($host, 'berkasdrive.com')
                        || str_ends_with($host, 'komari.my.id')
                        || str_ends_with($host, 'yourupload.com')
                        || str_ends_with($host, 'vidcache.net')
                        || str_ends_with($host, 'krakenfiles.com')
                        || str_ends_with($host, 'mp4upload.com');
                    if (! $needsFileProxy) {
                        return $fileUrl;
                    }
                    $entry = ['url' => $fileUrl, 'referer' => $referer];
                    Cache::put('anime_file_' . md5($fileUrl), $entry, 21600);

                    // Uses the external Cloudflare Worker when MEDIA_PROXY_URL is set,
                    // otherwise falls back to the local stateless signed proxy route.
                    return $this->proxyService->fileProxyUrl(
                        $entry['url'],
                        $entry['referer'],
                        md5($fileUrl)
                    );
                };

                $fallbackMp4Url = function (string $fileUrl, ?string $referer, string $primaryUrl): ?string {
                    $local = $this->proxyService->localFileProxyUrl($fileUrl, $referer, md5($fileUrl));
                    if ($primaryUrl === $local) {
                        return null;
                    }
                    Cache::put('anime_file_' . md5($fileUrl), ['url' => $fileUrl, 'referer' => $referer], 21600);

                    return $local;
                };

                $playbackUrl = $wrapMp4Url($url, $sourceReferer);
                $playbackFallbackUrl = $fallbackMp4Url($url, $sourceReferer, $playbackUrl);
                $chosenQuality = trim((string) ($chosenSource['quality'] ?? 'auto')) ?: 'auto';

                // Expose only verified playable MP4 quality variants (deduplicated
                // per resolution, highest first) within a tight probe budget so
                // dead/403 resolutions are never shown in the quality picker.
                $qualityMap = [];
                $chosenKey = strtolower($chosenQuality);
                $qualityMap[$chosenKey] = [
                    'quality' => $chosenQuality,
                    'url' => $playbackUrl,
                    'fallbackUrl' => $playbackFallbackUrl,
                ];
                $probeDeadline = microtime(true) + 4.0;
                foreach (($stream['sources'] ?? []) as $candidateSource) {
                    $candUrl = trim((string) ($candidateSource['url'] ?? ''));
                    if ($candUrl === '') {
                        continue;
                    }
                    $candQuality = trim((string) ($candidateSource['quality'] ?? 'auto')) ?: 'auto';
                    $candKey = strtolower($candQuality);
                    if (isset($qualityMap[$candKey])) {
                        continue;
                    }
                    $candReferer = array_key_exists('referer', $candidateSource)
                        ? $candidateSource['referer']
                        : ($stream['referer'] ?? null);
                    $sig = md5($candUrl . '|' . ($candReferer ?? ''));
                    if (isset($failedUrls[$sig])) {
                        continue;
                    }
                    if (! isset($verifiedUrls[$sig])) {
                        if (microtime(true) >= $probeDeadline) {
                            continue;
                        }
                        if (! $checkMp4($candUrl, $candReferer)) {
                            continue;
                        }
                    }
                    $candPlaybackUrl = $wrapMp4Url($candUrl, $candReferer);
                    $qualityMap[$candKey] = [
                        'quality' => $candQuality,
                        'url' => $candPlaybackUrl,
                        'fallbackUrl' => $fallbackMp4Url($candUrl, $candReferer, $candPlaybackUrl),
                    ];
                }
                $mp4Qualities = array_values($qualityMap);
                usort($mp4Qualities, static function (array $a, array $b): int {
                    preg_match('/(\d{3,4})/', (string) $a['quality'], $ma);
                    preg_match('/(\d{3,4})/', (string) $b['quality'], $mb);

                    return ((int) ($mb[1] ?? 0)) <=> ((int) ($ma[1] ?? 0));
                });

                return response()->json([
                    'source' => [
                        'url' => $playbackUrl,
                        'fallbackUrl' => $playbackFallbackUrl,
                        'quality' => $chosenQuality,
                        'type' => 'mp4',
                    ],
                    'qualities' => $mp4Qualities,
                    'subtitles' => [],
                    'servers' => $this->streamProvider->servers(),
                    'modes' => $this->streamProvider->modes(),
                    'activeServer' => $stream['provider'] ?? $server,
                    'provider' => $stream['provider'] ?? null,
                    // The player hides the subtitle/offset controls for these:
                    // the text is already in the frames and cannot be changed.
                    'hardSub' => true,
                    'hardSubLang' => $stream['hard_sub_lang'] ?? null,
                    'hardsubFallback' => $stream['hardsub_fallback'] ?? null,
                    'audioFallback' => $stream['audio_fallback'] ?? null,
                    'intro' => $stream['intro'] ?? null,
                    'outro' => $stream['outro'] ?? null,
                ])->header('Cache-Control', 'public, max-age=300, s-maxage=600, stale-while-revalidate=600');
            }
        }

        // Embed sources (Megaplay/VidWish) are rendered in an iframe by the
        // player with a warning banner about third-party pop-ups/redirects.
        if (($stream['kind'] ?? 'hls') === 'embed') {
            if ($numericId > 0) {
                $this->animeService->markAvailable($numericId);
            }
            return $this->embedResponse($stream, $server);
        }

        // HLS: a provider returning a URL does not prove the CDN serves it.
        // Verify the playlist once per hour; a dead manifest falls back to the
        // embed page if the resolver listed one. Also pre-warm the playlist
        // proxy cache with the verified manifest body to avoid a duplicate fetch.
        $vKey = 'anime_verified_' . md5($episodeId . '|' . ($stream['provider'] ?? $server ?? 'default'));
        if (!Cache::get($vKey)) {
            $check = $this->fetchRemote($stream['sources'][0]['url'], $stream['referer'] ?? null, 6);
            if ($check === null || !str_contains($check, '#EXTM3U')) {
                if (!empty($stream['embed'])) {
                    if ($numericId > 0) {
                $this->animeService->markAvailable($numericId);
            }
                    return $this->embedResponse($stream, $server);
                }
                $this->markUnavailableWhenNoEpisodes($id);
                return response()->json([
                    'error' => 'This episode is not available on any provider yet.',
                    'unavailable' => true,
                    'reason' => 'dead_manifest',
                ], 404)->header('Cache-Control', 'no-store');
            }
            Cache::put($vKey, 1, 3600);
            $plKey = 'anime_playlist_' . md5($stream['sources'][0]['url'] . '|' . ($stream['referer'] ?? ''));
            Cache::put($plKey, $check, 60);
        }

        $this->animeService->markAvailable((int) preg_replace('/[^0-9]/', '', $id));

        // Server-side proxy registry: the browser only ever receives OUR
        // URLs; the proxy will only fetch URLs stored here, never arbitrary
        // user-supplied ones.
        $stream['subtitles'] = array_values(array_filter(
            $stream['subtitles'] ?? [],
            function ($sub) {
                $url = strtolower((string) ($sub['url'] ?? ''));
                $label = strtolower((string) ($sub['label'] ?? ''));
                $lang = strtolower((string) ($sub['lang'] ?? ''));
                return !str_contains($url, 'thumbnail')
                    && !str_contains($url, 'sprite')
                    && !str_contains($url, 'thumbs.vtt')
                    && !str_contains($url, 'storyboard')
                    && !str_contains($label, 'thumbnail')
                    && !str_contains($label, 'sprite')
                    && !str_contains($label, 'storyboard')
                    && !str_contains($lang, 'thumbnail')
                    && !str_contains($lang, 'sprite');
            }
        ));

        // Attach a free human-translated Indonesian soft-subtitle track from
        // OpenSubtitles (Stremio v3) whenever the streaming provider didn't
        // already ship a native Indonesian track.
        $hasNativeIndonesian = false;
        foreach ($stream['subtitles'] as $sub) {
            $lbl = strtolower((string) ($sub['label'] ?? ''));
            $lng = strtolower((string) ($sub['lang'] ?? ''));
            if ($lng === 'id' || $lng === 'ind' || str_contains($lbl, 'indonesia')) {
                $hasNativeIndonesian = true;
                break;
            }
        }
        if (! $hasNativeIndonesian && empty($stream['hard_sub_lang']) && ! app()->runningUnitTests() && $numericId > 0 && $episodeNumber >= 1) {
            try {
                $crossIds = $this->extraSources->ids($numericId);
                $imdbId = (string) ($crossIds['imdbId'] ?? '');
                if ($imdbId !== '') {
                    $cachedTitles = Cache::get("anime_titles_{$numericId}");
                    $titleParam = trim((string) $request->query('title', ''));
                    if (is_array($cachedTitles) && ! empty($cachedTitles)) {
                        $titles = $cachedTitles;
                    } elseif ($titleParam !== '') {
                        $titles = [$titleParam];
                    } else {
                        $titles = [];
                    }
                    $expectedEps = (int) Cache::get("anime_ep_count_{$numericId}", 0);
                    $idTrack = $this->openSubtitles->indonesianTrackFor(
                        $imdbId,
                        $episodeNumber,
                        $titles,
                        $expectedEps === 1
                    );
                    if ($idTrack !== null) {
                        $stream['subtitles'][] = $idTrack;
                    }
                }
            } catch (\Throwable $e) {
                Log::debug('OpenSubtitles ID lookup skipped: ' . $e->getMessage());
            }
        }

        $proxyKey = md5($episodeId . '|' . ($stream['provider'] ?? $server ?? 'default'));
        $subtitleUrls = array_map(fn ($s) => $s['url'], $stream['subtitles']);
        Cache::put('anime_proxy_' . $proxyKey, [
            'playlist' => $stream['sources'][0]['url'],
            'referer' => $stream['referer'],
            'subtitles' => $subtitleUrls,
        ], 21600);

        $subtitles = [];
        foreach ($stream['subtitles'] as $i => $sub) {
            $subtitles[] = [
                'lang' => $sub['lang'],
                'label' => $sub['label'],
                'url' => $this->proxyService->subtitleProxyUrl(
                    $sub['url'],
                    $stream['referer'] ?? null,
                    $proxyKey,
                    $i
                ),
            ];
        }

        // English is always the default. Most providers ship an English
        // track, but when a title only has Arabic/Thai/Italian/... the
        // player must not silently show those: add an "English (Auto)"
        // track translated from the best available source instead.
        //
        // Labels alone are not enough: anikoto tags every track "en" while
        // the first one is Simplified Chinese. Verify the cue text of each
        // "English"-labelled track and drop the ones that are actually a
        // different language, so they can never be picked by default.
        $englishLabelIndexes = [];
        $englishForcedIndexes = [];
        foreach ($stream['subtitles'] as $i => $sub) {
            if ($this->subtitleLanguageFromLabel($sub['label'] ?? null) === 'en') {
                if ($this->isForcedOrSignsSubtitle((string) ($sub['label'] ?? ''))) {
                    $englishForcedIndexes[] = $i;
                } else {
                    $englishLabelIndexes[] = $i;
                }
            }
        }

        $hasEnglish = false;
        if (app()->runningUnitTests()) {
            // Tests mock the provider; do not hit real CDNs from phpunit.
            // Forced/Signs-only tracks do not count as a full English track.
            $hasEnglish = !empty($englishLabelIndexes);
        } else {
            $probeIndexes = array_slice($englishLabelIndexes, 0, 3);
            $probeUrls = array_map(fn ($idx) => (string) $stream['subtitles'][$idx]['url'], $probeIndexes);
            $detectedMap = ! empty($probeUrls) ? $this->subtitleLanguageDetector->detectMany($probeUrls) : [];
            foreach ($probeIndexes as $i) {
                $detected = $detectedMap[$stream['subtitles'][$i]['url']] ?? null;
                if ($detected === 'sprite') {
                    unset($subtitles[$i]);
                    continue;
                }
                if ($detected === null || $detected === 'en') {
                    $hasEnglish = true;
                    break;
                }
                // The label lies (Chinese/Arabic/... content): remove it so
                // the default selection cannot land on it.
                unset($subtitles[$i]);
            }
            $subtitles = array_values($subtitles);
        }

        if (!$hasEnglish && !empty($stream['subtitles'])) {
            $sourceIdx = $this->pickTranslationSource($stream['subtitles']);
            if ($sourceIdx !== null) {
                $autoToken = $this->signProxyPayload([
                    'u' => $stream['subtitles'][$sourceIdx]['url'],
                    'r' => $stream['referer'] ?? null,
                ]);
                $subtitles[] = [
                    'lang' => 'en',
                    'label' => 'English (Auto)',
                    'url' => route('anime.subtitle.en-auto', ['k' => $proxyKey, 'idx' => $sourceIdx, 't' => $autoToken]),
                ];
            }
        }

        // Order subtitles so full dialogue English always appears ahead of
        // SDH/CC, Auto, and Forced/Signs tracks.
        $subtitles = $this->sortSubtitlesForPlayer($subtitles);

        // Only expose real provider-supplied Indonesian subtitle tracks (no synthetic
        // "Indonesian (Auto)" option that frequently fails/shows blank cues when
        // upstream translation is rate-limited). Viewers can still pick native
        // Indonesian tracks when available or switch to "Burned-in · ID" mode.

        return response()->json([
            'source' => [
                'url' => $this->proxyService->playlistProxyUrl(
                    $stream['sources'][0]['url'],
                    $stream['referer'] ?? null,
                    $proxyKey
                ),
                'quality' => $stream['sources'][0]['quality'] ?? 'auto',
                'type' => 'hls',
            ],
            'subtitles' => $subtitles,
            'servers' => $this->streamProvider->servers(),
            'modes' => $this->streamProvider->modes(),
            'activeServer' => $stream['provider'] ?? $server,
            'provider' => $stream['provider'] ?? null,
            'hardSub' => ! empty($stream['hard_sub_lang']),
            'hardSubLang' => $stream['hard_sub_lang'] ?? null,
            'hardsubFallback' => $stream['hardsub_fallback'] ?? null,
            'hardsubDebug' => config('app.debug') ? ($stream['hardsub_debug'] ?? null) : null,
            'audioFallback' => $stream['audio_fallback'] ?? null,
            'intro' => $stream['intro'],
            'outro' => $stream['outro'],
        ])->header('Cache-Control', ! empty($stream['hardsub_fallback']) ? 'no-store' : 'public, max-age=300, s-maxage=600, stale-while-revalidate=600');
    }

    /**
     * Only flag a title as globally unplayable when it has at most one
     * episode (a film / single-episode special). A single broken episode of
     * a long series must never hide the whole series from the catalogue.
     */
    protected function markUnavailableWhenNoEpisodes(string $id): void
    {
        $anime = $this->animeService->getDetail($id);
        if (!$anime) {
            return;
        }
        $count = (int) ($anime['episodes'] ?? 0);
        if ($count <= 1 || ($anime['format'] ?? '') === 'MOVIE') {
            $this->animeService->markUnavailable((int) ($anime['anilistId'] ?? 0));
        }
    }

    /**
     * JSON payload for an embed-only source. The player mounts the URL in a
     * sandboxed iframe; no proxying or subtitle injection is possible there.
     */
    protected function embedResponse(array $stream, ?string $server): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'source' => [
                'url' => $stream['embed'] ?? $stream['sources'][0]['url'],
                'type' => 'embed',
            ],
            'subtitles' => [],
            'servers' => $this->streamProvider->servers(),
            'modes' => $this->streamProvider->modes(),
            'activeServer' => $stream['provider'] ?? $server,
            'provider' => $stream['provider'] ?? null,
            // Samehadaku mirrors are hard-subtitled too, so the player keeps
            // the subtitle/offset controls out of the way when that is the
            // only copy left.
            'hardSub' => ! empty($stream['hard_sub']),
            'hardSubLang' => $stream['hard_sub_lang'] ?? null,
            'hardsubFallback' => $stream['hardsub_fallback'] ?? null,
            'hardsubDebug' => config('app.debug') ? ($stream['hardsub_debug'] ?? null) : null,
            'audioFallback' => $stream['audio_fallback'] ?? null,
            'intro' => $stream['intro'],
            'outro' => $stream['outro'],
        ])->header('Cache-Control', ! empty($stream['hardsub_fallback']) ? 'no-store' : 'public, max-age=300, s-maxage=600, stale-while-revalidate=600');
    }

    /**
     * Opening/ending skip times for the player, resolved through AniSkip
     * (MyAnimeList id based). Cached for six hours per title+episode so the
     * player can ask on every load without hitting the third party.
     */
    public function skipTimesJson(string $id, Request $request): \Illuminate\Http\JsonResponse
    {
        $episode = max(1, (int) $request->query('n', 1));
        $anime = $this->animeService->getDetail($id);
        $malId = $anime['malId'] ?? null;

        // AniList sometimes ships an entry without idMal (newly added
        // seasons, regional re-releases). Ask the resolver's /map endpoint
        // before giving up on skip times.
        if (! $malId) {
            $anilistId = (int) ($anime['anilistId'] ?? preg_replace('/[^0-9]/', '', $id));
            $malId = $this->extraSources->ids($anilistId)['malId'] ?? null;
        }

        if (!$malId) {
            return response()->json(['intro' => null, 'outro' => null]);
        }

        $skip = $this->aniSkipService->getSkipTimes((int) $malId, $episode);

        return response()->json($skip)
            ->header('Cache-Control', 'public, max-age=21600');
    }

    /**
     * Playback modes actually available for this anime + episode.
     * Loaded asynchronously by the watch page so unavailable Burned-in options
     * are never shown in the Mode dropdown.
     */
    public function modesJson(string $id, Request $request): \Illuminate\Http\JsonResponse
    {
        $anime = $this->animeService->getDetail($id);
        if (! $anime) {
            return response()->json(['modes' => []], 404);
        }

        $episode = max(1, (int) $request->query('n', 1));
        $modes = $this->streamProvider->availableModes($anime, $episode);
        $totalModes = count($this->streamProvider->modes());

        $cacheControl = ($totalModes > 1 && count($modes) >= $totalModes)
            ? 'public, max-age=300, s-maxage=1800, stale-while-revalidate=3600'
            : 'public, max-age=60, s-maxage=120';

        return response()->json(['modes' => $modes])
            ->header('Cache-Control', $cacheControl);
    }

    /** Build an HMAC-signed, URL-safe token with expiry so proxy URLs work across stateless Vercel lambdas. */
    protected function signProxyPayload(array $payload): string
    {
        return $this->proxyService->signPayload($payload);
    }

    /** Verify an HMAC-signed proxy token; returns null if missing, tampered, or expired. */
    protected function verifyProxyPayload(string $token): ?array
    {
        return $this->proxyService->verifyPayload($token);
    }

    /** Playlist proxy: rewrites nested playlists and segments with stateless signed URLs. */
    public function playlistProxy(Request $request): Response
    {
        $tokenData = $this->verifyProxyPayload((string) $request->query('t', ''));
        if ($tokenData && !empty($tokenData['u'])) {
            $entry = [
                'playlist' => (string) $tokenData['u'],
                'referer' => $tokenData['r'] ?? null,
            ];
        } else {
            $key = (string) $request->query('k', '');
            $entry = Cache::get('anime_proxy_' . $key);
        }
        if (!$entry || empty($entry['playlist'])) {
            abort(404, 'Stream session not found or expired. Reload the page.');
        }

        // VOD playlists are static; a 60s server-side cache makes quality
        // switches and first loads skip a redundant CDN round trip.
        $plKey = 'anime_playlist_' . md5($entry['playlist'] . '|' . ($entry['referer'] ?? ''));
        $content = Cache::get($plKey);
        if (!is_string($content)) {
            $content = $this->fetchRemote($entry['playlist'], $entry['referer'] ?? null);
            if ($content === null || !str_contains($content, '#EXTM3U')) {
                return response('Unable to fetch the playlist from the source.', 502)
                    ->header('Access-Control-Allow-Origin', '*')
                    ->header('Cache-Control', 'no-store');
            }
            Cache::put($plKey, $content, 60);
        }

        $rewritten = $this->proxyService->rewritePlaylist(
            $content,
            $entry['playlist'],
            $entry['referer'] ?? null
        );

        return response($rewritten)
            ->header('Content-Type', 'application/vnd.apple.mpegurl')
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cache-Control', 'public, max-age=60, s-maxage=60');
    }

    /**
     * Segment/key proxy. Required for playback: the video CDN sends
     * Access-Control-Allow-Origin locked to its own site, so a browser
     * (unlike curl) is CORS-blocked from fetching segments directly.
     * Stateless HMAC-signed tokens ensure requests succeed across any
     * Vercel serverless container without relying on local /tmp cache.
     */
    public function segmentProxy(Request $request): Response
    {
        $tokenData = $this->verifyProxyPayload((string) $request->query('t', ''));
        if ($tokenData && !empty($tokenData['u'])) {
            $entry = [
                'url' => (string) $tokenData['u'],
                'referer' => $tokenData['r'] ?? null,
            ];
        } else {
            $key = (string) $request->query('k', '');
            $entry = Cache::get('anime_segment_' . $key);
        }
        if (!$entry || empty($entry['url'])) {
            abort(404, 'Segment not found or expired. Reload the page.');
        }

        $content = $this->fetchRemote($entry['url'], $entry['referer'] ?? null);
        if ($content === null) {
            abort(502, 'Unable to fetch the segment from the source.');
        }

        $ext = strtolower(pathinfo((string) parse_url($entry['url'], PHP_URL_PATH), PATHINFO_EXTENSION));
        $type = $ext === 'ts' ? 'video/mp2t' : 'application/octet-stream';

        // Never mutate segment bytes based on file extension: anime CDNs
        // (e.g. nekotube.cc) disguise MPEG-TS video chunks as .txt, .js, .css,
        // or image files, so running text/SRT conversion here corrupts playback.

        return response($content)
            ->header('Content-Type', $type)
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cache-Control', 'public, max-age=86400, s-maxage=86400, stale-while-revalidate=604800')
            ->header('CDN-Cache-Control', 'public, max-age=86400, stale-while-revalidate=604800');
    }

    /**
     * Range-capable proxy for a burned-in MP4.
     *
     * AnimeHeaven's file CDN answers 403 to a browser's cross-site media
     * request (it inspects Sec-Fetch-Site), so the file looks dead in the
     * player while a plain server-side fetch works. Only URLs registered by
     * streamJson() are served, never arbitrary user input.
     */
    public function fileProxy(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $tokenData = $this->verifyProxyPayload((string) $request->query('t', ''));
        if ($tokenData && ! empty($tokenData['u'])) {
            $entry = [
                'url' => (string) $tokenData['u'],
                'referer' => $tokenData['r'] ?? null,
            ];
        } else {
            $key = (string) $request->query('k', '');
            $entry = Cache::get('anime_file_' . $key);
        }
        if (! is_array($entry) || empty($entry['url'])) {
            abort(404, 'File session not found or expired. Reload the page.');
        }

        [$total, $ranges] = $this->proxyService->probeFile($entry);

        [$start, $end, $status] = $this->proxyService->fileBounds((string) $request->header('Range', ''), $total);
        if ($start === null) {
            abort(416, 'Requested range not satisfiable.');
        }
        if (! $ranges) {
            [$start, $end, $status] = [0, max(0, $total - 1), 200];
        } elseif ($status === 206 && $end - $start + 1 > AnimeProxyService::FILE_CHUNK) {
            $end = $start + AnimeProxyService::FILE_CHUNK - 1;
        }

        $length = $total > 0 ? $end - $start + 1 : null;
        $rangeHeader = $status === 206 ? "bytes={$start}-{$end}" : null;

        $headers = [
            'Content-Type' => 'video/mp4',
            'Accept-Ranges' => $ranges ? 'bytes' : 'none',
            'Cache-Control' => 'private, max-age=0, no-store',
        ];
        if ($length !== null) {
            $headers['Content-Length'] = (string) $length;
        }
        if ($status === 206 && $length !== null) {
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$total}";
        }

        return response()->stream(
            fn () => $this->proxyService->streamFile($entry, $rangeHeader),
            $status,
            $headers
        );
    }

    /** Subtitle proxy (same-origin VTT for the player track elements). */
    public function subtitleProxy(Request $request): Response
    {
        $tokenData = $this->verifyProxyPayload((string) $request->query('t', ''));
        if ($tokenData && !empty($tokenData['u'])) {
            $url = (string) $tokenData['u'];
            $referer = $tokenData['r'] ?? null;
        } else {
            $key = (string) $request->query('k', '');
            $idx = (int) $request->query('idx', -1);
            $entry = Cache::get('anime_proxy_' . $key);
            $url = $entry['subtitles'][$idx] ?? null;
            $referer = $entry['referer'] ?? null;
        }
        if (!$url) {
            abort(404, 'Subtitle not found.');
        }

        $content = $this->fetchRemote($url, $referer);
        if ($content === null) {
            abort(502, 'Unable to fetch the subtitle.');
        }

        // Never serve WebVTT thumbnail/sprite tracks (e.g. thumbnails/sprite_0.webp#xywh=...) as subtitles.
        if (str_contains($content, '#xywh=') || str_contains($content, 'thumbnails/sprite')) {
            return response("WEBVTT\n\n")
                ->header('Content-Type', 'text/vtt; charset=utf-8')
                ->header('Cache-Control', 'public, max-age=3600, s-maxage=86400');
        }

        // Convert SRT tracks (e.g. OpenSubtitles) into WebVTT automatically.
        $content = OpenSubtitlesSource::srtToVtt($content);

        return response($content)
            ->header('Content-Type', 'text/vtt; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=3600, s-maxage=86400');
    }

    /** Indonesian subtitle generated from the English track (cached 30 days). */
    public function translatedSubtitle(Request $request): Response
    {
        $englishUrl = null;
        $tokenData = $this->verifyProxyPayload((string) $request->query('t', ''));
        if ($tokenData && !empty($tokenData['u'])) {
            $englishUrl = (string) $tokenData['u'];
        } else {
            $episodeId = (string) $request->query('ep', '');
            if ($episodeId === '') {
                abort(400, 'Invalid episode');
            }
            $stream = $this->streamProvider->getStream($episodeId);
            foreach (($stream['subtitles'] ?? []) as $sub) {
                $langLower = strtolower($sub['lang']);
                if (str_starts_with($langLower, 'english') || $langLower === 'en') {
                    $englishUrl = $sub['url'];
                    break;
                }
            }
        }
        if (!$englishUrl) {
            abort(404, 'No English subtitle is available to translate.');
        }

        $vtt = $this->subtitleTranslator->indonesianVtt($englishUrl);
        if ($vtt === null) {
            abort(404, 'The Indonesian subtitle could not be generated. Use the English subtitle.');
        }

        return response($vtt)
            ->header('Content-Type', 'text/vtt; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=86400, s-maxage=604800');
    }

    /**
     * English subtitle generated from the best available track when the
     * provider ships no English subtitle at all (cached 30 days). The
     * player's default selection points at this track, so titles without
     * English never fall back to Arabic/Thai/Indonesian.
     */
    public function autoEnglishSubtitle(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $tokenData = $this->verifyProxyPayload((string) $request->query('t', ''));
        if ($tokenData && !empty($tokenData['u'])) {
            $url = (string) $tokenData['u'];
        } else {
            $key = (string) $request->query('k', '');
            $idx = (int) $request->query('idx', -1);
            $entry = Cache::get('anime_proxy_' . $key);
            $url = $entry['subtitles'][$idx] ?? null;
        }
        if (!$url) {
            abort(404, 'Subtitle not found.');
        }

        $vtt = $this->subtitleTranslator->englishVtt($url);
        if ($vtt === null) {
            // Never serve the source track under the English label: that is
            // how Arabic/Chinese/Indonesian leaked back into the player.
            // An empty VTT keeps the timeline valid and simply shows no
            // cues until the translation succeeds on a later request.
            return response("WEBVTT\n\n")
                ->header('Content-Type', 'text/vtt; charset=utf-8')
                ->header('Cache-Control', 'no-store')
                ->header('X-Subtitle-Translation', 'failed');
        }

        return response($vtt)
            ->header('Content-Type', 'text/vtt; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=86400, s-maxage=604800');
    }

    /**
     * Language code from a human label ("Arabic" -> ar). Labels are far
     * more reliable than provider srclang tags, which are often all "en".
     */
    protected function subtitleLanguageFromLabel(?string $label): ?string
    {
        $l = strtolower(trim((string) $label));
        if ($l === '') {
            return null;
        }

        $map = [
            'english' => 'en', 'eng' => 'en', 'en' => 'en',
            'indonesian' => 'id', 'bahasa indonesia' => 'id', 'indonesia' => 'id', 'indo' => 'id', 'ind' => 'id', 'id' => 'id',
            'arabic' => 'ar', 'ara' => 'ar', 'ar' => 'ar',
            'chinese' => 'zh', 'mandarin' => 'zh', 'cantonese' => 'zh', 'zho' => 'zh', 'chi' => 'zh', 'zh' => 'zh',
            'japanese' => 'ja', 'jpn' => 'ja', 'jp' => 'ja', 'ja' => 'ja',
            'korean' => 'ko', 'kor' => 'ko', 'ko' => 'ko',
            'thai' => 'th', 'tha' => 'th', 'th' => 'th',
            'french' => 'fr', 'fra' => 'fr', 'fre' => 'fr', 'fr' => 'fr',
            'german' => 'de', 'deu' => 'de', 'ger' => 'de', 'de' => 'de',
            'italian' => 'it', 'ita' => 'it', 'it' => 'it',
            'portuguese' => 'pt', 'por' => 'pt', 'pt' => 'pt',
            'russian' => 'ru', 'rus' => 'ru', 'ru' => 'ru',
            'spanish' => 'es', 'spa' => 'es', 'es' => 'es',
            'vietnamese' => 'vi', 'vie' => 'vi', 'vi' => 'vi',
            'bengali' => 'bn', 'ben' => 'bn', 'bn' => 'bn',
            'persian' => 'fa', 'farsi' => 'fa', 'fas' => 'fa', 'fa' => 'fa',
            'turkish' => 'tr', 'tur' => 'tr', 'tr' => 'tr',
            'polish' => 'pl', 'pol' => 'pl', 'pl' => 'pl',
            'dutch' => 'nl', 'nld' => 'nl', 'dut' => 'nl', 'nl' => 'nl',
            'ukrainian' => 'uk', 'ukr' => 'uk', 'uk' => 'uk',
            'romanian' => 'ro', 'ron' => 'ro', 'rum' => 'ro', 'ro' => 'ro',
            'hungarian' => 'hu', 'hun' => 'hu', 'hu' => 'hu',
            'czech' => 'cs', 'ces' => 'cs', 'cze' => 'cs', 'cs' => 'cs',
            'greek' => 'el', 'ell' => 'el', 'gre' => 'el', 'el' => 'el',
            'hebrew' => 'he', 'heb' => 'he', 'he' => 'he',
            'swedish' => 'sv', 'swe' => 'sv', 'sv' => 'sv',
            'danish' => 'da', 'dan' => 'da', 'da' => 'da',
            'finnish' => 'fi', 'fin' => 'fi', 'fi' => 'fi',
            'norwegian' => 'no', 'nor' => 'no', 'no' => 'no',
            'malay' => 'ms', 'msa' => 'ms', 'may' => 'ms', 'ms' => 'ms',
            'filipino' => 'tl', 'tagalog' => 'tl', 'fil' => 'tl', 'tl' => 'tl',
            'hindi' => 'hi', 'hin' => 'hi', 'hi' => 'hi',
            'tamil' => 'ta', 'tam' => 'ta', 'ta' => 'ta',
            'telugu' => 'te', 'tel' => 'te', 'te' => 'te',
            'urdu' => 'ur', 'urd' => 'ur', 'ur' => 'ur',
        ];

        foreach ($map as $name => $code) {
            if ($l === $name || str_starts_with($l, $name . ' ') || str_starts_with($l, $name . '(') || str_starts_with($l, $name . '-') || str_starts_with($l, $name . '[')) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Detect forced / signs-only / songs-only subtitle tracks that contain
     * almost no spoken dialogue and should never win default selection over
     * a full dialogue track.
     */
    protected function isForcedOrSignsSubtitle(string $label): bool
    {
        return preg_match('/\b(forced|signs?\s*(?:&|and|\/)?\s*songs?|songs?\s*(?:&|and|\/)?\s*signs?|signs?\s*only|lyrics?|karaoke)\b/i', $label) === 1;
    }

    /**
     * Stable-sort subtitle tracks so Full English appears first, followed by
     * English SDH/CC, English (Auto), Indonesian, other full tracks, and
     * Forced/Signs-only tracks last.
     *
     * @param  array<int, array<string, mixed>>  $subtitles
     * @return array<int, array<string, mixed>>
     */
    protected function sortSubtitlesForPlayer(array $subtitles): array
    {
        $indexed = [];
        foreach (array_values($subtitles) as $idx => $sub) {
            $label = (string) ($sub['label'] ?? '');
            $code = $this->subtitleLanguageFromLabel($label);
            $isForced = $this->isForcedOrSignsSubtitle($label);
            $isAuto = preg_match('/\bauto\b/i', $label) === 1;
            $isSdh = preg_match('/\b(sdh|cc|closed\s*captions?|hearing\s*impaired)\b/i', $label) === 1;

            if ($code === 'en' && ! $isForced && ! $isAuto && ! $isSdh) {
                $rank = 0;
            } elseif ($code === 'en' && ! $isForced && ! $isAuto && $isSdh) {
                $rank = 1;
            } elseif ($code === 'en' && $isAuto && ! $isForced) {
                $rank = 2;
            } elseif ($code === 'id' && ! $isForced) {
                $rank = 3;
            } elseif (! $isForced) {
                $rank = 4;
            } else {
                $rank = 9;
            }

            $indexed[] = ['rank' => $rank, 'idx' => $idx, 'sub' => $sub];
        }

        usort($indexed, static function (array $a, array $b): int {
            return $a['rank'] <=> $b['rank'] ?: $a['idx'] <=> $b['idx'];
        });

        return array_map(static fn (array $row) => $row['sub'], $indexed);
    }

    /** Prefer the Indonesian track, otherwise the first labelled track. */
    protected function pickTranslationSource(array $rawSubtitles): ?int
    {
        $fallback = null;
        foreach ($rawSubtitles as $i => $sub) {
            $code = $this->subtitleLanguageFromLabel($sub['label'] ?? null);
            if ($code === 'id') {
                return $i;
            }
            if ($code !== null && $fallback === null) {
                $fallback = $i;
            }
        }

        return $fallback ?? (array_key_exists(0, $rawSubtitles) ? 0 : null);
    }

    protected function fileBounds(string $range, int $total): array
    {
        return $this->proxyService->fileBounds($range, $total);
    }

    protected function mp4Reachable(string $url, ?string $referer = null): bool
    {
        return $this->proxyService->mp4Reachable($url, $referer);
    }

    protected function fetchRemote(string $url, ?string $referer = null, int $timeout = 20): ?string
    {
        return $this->proxyService->fetchRemote($url, $referer, $timeout);
    }
}
