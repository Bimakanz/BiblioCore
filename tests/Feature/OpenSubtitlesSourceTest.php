<?php

namespace Tests\Feature;

use App\Services\Anime\OpenSubtitlesSource;
use Tests\TestCase;

class OpenSubtitlesSourceTest extends TestCase
{
    public function test_picks_utf8_indonesian_track_from_stremio_response(): void
    {
        $source = new OpenSubtitlesSource();

        $track = $source->pickIndonesianTrack([
            ['lang' => 'eng', 'url' => 'https://subs5.strem.io/en/1', 'SubEncoding' => 'UTF-8'],
            ['lang' => 'ind', 'url' => 'https://subs5.strem.io/id/latin', 'SubEncoding' => 'CP1252'],
            ['lang' => 'ind', 'url' => 'https://subs5.strem.io/id/utf8', 'SubEncoding' => 'UTF-8'],
        ]);

        $this->assertNotNull($track);
        $this->assertSame('id', $track['lang']);
        $this->assertSame('Indonesian', $track['label']);
        $this->assertSame('https://subs5.strem.io/id/utf8', $track['url']);
    }

    public function test_returns_null_when_no_indonesian_track_exists(): void
    {
        $source = new OpenSubtitlesSource();

        $this->assertNull($source->pickIndonesianTrack([
            ['lang' => 'eng', 'url' => 'https://subs5.strem.io/en/1', 'SubEncoding' => 'UTF-8'],
            ['lang' => 'spa', 'url' => 'https://subs5.strem.io/es/1', 'SubEncoding' => 'UTF-8'],
        ]));
    }

    public function test_detects_season_number_from_titles(): void
    {
        $source = new OpenSubtitlesSource();

        $this->assertSame(1, $source->detectSeason(['Frieren: Beyond Journey\'s End']));
        $this->assertSame(2, $source->detectSeason(['Jujutsu Kaisen Season 2']));
        $this->assertSame(3, $source->detectSeason(['Demon Slayer 3rd Season']));
    }

    public function test_converts_srt_with_bom_and_crlf_to_webvtt(): void
    {
        $srt = "\xEF\xBB\xBF1\r\n00:00:01,876 --> 00:00:05,422\r\nHalo Dunia\r\n\r\n2\r\n00:01:31,007 --> 00:01:34,302\r\nBaris kedua\r\n";

        $vtt = OpenSubtitlesSource::srtToVtt($srt);

        $this->assertStringStartsWith("WEBVTT\n\n", $vtt);
        $this->assertStringContainsString('00:00:01.876 --> 00:00:05.422', $vtt);
        $this->assertStringContainsString('00:01:31.007 --> 00:01:34.302', $vtt);
        $this->assertStringNotContainsString("\r", $vtt);
    }

    public function test_leaves_existing_webvtt_untouched(): void
    {
        $vtt = "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nAlready VTT\n";

        $this->assertSame($vtt, OpenSubtitlesSource::srtToVtt($vtt));
    }
}
