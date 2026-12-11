<?php

namespace Tests\Feature;

use App\Services\Anime\OtakudesuSource;
use Tests\TestCase;

class OtakudesuSourceTest extends TestCase
{
    public function test_parses_search_results_and_series_episodes_without_batch_or_ova(): void
    {
        $source = new OtakudesuSource('https://otakudesu.blog');

        $searchHtml = '
            <h2><a href="https://otakudesu.blog/anime/sousou-frieren-s2-sub-indo/">Sousou no Frieren Season 2 Subtitle Indonesia</a></h2>
            <h2><a href="https://otakudesu.blog/anime/sousou-frieren-sub-indo/">Sousou no Frieren (Episode 1 &#8211; 28) Subtitle Indonesia</a></h2>
        ';
        $items = $source->parseSearchResults($searchHtml);
        $this->assertCount(2, $items);
        $this->assertSame('sousou-frieren-sub-indo', $items[1]['slug']);

        $seriesHtml = '
            <ul>
                <li><a href="https://otakudesu.blog/episode/snf-batch-sub-indo/">Sousou no Frieren Batch Subtitle Indonesia</a></li>
                <li><a href="https://otakudesu.blog/episode/snf-ova-sub-indo/">Sousou no Frieren OVA Subtitle Indonesia</a></li>
                <li><a href="https://otakudesu.blog/episode/snf-episode-2-sub-indo/">Sousou no Frieren Episode 2 Subtitle Indonesia</a></li>
                <li><a href="https://otakudesu.blog/episode/snf-episode-1-sub-indo/">Sousou no Frieren Episode 1 Subtitle Indonesia</a></li>
            </ul>
        ';
        $episodes = $source->parseSeriesEpisodes($seriesHtml);
        $this->assertSame([
            1 => 'https://otakudesu.blog/episode/snf-episode-1-sub-indo/',
            2 => 'https://otakudesu.blog/episode/snf-episode-2-sub-indo/',
        ], $episodes);
    }

    public function test_parses_mirror_payloads_and_desustream_mp4_links(): void
    {
        $source = new OtakudesuSource('https://otakudesu.blog');

        $b64 = base64_encode(json_encode(['id' => 159074, 'i' => 0, 'q' => '720p']));
        $mirrors = $source->parseMirrorPayloads('<a data-content="' . $b64 . '">ondesu</a>');
        $this->assertCount(1, $mirrors);
        $this->assertSame(['id' => 159074, 'i' => 0, 'q' => '720p'], $mirrors[0]);

        $desuHtml = '<script>var file = "https://archive.org/download/snf71238/snf-hd-01.mp4";</script>';
        $sources = $source->parseDesustreamHtml($desuHtml, '720p');
        $this->assertCount(1, $sources);
        $this->assertSame('https://archive.org/download/snf71238/snf-hd-01.mp4', $sources[0]['url']);
        $this->assertFalse($sources[0]['isM3U8']);
    }
}
