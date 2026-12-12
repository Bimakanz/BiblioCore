<?php

namespace Tests\Unit;

use App\Services\Manga\Providers\AniListProvider;
use App\Services\Metadata\HeroArtworkService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HeroArtworkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_anilist_manga_card_prefers_extra_large_cover_over_large(): void
    {
        $provider = new AniListProvider();
        $card = $provider->formatMangaCard([
            'id' => 999,
            'format' => 'MANGA',
            'title' => ['english' => 'Test Manga'],
            'description' => 'Desc',
            'coverImage' => [
                'extraLarge' => 'https://s4.anilist.co/file/anilistcdn/media/manga/cover/large/bx999-xl.jpg',
                'large' => 'https://s4.anilist.co/file/anilistcdn/media/manga/cover/medium/bx999-lg.jpg',
                'medium' => 'https://s4.anilist.co/file/anilistcdn/media/manga/cover/small/bx999-md.jpg',
            ],
            'bannerImage' => null,
            'status' => 'RELEASING',
        ]);

        $this->assertSame(
            'https://s4.anilist.co/file/anilistcdn/media/manga/cover/large/bx999-xl.jpg',
            $card['coverUrl']
        );
    }

    public function test_hero_service_prioritizes_hd_landscape_banners_before_portrait_split(): void
    {
        $service = new class extends HeroArtworkService {
            protected function shouldSkipLiveLookups(): bool
            {
                return true;
            }
        };

        $cards = [
            ['id' => 'al_1', 'anilistId' => 1, 'title' => 'No Banner 1', 'bannerUrl' => null, 'coverUrl' => 'https://example.com/c1.jpg', 'trailerThumb' => 'https://i.ytimg.com/vi/abc/hqdefault.jpg'],
            ['id' => 'al_2', 'anilistId' => 2, 'title' => 'Has Banner A', 'bannerUrl' => 'https://example.com/b2.jpg', 'coverUrl' => 'https://example.com/c2.jpg'],
            ['id' => 'al_3', 'anilistId' => 3, 'title' => 'No Banner 2', 'bannerUrl' => null, 'coverUrl' => 'https://example.com/c3.jpg'],
            ['id' => 'al_4', 'anilistId' => 4, 'title' => 'Has Banner B', 'bannerUrl' => 'https://example.com/b4.jpg', 'coverUrl' => 'https://example.com/c4.jpg'],
        ];

        $hero = $service->enrichAnimeHero($cards, 3);

        $this->assertCount(3, $hero);
        // Titles with HD landscape banners come first, preserving trending order
        $this->assertSame('Has Banner A', $hero[0]['title']);
        $this->assertSame('landscape', $hero[0]['heroArtType']);
        $this->assertSame('Has Banner B', $hero[1]['title']);
        $this->assertSame('landscape', $hero[1]['heroArtType']);
        // Remaining slot falls back to portrait-split (never stretches hqdefault 480x360)
        $this->assertSame('No Banner 1', $hero[2]['title']);
        $this->assertSame('portrait', $hero[2]['heroArtType']);
        $this->assertNull($hero[2]['heroUrl']);
    }

    public function test_hero_service_uses_kitsu_then_youtube_and_caches_results(): void
    {
        $kitsuCalls = 0;
        $ytCalls = 0;

        $service = new class($kitsuCalls, $ytCalls) extends HeroArtworkService {
            public function __construct(private int &$kitsuCalls, private int &$ytCalls)
            {
                parent::__construct('https://kitsu.io/api/edge', '');
            }

            protected function shouldSkipLiveLookups(): bool
            {
                return false;
            }

            protected function resolveKitsuBanners(array $pending): array
            {
                $this->kitsuCalls++;
                $out = [];
                foreach ($pending as $idx => $meta) {
                    $out[$idx] = $meta['title'] === 'Kitsu Hit'
                        ? 'https://media.kitsu.app/anime/cover_images/1/large.jpg'
                        : null;
                }
                return $out;
            }

            protected function resolveYoutubeStills(array $pending): array
            {
                $this->ytCalls++;
                $out = [];
                foreach ($pending as $idx => $meta) {
                    $out[$idx] = $meta['yt'] === 'goodyt123'
                        ? 'https://i.ytimg.com/vi/goodyt123/maxresdefault.jpg'
                        : null;
                }
                return $out;
            }
        };

        $cards = [
            ['id' => 'al_10', 'anilistId' => 10, 'title' => 'Kitsu Hit', 'bannerUrl' => null, 'coverUrl' => 'https://example.com/c10.jpg', 'trailerId' => 'ignored'],
            ['id' => 'al_11', 'anilistId' => 11, 'title' => 'YT Hit', 'bannerUrl' => null, 'coverUrl' => 'https://example.com/c11.jpg', 'trailerId' => 'goodyt123'],
            ['id' => 'al_12', 'anilistId' => 12, 'title' => 'Miss All', 'bannerUrl' => null, 'coverUrl' => 'https://example.com/c12.jpg', 'trailerId' => 'badyt'],
        ];

        $first = $service->enrichAnimeHero($cards, 3);
        $this->assertSame('kitsu', $first[0]['heroSource']);
        $this->assertSame('youtube', $first[1]['heroSource']);
        $this->assertSame('portrait', $first[2]['heroArtType']);
        $this->assertSame(1, $kitsuCalls);
        $this->assertSame(1, $ytCalls);

        // Second call must be served entirely from cache (0 upstream calls)
        $second = $service->enrichAnimeHero($cards, 3);
        $this->assertSame(1, $kitsuCalls);
        $this->assertSame(1, $ytCalls);
        $this->assertSame($first[0]['heroUrl'], $second[0]['heroUrl']);
        $this->assertSame($first[1]['heroUrl'], $second[1]['heroUrl']);
    }

    public function test_optional_tmdb_takes_priority_when_key_is_configured(): void
    {
        $service = new class('https://kitsu.io/api/edge', 'fake-tmdb-key') extends HeroArtworkService {
            protected function shouldSkipLiveLookups(): bool
            {
                return false;
            }

            protected function resolveTmdbBackdrops(array $pending): array
            {
                return [0 => 'https://image.tmdb.org/t/p/w1280/crisp-anime.jpg'];
            }
        };

        $hero = $service->enrichAnimeHero([
            [
                'id' => 'al_20',
                'anilistId' => 20,
                'title' => 'Frieren',
                'bannerUrl' => 'https://s4.anilist.co/banner/short.jpg',
                'coverUrl' => 'https://s4.anilist.co/cover/xl.jpg',
                'year' => 2023,
                'format' => 'TV',
            ],
        ], 1);

        $this->assertSame('tmdb', $hero[0]['heroSource']);
        $this->assertSame('https://image.tmdb.org/t/p/w1280/crisp-anime.jpg', $hero[0]['heroUrl']);
        $this->assertSame('landscape', $hero[0]['heroArtType']);
    }
}
