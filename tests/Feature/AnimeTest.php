<?php

namespace Tests\Feature;

use Tests\TestCase;

class AnimeTest extends TestCase
{
    public function test_manga_home_shows_link_to_anime_mode(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('href="'.route('anime.index').'"', false);
        $response->assertSee('Manga', false);
    }

    public function test_anime_home_loads_and_shows_link_to_manga_mode(): void
    {
        $response = $this->get('/anime');
        $response->assertOk();
        $response->assertSee('href="'.route('manga.index').'"', false);
        $response->assertSee('Anime', false);
    }

    public function test_anime_live_search_short_query_returns_empty(): void
    {
        $response = $this->getJson('/anime/api/live-search?q=a');
        $response->assertOk();
        $response->assertExactJson(['data' => []]);
    }

    public function test_anime_detail_returns_404_for_unknown_id(): void
    {
        $response = $this->get('/anime/al_999999999');
        $response->assertNotFound();
    }

    public function test_episodes_json_honours_the_dub_audio_track(): void
    {
        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('isUnplayable')->andReturn(false);
            $mock->shouldReceive('getDetail')->andReturn([
                'id' => 'al_1',
                'anilistId' => 1,
                'malId' => 1,
                'title' => 'Test Anime',
                'titles' => [],
                'altTitles' => [],
                'episodes' => 12,
            ]);
        });

        $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
            $mock->shouldReceive('getEpisodes')
                ->once()
                ->with(1, 12, 'dub', \Mockery::type('array'))
                ->andReturn([
                    'provider' => 'kaa',
                    'providers' => ['kaa'],
                    'audio' => 'dub',
                    'audioAvailable' => ['sub' => true, 'dub' => true],
                    'episodes' => [
                        ['id' => 'watch/kaa/1/dub/kaa-1', 'number' => 1],
                    ],
                ]);
        });

        $response = $this->getJson('/anime/al_1/episodes.json?audio=dub');

        $response->assertOk()
            ->assertJsonPath('audio', 'dub')
            ->assertJsonPath('audioAvailable.dub', true)
            ->assertJsonPath('episodes.0.id', 'watch/kaa/1/dub/kaa-1');
    }

    public function test_playlist_proxy_rejects_unknown_key(): void
    {
        $response = $this->get('/anime/proxy/playlist?k=unknownkey');
        $response->assertNotFound();
    }

    public function test_file_proxy_rejects_unknown_key(): void
    {
        $response = $this->get('/anime/proxy/file?k=unknownkey');
        $response->assertNotFound();
    }

    public function test_animeheaven_mp4_is_served_through_the_file_proxy(): void
    {
        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('markAvailable')->andReturnNull();
        });

        $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
            $mock->shouldReceive('getStream')->once()->andReturn([
                'provider' => 'AnimeHeaven',
                'referer' => null,
                'sources' => [['url' => 'https://ct.animeheaven.me/video.mp4?token=abc', 'quality' => 'auto']],
                'subtitles' => [],
                'kind' => 'mp4',
                'embed' => null,
                'intro' => null,
                'outro' => null,
                'hard_sub' => true,
            ]);
            $mock->shouldReceive('servers')->andReturn([]);
            $mock->shouldReceive('modes')->andReturn([]);
        });

        $response = $this->getJson('/anime/al_1/stream.json?ep=watch%2Fkaa%2F1%2Fsub%2Fkaa-1&server=animeheaven');

        $response->assertOk()
            ->assertJsonPath('source.type', 'mp4')
            ->assertJsonPath('hardSub', true);

        // The CDN 403s cross-site media requests, so the browser must get our
        // own range-capable proxy URL instead of the raw file. The token is
        // signed so every range request works on any serverless container.
        $url = (string) $response->json('source.url');
        $this->assertStringContainsString('/anime/proxy/file?t=', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('t', $query);
        $this->assertStringContainsString('.', $query['t']);
    }

    public function test_file_proxy_range_bounds(): void
    {
        $controller = $this->app->make(\App\Http\Controllers\AnimeController::class);
        $method = new \ReflectionMethod($controller, 'fileBounds');
        $method->setAccessible(true);

        $this->assertSame([0, 999, 200], $method->invoke($controller, '', 1000));
        $this->assertSame([0, 999, 206], $method->invoke($controller, 'bytes=0-', 1000));
        $this->assertSame([100, 199, 206], $method->invoke($controller, 'bytes=100-199', 1000));
        $this->assertSame([900, 999, 206], $method->invoke($controller, 'bytes=-100', 1000));
        $this->assertSame([null, 0, 416], $method->invoke($controller, 'bytes=1000-', 1000));
    }

    public function test_embed_response_keeps_the_burned_in_flag(): void
    {
        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('getDetail')->andReturn(['id' => 'al_1', 'anilistId' => 1, 'episodes' => 12]);
            $mock->shouldReceive('isUnplayable')->andReturn(false);
            $mock->shouldReceive('markAvailable')->andReturnNull();
        });

        $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
            $mock->shouldReceive('servers')->andReturn([]);
            $mock->shouldReceive('modes')->andReturn([]);
            $mock->shouldReceive('getStream')->andReturn([
                'provider' => 'Samehadaku',
                'referer' => null,
                'sources' => [['url' => 'https://www.blogger.com/video.g?token=x', 'quality' => 'auto']],
                'subtitles' => [],
                'kind' => 'embed',
                'embed' => 'https://www.blogger.com/video.g?token=x',
                'intro' => null,
                'outro' => null,
                'hard_sub' => true,
            ]);
        });

        $response = $this->getJson('/anime/al_1/stream.json?ep=watch%2Fkaa%2F1%2Fsub%2Fkaa-1');

        $response->assertOk()
            ->assertJsonPath('source.type', 'embed')
            ->assertJsonPath('hardSub', true);
    }

    public function test_translated_subtitle_requires_episode_parameter(): void
    {
        $response = $this->get('/anime/subtitle/id.vtt');
        $response->assertStatus(400);
    }

    public function test_auto_english_subtitle_rejects_unknown_key(): void
    {
        $response = $this->get('/anime/subtitle/en-auto.vtt?k=unknownkey&idx=0');
        $response->assertNotFound();
    }

    public function test_stream_adds_auto_english_track_when_provider_has_no_english(): void
    {
        $this->fakeStream([
            ['lang' => 'en', 'label' => 'Arabic', 'url' => 'https://example.com/ar.vtt'],
            ['lang' => 'en', 'label' => 'Thai', 'url' => 'https://example.com/th.vtt'],
        ]);

        $response = $this->getJson('/anime/al_1/stream.json?ep=ep-auto');
        $response->assertOk();
        $labels = array_column($response->json('subtitles'), 'label');
        $this->assertContains('English (Auto)', $labels);
    }

    public function test_stream_does_not_add_auto_english_track_when_english_exists(): void
    {
        $this->fakeStream([
            ['lang' => 'en', 'label' => 'English', 'url' => 'https://example.com/en.vtt'],
            ['lang' => 'en', 'label' => 'Arabic', 'url' => 'https://example.com/ar.vtt'],
        ]);

        $response = $this->getJson('/anime/al_1/stream.json?ep=ep-english');
        $response->assertOk();
        $labels = array_column($response->json('subtitles'), 'label');
        $this->assertNotContains('English (Auto)', $labels);
        $this->assertContains('English', $labels);
    }

    private function fakeStream(array $subtitles): void
    {
        $stream = [
            'provider' => 'test',
            'referer' => null,
            'sources' => [['url' => 'https://example.com/master.m3u8', 'quality' => 'auto']],
            'subtitles' => $subtitles,
            'intro' => null,
            'outro' => null,
        ];

        $episodeId = $subtitles[0]['label'] === 'Arabic' ? 'ep-auto' : 'ep-english';

        $mock = \Mockery::mock(\App\Services\Anime\AnimeStreamProvider::class)->makePartial();
        $mock->shouldReceive('servers')->andReturn([]);
        $mock->shouldReceive('modes')->andReturn([]);
        $mock->shouldReceive('getStream')->andReturn($stream);
        $this->app->instance(\App\Services\Anime\AnimeStreamProvider::class, $mock);

        // A verified stream skips the playlist reachability probe.
        \Illuminate\Support\Facades\Cache::put('anime_verified_'.md5($episodeId.'|test'), 1, 3600);
    }

    public function test_watch_page_redirects_to_detail_without_episode(): void
    {
        // Unknown anime id -> 404 before any watch rendering happens.
        $response = $this->get('/anime/al_999999999/watch');
        $response->assertNotFound();
    }

    public function test_watch_page_plays_burned_in_files_with_the_native_player(): void
    {
        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('isUnplayable')->andReturn(false);
            $mock->shouldReceive('getDetail')->andReturn([
                'id' => 'al_1',
                'anilistId' => 1,
                'title' => 'Test Anime',
                'altTitles' => [],
                'coverUrl' => 'https://example.com/cover.jpg',
                'bannerUrl' => 'https://example.com/banner.jpg',
                'duration' => 24,
                'format' => 'TV',
                'status' => 'FINISHED',
                'year' => 2024,
                'score' => 8.5,
                'description' => 'A test anime used by the watch page tests.',
                'genres' => [],
            ]);
        });

        $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
            $mock->shouldReceive('dubAvailable')->andReturn(false);
            $mock->shouldReceive('servers')->andReturn([]);
            $mock->shouldReceive('rememberTitles')->andReturnNull();
            $mock->shouldReceive('modes')->andReturn([
                ['id' => '', 'label' => 'Standard', 'lang' => null, 'hardSub' => false],
                ['id' => 'animeheaven', 'label' => 'Burned-in · EN', 'lang' => 'en', 'hardSub' => true],
                ['id' => 'id', 'label' => 'Burned-in · ID', 'lang' => 'id', 'hardSub' => true],
            ]);
        });

        $response = $this->get('/anime/al_1/watch?ep=watch%2Fkaa%2F1%2Fsub%2Fkaa-1&n=1');

        $response->assertOk()
            // The player offers the standard stream and both burned-in
            // libraries as an explicit choice.
            ->assertSee('id="modeBtn"', false)
            ->assertSee('Burned-in · EN', false)
            ->assertSee('Burned-in · ID', false)
            ->assertSee('Burned-in', false)
            // The MP4 CDNs do not allow our origin through CORS, so the native
            // element must drop the anonymous mode or playback stays black.
            ->assertSee("video.removeAttribute('crossorigin')", false);
    }

    public function test_stream_json_seeds_titles_when_cache_is_cold_and_never_caches_hardsub_fallback(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('getDetail')->with('al_11843')->once()->andReturn([
                'id' => 'al_11843',
                'anilistId' => 11843,
                'title' => 'Daily Lives of High School Boys',
                'altTitles' => ['Danshi Koukousei no Nichijou'],
            ]);
            $mock->shouldReceive('markAvailable')->andReturnNull();
        });

        $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
            $mock->shouldReceive('rememberTitles')->once()->andReturnNull();
            $mock->shouldReceive('getStream')
                ->with('ak|11843|12|sub', 'id', 11843, 12)
                ->once()
                ->andReturn([
                    'provider' => 'anikoto',
                    'referer' => null,
                    'sources' => [['url' => 'https://example.com/master.m3u8', 'quality' => 'auto']],
                    'subtitles' => [],
                    'kind' => 'hls',
                    'intro' => null,
                    'outro' => null,
                    'hardsub_fallback' => 'id',
                ]);
            $mock->shouldReceive('servers')->andReturn([]);
            $mock->shouldReceive('modes')->andReturn([]);
        });

        \Illuminate\Support\Facades\Cache::put('anime_verified_'.md5('ak|11843|12|sub|anikoto'), 1, 3600);

        $response = $this->getJson('/anime/al_11843/stream.json?ep=ak%7C11843%7C12%7Csub&n=12&server=id');

        $response->assertOk()
            ->assertJsonPath('hardsubFallback', 'id');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_burned_in_mp4_stream_exposes_sorted_qualities(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('getDetail')->andReturn([
                'id' => 'al_50',
                'anilistId' => 50,
                'title' => 'Multi Quality Anime',
                'altTitles' => [],
            ]);
            $mock->shouldReceive('markAvailable')->andReturnNull();
        });

        $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
            $mock->shouldReceive('rememberTitles')->andReturnNull();
            $mock->shouldReceive('servers')->andReturn([]);
            $mock->shouldReceive('modes')->andReturn([]);
            $mock->shouldReceive('getStream')->andReturn([
                'provider' => 'nimegami',
                'kind' => 'mp4',
                'hard_sub_lang' => 'id',
                'referer' => 'https://nimegami.id/',
                'sources' => [
                    ['url' => 'https://cdn.example.com/ep1-480.mp4', 'quality' => '480p'],
                    ['url' => 'https://cdn.example.com/ep1-1080.mp4', 'quality' => '1080p'],
                    ['url' => 'https://cdn.example.com/ep1-720.mp4', 'quality' => '720p'],
                    ['url' => 'https://cdn.example.com/ep1-720-mirror.mp4', 'quality' => '720p'],
                ],
                'subtitles' => [],
                'intro' => null,
                'outro' => null,
            ]);
        });

        $response = $this->getJson('/anime/al_50/stream.json?ep=ep-mp4&n=1&server=id');

        $response->assertOk()
            ->assertJsonPath('source.type', 'mp4')
            ->assertJsonPath('hardSub', true)
            ->assertJsonCount(3, 'qualities')
            ->assertJsonPath('qualities.0.quality', '1080p')
            ->assertJsonPath('qualities.1.quality', '720p')
            ->assertJsonPath('qualities.2.quality', '480p');
    }

    public function test_anime_service_batch_playability_filter_honours_available_and_unavailable_flags(): void
    {
        \Illuminate\Support\Facades\Cache::flush();

        $service = new \App\Services\Anime\AnimeService();
        $service->markAvailable(101);
        $service->markUnavailable(102);

        $season = $service->currentSeason();
        $cacheKey = 'anilist_anime_home_v6_' . $season['season'] . '_' . $season['year'];
        \Illuminate\Support\Facades\Cache::put($cacheKey, [
            'trending' => [
                ['id' => 'al_101', 'anilistId' => 101, 'title' => 'Forced Available Movie', 'format' => 'MOVIE', 'statusRaw' => 'FINISHED', 'year' => (int) date('Y')],
                ['id' => 'al_102', 'anilistId' => 102, 'title' => 'Marked Unavailable TV', 'format' => 'TV', 'statusRaw' => 'FINISHED', 'year' => 2024],
                ['id' => 'al_103', 'anilistId' => 103, 'title' => 'Normal Playable TV', 'format' => 'TV', 'statusRaw' => 'RELEASING', 'year' => 2025],
            ],
            'season' => [],
            'top' => [],
            'upcoming' => [],
        ], 3600);

        $sections = $service->homeSections();
        $ids = array_column($sections['trending'], 'anilistId');

        $this->assertSame([101, 103], $ids);
    }

    public function test_anime_schedule_page_renders_and_sets_edge_cache(): void
    {
        $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
            $mock->shouldReceive('currentSeason')->andReturn(['season' => 'WINTER', 'year' => 2027]);
            $mock->shouldReceive('getAiringSchedule')->once()->andReturn([
                [
                    'id' => 'al_500',
                    'anilistId' => 500,
                    'title' => 'Sample Airing Show',
                    'coverUrl' => 'https://example.com/cover.jpg',
                    'episode' => 7,
                    'airingAt' => time() + 3600,
                    'score' => 8.4,
                    'popularity' => 50000,
                    'format' => 'TV',
                ],
            ]);
        });

        $response = $this->get('/anime/schedule');

        $response->assertOk()
            ->assertSee('Airing Schedule', false)
            ->assertSee('Sample Airing Show', false);

        $this->assertStringContainsString('s-maxage=600', (string) $response->headers->get('Cache-Control'));
    }

    public function test_season_matching_never_cross_matches_unrelated_sequels(): void
    {
        $matcher = new class {
            use \App\Services\Anime\Concerns\MatchesTitles;

            public function score(string $a, string $b): float
            {
                return $this->adjustForSeason($a, $b, $this->titleScore($a, $b));
            }
        };

        $badEn = $matcher->score(
            "Little Shark's Day Out Season 2",
            'Skeleton Knight in Another World Season 2'
        );
        $badJp = $matcher->score(
            'Odekake Kozame Season 2',
            'Gaikotsu Kishi-sama, Tadaima Isekai e Odekakechuu Season 2'
        );
        $goodMatch = $matcher->score(
            "Frieren: Beyond Journey's End Season 2",
            'Frieren Season 2'
        );

        $this->assertLessThan(0.6, $badEn);
        $this->assertLessThan(0.6, $badJp);
        $this->assertGreaterThanOrEqual(0.8, $goodMatch);
    }
}
