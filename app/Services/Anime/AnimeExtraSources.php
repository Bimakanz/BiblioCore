<?php

namespace App\Services\Anime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Secondary episode/stream sources used when the primary Anivexa resolver has
 * nothing playable (typical for a freshly airing cour, and for dub tracks the
 * Anivexa providers do not carry yet).
 *
 * Everything here is optional and fails soft: a dead instance or a changed
 * payload shape returns an empty list and the player keeps whatever Anivexa
 * produced. Bases come from HIAnime / Consumet / ARM env vars.
 */
class AnimeExtraSources
{
    protected ?string $hianime;

    protected ?string $consumet;

    protected ?string $arm;

    /** Anivexa base, used for the /map cross-id endpoint. */
    protected ?string $resolver;

    protected AnikotoSource $anikoto;

    /** Direct AllAnime GraphQL source (Sub & Dub). */
    protected AllAnimeSource $allAnime;

    /** Optional Kuhi Anime API companion resolver (opt-in via KUHI_API_URL). */
    protected KuhiSource $kuhi;

    /** Fast 1-call JSON HLS source keyed by AniList/MAL ID (Sub & Dub). */
    protected MegavidSource $megavid;

    /** Fast 1-call 360p/720p/1080p HLS source keyed by MAL ID (Sub & Dub). */
    protected ZokoAnimeSource $zokoAnime;

    /** English burned-in 1080p HLS library (Ani.pm, keyed by AniList ID). */
    protected AniPmSource $aniPm;

    /** English burned-in multi-quality (360p-1080p) MP4 library. */
    protected AnimeGGSource $animeGG;

    /** English hard-subtitled MP4 library. */
    protected AnimeHeavenSource $animeHeaven;

    /** Direct non-Cloudflare Indonesian 720p/480p/360p MP4 library. */
    protected NontonAnimeSource $nontonAnime;

    /** Fast Indonesian JSON API aggregator (Winbu 1080p/720p, Otakudesu 1080p/720p, Samehadaku, AnimeKompi, AnimeIndo). */
    protected SankavollereiSource $sankavollerei;

    /** Public Wajik Oploverz REST API (720p Filedon R2 MP4 + Blogger). */
    protected WajikOploverzSource $wajikOploverz;

    /** Fast Indonesian non-Cloudflare Blogger multi-quality MP4 library. */
    protected AnoBoySource $anoBoy;

    /** Indonesian hard-subtitled MP4 library (primary, ~3,000+ titles). */
    protected NimegamiSource $nimegami;

    /** Indonesian hard-subtitled MP4 library (non-Cloudflare mirror). */
    protected AnimasuSource $animasu;

    /** Indonesian hard-subtitled MP4 library (Playwright worker, optional). */
    protected KuramanimeSource $kuramanime;

    /** Indonesian hard-subtitled MP4 library (fallback). */
    protected SamehadakuSource $samehadaku;

    /** Indonesian hard-subtitled MP4 library (Oploverz, non-Cloudflare Blogger MP4). */
    protected OploverzSource $oploverz;

    /** Indonesian hard-subtitled MP4 library (Otakudesu, non-Cloudflare Desustream/Archive MP4). */
    protected OtakudesuSource $otakudesu;

    public function __construct(
        ?AnikotoSource $anikoto = null,
        ?AnimeHeavenSource $animeHeaven = null,
        ?SamehadakuSource $samehadaku = null,
        ?NimegamiSource $nimegami = null,
        ?KuramanimeSource $kuramanime = null,
        ?AnimasuSource $animasu = null,
        ?OploverzSource $oploverz = null,
        ?AllAnimeSource $allAnime = null,
        ?KuhiSource $kuhi = null,
        ?OtakudesuSource $otakudesu = null,
        ?MegavidSource $megavid = null,
        ?ZokoAnimeSource $zokoAnime = null,
        ?AnimeGGSource $animeGG = null,
        ?SankavollereiSource $sankavollerei = null,
        ?AnoBoySource $anoBoy = null,
        ?AniPmSource $aniPm = null,
        ?NontonAnimeSource $nontonAnime = null,
        ?WajikOploverzSource $wajikOploverz = null
    ) {
        // HiAnime shut down in 2026 and the old public wrapper now answers
        // 503 "Service Suspended". The code path stays available for a
        // self-hosted instance, but it is opt-in so a dead host never costs
        // a timeout on every playback fallback.
        $this->hianime = $this->normalise(env('HIANIME_API_URL'));
        $this->consumet = $this->normalise(env('CONSUMET_BASE_URL'));
        $this->arm = $this->normalise(env('ARM_API_URL', 'https://arm.haglund.dev'));
        $this->resolver = $this->normalise(env('ANIME_API_URL', 'https://api-eps-nine.vercel.app'));
        if ($this->resolver !== null && $this->isLocalHost($this->resolver)) {
            $this->resolver = 'https://api-eps-nine.vercel.app';
        }
        $this->anikoto = $anikoto ?? new AnikotoSource();
        $this->allAnime = $allAnime ?? new AllAnimeSource();
        $this->kuhi = $kuhi ?? new KuhiSource();
        $this->megavid = $megavid ?? new MegavidSource();
        $this->zokoAnime = $zokoAnime ?? new ZokoAnimeSource();
        $this->aniPm = $aniPm ?? new AniPmSource();
        $this->animeGG = $animeGG ?? new AnimeGGSource();
        $this->animeHeaven = $animeHeaven ?? new AnimeHeavenSource();
        $this->nontonAnime = $nontonAnime ?? new NontonAnimeSource();
        $this->sankavollerei = $sankavollerei ?? new SankavollereiSource();
        $this->wajikOploverz = $wajikOploverz ?? new WajikOploverzSource();
        $this->anoBoy = $anoBoy ?? new AnoBoySource();
        $this->nimegami = $nimegami ?? new NimegamiSource();
        $this->animasu = $animasu ?? new AnimasuSource();
        $this->kuramanime = $kuramanime ?? new KuramanimeSource();
        $this->samehadaku = $samehadaku ?? new SamehadakuSource();
        $this->oploverz = $oploverz ?? new OploverzSource();
        $this->otakudesu = $otakudesu ?? new OtakudesuSource();
    }

    protected function isLocalHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['127.0.0.1', 'localhost', '::1', '0.0.0.0'], true);
    }

    protected function normalise(?string $url): ?string
    {
        $url = trim((string) $url);

        return $url === '' ? null : rtrim($url, '/');
    }

    protected function get(string $url): ?array
    {
        try {
            $res = Http::timeout(3)->acceptJson()->get($url);
            $data = $res->ok() ? $res->json() : null;
        } catch (\Throwable $e) {
            Log::debug('anime extra source failed: ' . $e->getMessage(), ['url' => $url]);

            return null;
        }

        return is_array($data) ? $data : null;
    }

    /**
     * Cross-platform ids for an AniList title.
     *
     * Anivexa's /map endpoint answers with MAL, AniDB, Kitsu, TMDB and IMDb
     * in one call, so it is tried first; the ARM API remains as a fallback
     * for resolver builds that do not expose the route yet.
     */
    public function ids(int $anilistId): array
    {
        if ($anilistId <= 0) {
            return [];
        }

        return Cache::remember("anime_cross_ids_{$anilistId}", 2592000, function () use ($anilistId) {
            $ids = [];

            if ($this->resolver) {
                $data = $this->get($this->resolver.'/map/'.$anilistId);
                $map = $data['mappings'] ?? null;
                if (is_array($map)) {
                    foreach (['malId', 'aniId', 'anidbId', 'kitsuId', 'themoviedbId', 'imdbId'] as $field) {
                        if (! empty($map[$field])) {
                            $ids[$field] = $map[$field];
                        }
                    }
                }
            }

            if ($this->arm && empty($ids['malId'])) {
                $arm = $this->get($this->arm.'/api/v2/ids?source=anilist&id='.$anilistId);
                if (is_array($arm)) {
                    foreach ($arm as $field => $value) {
                        if (! isset($ids[$field]) && ! empty($value)) {
                            $ids[$field] = $value;
                        }
                    }
                }
            }

            return $ids;
        });
    }

    /**
     * Anikoto episodes (MegaPlay library) for one audio track. Episode ids
     * look like "ak|{seriesId}|{number}|{audio}" so the resolver routes the
     * playback request back here.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function anikotoEpisodes(array $anime, int $anilistId, string $audio): array
    {
        return $this->anikoto->episodesForAniList($anilistId, $audio, $anime);
    }

    /** Resolve an "ak|..." reference into a MegaPlay embed. */
    public function anikotoStream(string $reference): ?array
    {
        return $this->anikoto->streamFor($reference);
    }

    /**
     * English hard-subtitled episodes (MP4, subtitles burned in).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function animeHeavenEpisodes(array $anime, int $anilistId): array
    {
        return $this->animeHeaven->episodesForAniList($anilistId, $anime);
    }

    /** Resolve an "ah|..." reference into direct MP4 sources. */
    public function animeHeavenStream(string $reference): ?array
    {
        return $this->animeHeaven->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function animeHeavenStreamFor(array $anime, int $number): ?array
    {
        return $this->animeHeaven->streamForEpisode($anime, $number);
    }

    /**
     * AllAnime GraphQL episodes (Sub & Dub).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function allAnimeEpisodes(array $anime, string $audio = 'sub'): array
    {
        return $this->allAnime->episodesFor($anime, $audio);
    }

    /** Resolve an "aa|..." reference into direct HLS/MP4 sources. */
    public function allAnimeStream(string $reference): ?array
    {
        return $this->allAnime->streamFor($reference);
    }

    /**
     * Kuhi Anime API episodes (Sub & Dub, keyed by AniList ID).
     *
     * @return array<int, array<string, mixed>>
     */
    public function kuhiEpisodes(int $anilistId, string $audio = 'sub'): array
    {
        return $this->kuhi->episodesForAniList($anilistId, $audio);
    }

    /** Resolve a "kh|..." reference into HLS sources. */
    public function kuhiStream(string $reference): ?array
    {
        return $this->kuhi->streamFor($reference);
    }

    /**
     * Indonesian hard-subtitled episodes (Nimegami MP4 library).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function nimegamiEpisodes(array $anime): array
    {
        return $this->nimegami->episodesFor($anime);
    }

    /** Resolve an "ng|..." reference into direct MP4 sources. */
    public function nimegamiStream(string $reference): ?array
    {
        return $this->nimegami->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function nimegamiStreamFor(array $anime, int $number): ?array
    {
        return $this->nimegami->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian hard-subtitled episodes (Animasu MP4 library).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function animasuEpisodes(array $anime): array
    {
        return $this->animasu->episodesFor($anime);
    }

    /** Resolve an "am|..." reference into direct MP4 sources. */
    public function animasuStream(string $reference): ?array
    {
        return $this->animasu->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function animasuStreamFor(array $anime, int $number): ?array
    {
        return $this->animasu->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian hard-subtitled episodes (Kuramanime Playwright worker).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function kuramanimeEpisodes(array $anime): array
    {
        return $this->kuramanime->episodesFor($anime);
    }

    /** Resolve a "km|..." reference into direct MP4 sources. */
    public function kuramanimeStream(string $reference): ?array
    {
        return $this->kuramanime->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function kuramanimeStreamFor(array $anime, int $number): ?array
    {
        return $this->kuramanime->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian hard-subtitled episodes (MP4, subtitles burned in).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function samehadakuEpisodes(array $anime): array
    {
        return $this->samehadaku->episodesFor($anime);
    }

    /** Resolve an "sd|..." reference into direct MP4 sources. */
    public function samehadakuStream(string $reference): ?array
    {
        return $this->samehadaku->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function samehadakuStreamFor(array $anime, int $number): ?array
    {
        return $this->samehadaku->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian hard-subtitled episodes from Oploverz (MP4, subtitles burned in).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function oploverzEpisodes(array $anime): array
    {
        return $this->oploverz->episodesFor($anime);
    }

    /** Resolve an "op|..." reference into direct MP4 sources. */
    public function oploverzStream(string $reference): ?array
    {
        return $this->oploverz->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function oploverzStreamFor(array $anime, int $number): ?array
    {
        return $this->oploverz->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian hard-subtitled episodes from Otakudesu (MP4, subtitles burned in).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function otakudesuEpisodes(array $anime): array
    {
        return $this->otakudesu->episodesFor($anime);
    }

    /** Resolve an "od|..." reference into direct MP4 sources. */
    public function otakudesuStream(string $reference): ?array
    {
        return $this->otakudesu->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function otakudesuStreamFor(array $anime, int $number): ?array
    {
        return $this->otakudesu->streamForEpisode($anime, $number);
    }

    /**
     * Megavid 1-call JSON multi-quality HLS stream (keyed by AniList/MAL ID).
     *
     * @return array<string, mixed>|null
     */
    public function megavidStreamFor(int $anilistId, int $episodeNumber, string $audio = 'sub', ?int $malId = null): ?array
    {
        return $this->megavid->streamForEpisode($anilistId, $episodeNumber, $audio, $malId);
    }

    /**
     * ZokoAnime 1-call 360p/720p/1080p HLS stream (keyed by MAL ID).
     *
     * @return array<string, mixed>|null
     */
    public function zokoAnimeStreamFor(int $malId, int $episodeNumber, string $audio = 'sub'): ?array
    {
        return $this->zokoAnime->streamForEpisode($malId, $episodeNumber, $audio);
    }

    /**
     * English burned-in 1080p HLS episodes from Ani.pm (keyed by AniList ID).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function aniPmEpisodes(int $anilistId, array $anime = []): array
    {
        return $this->aniPm->episodesForAniList($anilistId, $anime);
    }

    /** Resolve an "ap|..." reference into 1080p burned-in EN HLS. */
    public function aniPmStream(string $reference): ?array
    {
        return $this->aniPm->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function aniPmStreamFor(int $anilistId, int $number, array $anime = []): ?array
    {
        return $this->aniPm->streamForEpisode($anilistId, $number, $anime);
    }

    /**
     * Indonesian burned-in 720p/480p/360p MP4 episodes from NontonAnime.id.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function nontonAnimeEpisodes(array $anime): array
    {
        return $this->nontonAnime->episodesFor($anime);
    }

    /** Resolve an "na|..." reference into direct MP4 sources. */
    public function nontonAnimeStream(string $reference): ?array
    {
        return $this->nontonAnime->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function nontonAnimeStreamFor(array $anime, int $number): ?array
    {
        return $this->nontonAnime->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian burned-in 720p Filedon MP4 episodes from Wajik Oploverz API.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function wajikOploverzEpisodes(array $anime): array
    {
        return $this->wajikOploverz->episodesFor($anime);
    }

    /** Resolve a "wo|..." reference into direct MP4 sources. */
    public function wajikOploverzStream(string $reference): ?array
    {
        return $this->wajikOploverz->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function wajikOploverzStreamFor(array $anime, int $number): ?array
    {
        return $this->wajikOploverz->streamForEpisode($anime, $number);
    }

    /**
     * English burned-in multi-quality (360p-1080p) episodes from AnimeGG.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function animeGGEpisodes(array $anime): array
    {
        return $this->animeGG->episodesFor($anime);
    }

    /** Resolve an "ag|..." reference into multi-quality MP4 sources. */
    public function animeGGStream(string $reference): ?array
    {
        return $this->animeGG->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function animeGGStreamFor(array $anime, int $number): ?array
    {
        return $this->animeGG->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian burned-in episodes from Sankavollerei API.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function sankavollereiEpisodes(array $anime): array
    {
        return $this->sankavollerei->episodesFor($anime);
    }

    /** Resolve a "sk|..." reference into direct MP4/HLS sources. */
    public function sankavollereiStream(string $reference): ?array
    {
        return $this->sankavollerei->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function sankavollereiStreamFor(array $anime, int $number): ?array
    {
        return $this->sankavollerei->streamForEpisode($anime, $number);
    }

    /**
     * Indonesian burned-in episodes from AnoBoy (360p/480p/720p Blogger MP4).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function anoBoyEpisodes(array $anime): array
    {
        return $this->anoBoy->episodesFor($anime);
    }

    /** Resolve an "ab|..." reference into multi-quality MP4 sources. */
    public function anoBoyStream(string $reference): ?array
    {
        return $this->anoBoy->streamFor($reference);
    }

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>|null
     */
    public function anoBoyStreamFor(array $anime, int $number): ?array
    {
        return $this->anoBoy->streamForEpisode($anime, $number);
    }

    /**
     * Last failure code per hardsub source (for diagnosing fallback misses).
     *
     * @return array<string, string|null>
     */
    public function hardsubErrors(): array
    {
        return array_filter([
            'ap' => $this->aniPm->lastError(),
            'ag' => $this->animeGG->lastError(),
            'na' => $this->nontonAnime->lastError(),
            'sk' => $this->sankavollerei->lastError(),
            'wo' => $this->wajikOploverz->lastError(),
            'ab' => $this->anoBoy->lastError(),
            'ng' => $this->nimegami->lastError(),
            'op' => $this->oploverz->lastError(),
            'od' => $this->otakudesu->lastError(),
            'am' => $this->animasu->lastError(),
            'sd' => $this->samehadaku->lastError(),
        ], fn ($v) => $v !== null);
    }

    /**
     * Remember every known title for a title, so playback can find a hardsub
     * copy later without the catalogue row being passed around again.
     *
     * @param  array<string, mixed>  $anime
     */
    public function rememberTitles(int $anilistId, array $anime): void
    {
        if ($anilistId <= 0) {
            return;
        }

        $titles = $this->allTitles($anime);
        if (! empty($titles)) {
            Cache::put("anime_titles_{$anilistId}", $titles, 2592000);
        }

        $episodes = (int) ($anime['episodes'] ?? 0);
        if ($episodes > 0) {
            Cache::put("anime_ep_count_{$anilistId}", $episodes, 2592000);
        } else {
            $nextAiring = (int) ($anime['nextAiring']['episode'] ?? 0);
            if ($nextAiring > 1) {
                Cache::put("anime_ep_count_{$anilistId}", $nextAiring - 1, 3600);
            }
        }
    }

    /**
     * Burned-in playback modes the player can offer, in display order.
     *
     * "Standard" is the normal soft-sub chain; the rest are single MP4 files
     * with the subtitles already inside the frames. A disabled source (empty
     * *_URL env) is simply not offered.
     *
     * @return array<int, array{id: string, label: string, lang: string|null, hardSub: bool}>
     */
    public function hardsubModes(): array
    {
        $modes = [[
            'id' => '',
            'label' => 'Standard',
            'lang' => null,
            'hardSub' => false,
        ]];

        if ($this->aniPm->enabled() || $this->animeHeaven->enabled() || $this->animeGG->enabled()) {
            $modes[] = [
                'id' => 'animeheaven',
                'label' => 'Burned-in · EN',
                'lang' => 'en',
                'hardSub' => true,
            ];
        }

        if ($this->nontonAnime->enabled() || $this->sankavollerei->enabled() || $this->wajikOploverz->enabled() || $this->anoBoy->enabled() || $this->nimegami->enabled() || $this->oploverz->enabled() || $this->otakudesu->enabled() || $this->animasu->enabled() || $this->kuramanime->enabled() || $this->samehadaku->enabled()) {
            $modes[] = [
                'id' => 'id',
                'label' => 'Burned-in · ID',
                'lang' => 'id',
                'hardSub' => true,
            ];
        }

        return $modes;
    }

    /**
     * Metadata for one burned-in mode id ("animeheaven", "id", "nimegami",
     * "animasu", "kuramanime" or "samehadaku").
     *
     * @return array{id: string, label: string, lang: string|null, hardSub: bool}|null
     */
    public function hardsubMode(?string $id): ?array
    {
        $id = trim((string) $id);
        if ($id === '') {
            return null;
        }

        foreach ($this->hardsubModes() as $mode) {
            if ($mode['id'] === $id) {
                return $mode;
            }
        }

        if ($id === 'nimegami' && $this->nimegami->enabled()) {
            return [
                'id' => 'nimegami',
                'label' => 'Burned-in · ID',
                'lang' => 'id',
                'hardSub' => true,
            ];
        }

        if ($id === 'animasu' && $this->animasu->enabled()) {
            return [
                'id' => 'animasu',
                'label' => 'Burned-in · ID',
                'lang' => 'id',
                'hardSub' => true,
            ];
        }

        if ($id === 'kuramanime' && $this->kuramanime->enabled()) {
            return [
                'id' => 'kuramanime',
                'label' => 'Burned-in · ID',
                'lang' => 'id',
                'hardSub' => true,
            ];
        }

        if ($id === 'samehadaku' && $this->samehadaku->enabled()) {
            return [
                'id' => 'samehadaku',
                'label' => 'Burned-in · ID',
                'lang' => 'id',
                'hardSub' => true,
            ];
        }

        return null;
    }

    /**
     * Last-resort hard-subtitled copy of one episode: English first (the UI
     * is English), then Indonesian (Nimegami, Animasu, Kuramanime, Samehadaku).
     * Returns null when none of them carries it.
     *
     * @return array<string, mixed>|null
     */
    public function hardsubStreamFor(int $anilistId, int $number): ?array
    {
        if ($anilistId <= 0 || $number < 1) {
            return null;
        }

        $titles = Cache::get("anime_titles_{$anilistId}");
        if (! is_array($titles) || empty($titles)) {
            return null;
        }

        $anime = [
            'title' => (string) ($titles[0] ?? ''),
            'altTitles' => array_values(array_slice($titles, 1)),
        ];

        $aniPmStream = $this->aniPm->streamForEpisode($anilistId, $number, $anime);
        if (is_array($aniPmStream)) {
            return $aniPmStream;
        }

        foreach ([$this->animeHeaven, $this->animeGG, $this->nontonAnime, $this->sankavollerei, $this->wajikOploverz, $this->anoBoy, $this->oploverz, $this->nimegami, $this->animasu, $this->kuramanime, $this->samehadaku, $this->otakudesu] as $source) {
            $stream = $source->streamForEpisode($anime, $number);
            if (is_array($stream)) {
                return $stream;
            }
        }

        return null;
    }

    /**
     * Every title a catalogue row carries (not just the search shortlist).
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, string>
     */
    protected function allTitles(array $anime): array
    {
        $titles = [(string) ($anime['title'] ?? '')];
        foreach (['titles', 'altTitles', 'synonyms'] as $field) {
            $value = $anime[$field] ?? null;
            if (is_string($value)) {
                $titles[] = $value;
                continue;
            }
            foreach ((is_array($value) ? $value : []) as $title) {
                $titles[] = (string) $title;
            }
        }

        $out = [];
        foreach ($titles as $title) {
            $title = trim($title);
            if ($title !== '' && ! in_array($title, $out, true)) {
                $out[] = $title;
            }
        }

        return $out;
    }

    /** Best-effort HiAnime slug lookup, verified against anime titles. */
    protected function hianimeSlug(array $anime): ?string
    {
        if (! $this->hianime) {
            return null;
        }

        $key = 'hianime_slug_v2_' . md5((string) ($anime['id'] ?? ''));
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $targets = $this->allTitles($anime);
        $bestSlug = null;
        $bestScore = 0.0;

        foreach ($this->titleCandidates($anime) as $title) {
            $data = $this->get($this->hianime . '/api/v2/hianime/search?q=' . urlencode($title));
            $list = $data['data']['animes'] ?? $data['animes'] ?? [];
            if (! is_array($list) || empty($list)) {
                continue;
            }
            foreach (array_slice($list, 0, 8) as $item) {
                $slug = $item['id'] ?? null;
                if (! is_string($slug) || $slug === '') {
                    continue;
                }
                $hitNames = array_values(array_filter([
                    $item['name'] ?? null,
                    $item['jname'] ?? null,
                    str_replace('-', ' ', $slug),
                ]));
                foreach ($targets as $target) {
                    foreach ($hitNames as $hitName) {
                        $score = $this->scoreTitleMatch($target, (string) $hitName);
                        if ($score > $bestScore) {
                            $bestScore = $score;
                            $bestSlug = $slug;
                        }
                    }
                }
            }
            if ($bestScore >= 0.9) {
                break;
            }
        }

        if ($bestSlug === null || $bestScore < 0.62) {
            Cache::put($key, '', 300);

            return null;
        }

        Cache::put($key, $bestSlug, 86400);

        return $bestSlug;
    }

    /** Lightweight title similarity check for HiAnime/Consumet search hits. */
    protected function scoreTitleMatch(string $target, string $candidate): float
    {
        $norm = static function (string $s): string {
            $s = strtolower(trim($s));
            $s = (string) preg_replace('/\b(\d+)(?:st|nd|rd|th)\b/', '$1', $s);
            $s = (string) preg_replace('/[^a-z0-9]+/', ' ', $s);

            return trim((string) preg_replace('/\s+/', ' ', $s));
        };

        $na = $norm($target);
        $nb = $norm($candidate);
        if ($na === '' || $nb === '') {
            return 0.0;
        }
        if ($na === $nb) {
            return 1.0;
        }

        $tokA = array_values(array_unique(array_filter(explode(' ', $na))));
        $tokB = array_values(array_unique(array_filter(explode(' ', $nb))));
        $inter = count(array_intersect($tokA, $tokB));
        $union = count(array_unique(array_merge($tokA, $tokB)));
        $jaccard = $union > 0 ? $inter / $union : 0.0;

        similar_text($na, $nb, $pct);
        $score = max($pct / 100.0, $jaccard * 0.95);

        // Penalize season mismatches (Season 1 vs Season 2, etc.)
        $seasonOf = static function (string $s): ?int {
            foreach (['/\bseason\s*(\d{1,2})\b/', '/\b(\d{1,2})\s*season\b/', '/\bs([2-9])\b/', '/\bpart\s*(\d{1,2})\b/'] as $p) {
                if (preg_match($p, $s, $m)) {
                    return (int) $m[1];
                }
            }
            if (preg_match('/\b(ii|iii|iv|v|vi)\b/', $s, $m)) {
                return ['ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6][$m[1]];
            }
            if (preg_match('/^[a-z].*\s([2-9])$/', $s, $m)) {
                return (int) $m[1];
            }

            return null;
        };

        $wa = $seasonOf($na);
        $wb = $seasonOf($nb);
        if ($wa !== null && $wb !== null && $wa !== $wb) {
            return $score * 0.35;
        }
        if (($wa === null && $wb !== null && $wb >= 2) || ($wb === null && $wa !== null && $wa >= 2)) {
            return $score * 0.45;
        }

        return $score;
    }

    /** Titles tried in order when searching a third-party catalogue. */
    protected function titleCandidates(array $anime): array
    {
        $titles = [];
        $titles[] = $anime['title'] ?? '';
        foreach (($anime['titles'] ?? []) as $t) {
            $titles[] = $t;
        }
        foreach (($anime['altTitles'] ?? []) as $t) {
            $titles[] = $t;
        }

        $out = [];
        foreach ($titles as $t) {
            $t = trim((string) $t);
            if ($t !== '' && ! in_array($t, $out, true)) {
                $out[] = $t;
            }
        }

        return array_slice($out, 0, 3);
    }

    /**
     * HiAnime episodes for one audio track. Episode ids look like
     * "hn|{animeSlug}|{episodeId}" so the resolver can route them back here.
     */
    public function hianimeEpisodes(array $anime, string $audio): array
    {
        $slug = $this->hianimeSlug($anime);
        if (! $slug) {
            return [];
        }

        $candidates = $audio === 'dub' ? [$slug . '-dub', $slug] : [$slug];
        foreach ($candidates as $candidate) {
            $data = $this->get($this->hianime . '/api/v2/hianime/anime/' . rawurlencode($candidate) . '/episodes');
            $list = $data['data']['episodes'] ?? $data['episodes'] ?? [];
            if (! is_array($list) || empty($list)) {
                continue;
            }
            $out = [];
            foreach ($list as $ep) {
                $epId = (string) ($ep['episodeId'] ?? $ep['id'] ?? '');
                if ($epId === '') {
                    continue;
                }
                $out[] = [
                    'id' => 'hn|' . $candidate . '|' . $epId . '|' . $audio,
                    'number' => (int) ($ep['number'] ?? count($out) + 1),
                    'title' => (string) ($ep['title'] ?? ''),
                    'image' => null,
                    'duration' => null,
                ];
            }
            if (! empty($out)) {
                usort($out, fn ($a, $b) => $a['number'] <=> $b['number']);

                return $out;
            }
        }

        return [];
    }

    /** Resolve an "hn|{slug}|{episodeId}" reference into HLS sources. */
    public function hianimeStream(string $reference, string $audio): ?array
    {
        $parts = explode('|', $reference);
        $episodeId = $parts[2] ?? '';
        $audio = ($parts[3] ?? $audio) === 'dub' ? 'dub' : 'sub';
        if (! $this->hianime || $episodeId === '') {
            return null;
        }

        $url = $this->hianime . '/api/v2/hianime/episode/sources?animeEpisodeId='
            . rawurlencode($episodeId) . '&category=' . ($audio === 'dub' ? 'dub' : 'sub');

        return $this->normaliseStream($this->get($url), 'HiAnime');
    }

    /** Episodes from a Consumet instance (gogoanime, sub or dub). */
    public function consumetEpisodes(array $anime, string $audio): array
    {
        if (! $this->consumet) {
            return [];
        }

        $key = 'consumet_info_v2_' . md5((string) ($anime['id'] ?? '') . '|' . $audio);
        $info = Cache::get($key);
        if (! is_array($info)) {
            $targets = $this->allTitles($anime);
            $bestId = null;
            $bestScore = 0.0;

            foreach ($this->titleCandidates($anime) as $title) {
                $data = $this->get($this->consumet . '/anime/gogoanime/' . urlencode($title));
                foreach (($data['results'] ?? []) as $result) {
                    $kind = strtolower((string) ($result['subOrDub'] ?? ''));
                    if ($audio === 'dub' ? $kind !== 'dub' : $kind === 'dub') {
                        continue;
                    }
                    $id = $result['id'] ?? null;
                    if (! is_string($id) || $id === '') {
                        continue;
                    }
                    $resTitle = (string) ($result['title'] ?? str_replace('-', ' ', $id));
                    foreach ($targets as $target) {
                        $score = $this->scoreTitleMatch($target, $resTitle);
                        if ($score > $bestScore) {
                            $bestScore = $score;
                            $bestId = $id;
                        }
                    }
                }
                if ($bestScore >= 0.9) {
                    break;
                }
            }

            $info = ($bestId !== null && $bestScore >= 0.62)
                ? ($this->get($this->consumet . '/anime/gogoanime/info/' . rawurlencode($bestId)) ?? [])
                : [];
            Cache::put($key, $info, empty($info) ? 300 : 86400);
        }

        $out = [];
        foreach (($info['episodes'] ?? []) as $ep) {
            $epId = (string) ($ep['id'] ?? '');
            if ($epId === '') {
                continue;
            }
            $out[] = [
                'id' => 'cs|gogoanime|' . $epId . '|' . $audio,
                'number' => (int) ($ep['number'] ?? count($out) + 1),
                'title' => '',
                'image' => null,
                'duration' => null,
            ];
        }

        usort($out, fn ($a, $b) => $a['number'] <=> $b['number']);

        return $out;
    }

    /** Resolve a "cs|{provider}|{episodeId}" reference into HLS sources. */
    public function consumetStream(string $reference): ?array
    {
        $parts = explode('|', $reference);
        $provider = $parts[1] ?? 'gogoanime';
        $episodeId = $parts[2] ?? '';
        if (! $this->consumet || $episodeId === '') {
            return null;
        }

        $url = $this->consumet . '/anime/' . rawurlencode($provider) . '/watch/' . rawurlencode($episodeId);

        return $this->normaliseStream($this->get($url), 'Consumet');
    }

    /** Flatten a consumet/aniwatch-shaped payload into our stream contract. */
    protected function normaliseStream(?array $data, string $label): ?array
    {
        if (! $data) {
            return null;
        }

        $sources = $data['sources'] ?? $data['data']['sources'] ?? [];
        $tracks = $data['tracks'] ?? $data['data']['tracks'] ?? [];
        $chosen = null;
        foreach ((is_array($sources) ? $sources : []) as $source) {
            $url = (string) ($source['url'] ?? $source['file'] ?? '');
            if ($url === '') {
                continue;
            }
            $isHls = ! empty($source['isM3U8']) || str_contains($url, '.m3u8');
            if (! $isHls) {
                continue;
            }
            $chosen = $url;
            break;
        }

        if ($chosen === null) {
            return null;
        }

        $subtitles = [];
        foreach ((is_array($tracks) ? $tracks : []) as $track) {
            $subUrl = (string) ($track['url'] ?? $track['file'] ?? '');
            if ($subUrl === '') {
                continue;
            }
            $kind = strtolower((string) ($track['kind'] ?? ''));
            $labelText = trim((string) ($track['label'] ?? ''));
            $labelLower = strtolower($labelText);
            $urlLower = strtolower($subUrl);
            if (
                $kind === 'thumbnails'
                || str_contains($kind, 'thumb')
                || str_contains($kind, 'sprite')
                || str_contains($labelLower, 'thumbnail')
                || str_contains($labelLower, 'sprite')
                || str_contains($labelLower, 'storyboard')
                || str_contains($urlLower, 'thumbnail')
                || str_contains($urlLower, 'sprite')
                || str_contains($urlLower, 'thumbs.vtt')
                || str_contains($urlLower, 'storyboard')
            ) {
                continue;
            }
            $lang = strtolower((string) ($track['lang'] ?? $track['srclang'] ?? $track['label'] ?? 'en'));
            $subtitles[] = [
                'lang' => $lang,
                'label' => $labelText !== '' ? $labelText : strtoupper($lang),
                'url' => $subUrl,
            ];
        }

        return [
            'sources' => [['url' => $chosen, 'quality' => 'auto', 'isM3U8' => true]],
            'subtitles' => $subtitles,
            'referer' => null,
            'intro' => null,
            'outro' => null,
            'provider' => $label,
            'server' => null,
        ];
    }
}
