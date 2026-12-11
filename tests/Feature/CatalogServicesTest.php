<?php

namespace Tests\Feature;

use App\Services\Metadata\KitsuCatalogService;
use App\Services\Metadata\MangaUpdatesCatalogService;
use Tests\TestCase;

class CatalogServicesTest extends TestCase
{
    public function test_kitsu_formats_manga_and_anime_cards(): void
    {
        $kitsu = new KitsuCatalogService();

        $manga = $kitsu->formatMangaCard([
            'id' => '54114',
            'attributes' => [
                'canonicalTitle' => 'Solo Leveling',
                'titles' => ['en' => 'Solo Leveling', 'ko_kr' => '나 혼자만 레벨업'],
                'subtype' => 'manhwa',
                'status' => 'finished',
                'startDate' => '2018-03-04',
                'averageRating' => '86.4',
                'posterImage' => ['large' => 'https://media.kitsu.app/manga/54114/poster_image/large.jpg'],
            ],
        ]);

        $this->assertSame('kitsu_m_54114', $manga['id']);
        $this->assertSame('Manhwa', $manga['format']);
        $this->assertSame('Completed', $manga['status']);
        $this->assertSame(2018, $manga['year']);
        $this->assertSame(8.6, $manga['score']);

        $anime = $kitsu->formatAnimeCard([
            'id' => '46474',
            'attributes' => [
                'canonicalTitle' => 'Sousou no Frieren',
                'titles' => ['en' => 'Frieren: Beyond Journey\'s End', 'en_jp' => 'Sousou no Frieren'],
                'subtype' => 'TV',
                'status' => 'finished',
                'episodeCount' => 28,
                'averageRating' => '89.0',
                'posterImage' => ['large' => 'https://media.kitsu.app/anime/46474/poster_image/large.jpg'],
            ],
        ]);

        $this->assertSame('kitsu_46474', $anime['id']);
        $this->assertSame(28, $anime['episodes']);
        $this->assertSame('Finished', $anime['status']);
    }

    public function test_mangaupdates_formats_manhwa_card(): void
    {
        $mu = new MangaUpdatesCatalogService();

        $card = $mu->formatMangaCard([
            'series_id' => 15180124327,
            'title' => 'Solo Leveling',
            'type' => 'Manhwa',
            'year' => '2018',
            'completed' => true,
            'bayesian_rating' => 8.75,
            'genres' => [['genre' => 'Action'], ['genre' => 'Fantasy']],
            'image' => ['url' => ['original' => 'https://cdn.mangaupdates.com/image/i123.jpg']],
        ]);

        $this->assertSame('mu_15180124327', $card['id']);
        $this->assertSame('Manhwa', $card['format']);
        $this->assertSame('Completed', $card['status']);
        $this->assertSame(['Action', 'Fantasy'], $card['genres']);
    }
}
