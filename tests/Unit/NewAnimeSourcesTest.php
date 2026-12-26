<?php

namespace Tests\Unit;

use App\Services\Anime\AnimeGGSource;
use App\Services\Anime\AniPmSource;
use App\Services\Anime\AnoBoySource;
use App\Services\Anime\Concerns\MatchesTitles;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use App\Services\Anime\NontonAnimeSource;
use App\Services\Anime\SankavollereiSource;
use App\Services\Anime\ZokoAnimeSource;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class NewAnimeSourcesTest extends TestCase
{
    public function test_zokoanime_decodes_base64_xor_payload(): void
    {
        $source = new ZokoAnimeSource();
        $json = json_encode([
            'src' => 'https://hls.dramahot.top/p/test/master.m3u8',
            'subtitles' => [
                ['lang' => 'en', 'label' => 'English', 'src' => 'https://hls.dramahot.top/v/test/en.vtt'],
            ],
        ]);
        $key = 'otaku-embed-v1';
        $xored = '';
        for ($i = 0; $i < strlen($json); $i++) {
            $xored .= $json[$i] ^ $key[$i % strlen($key)];
        }
        $payload = base64_encode($xored);
        $html = '<script>window.__DATA = "' . $payload . '";</script>';

        $decoded = $source->decodePayload($html);

        $this->assertIsArray($decoded);
        $this->assertSame('https://hls.dramahot.top/p/test/master.m3u8', $decoded['src']);
        $this->assertCount(1, $decoded['subtitles']);
    }

    public function test_animegg_parses_multi_quality_video_sources(): void
    {
        $source = new AnimeGGSource();
        $embedHtml = <<<'HTML'
<script>
var videoSources = [
    { file: "/play/100/video.mp4?for=abc", label: "360p" },
    { file: "/play/101/video.mp4?for=abc", label: "720p" },
    { file: "/play/102/video.mp4?for=abc", label: "1080p" },
    { file: "/play/103/video.mp4?for=abc", label: "480p" }
];
</script>
HTML;

        $sources = $source->parseVideoSources($embedHtml, 'https://www.animegg.org/embed/123');

        $this->assertCount(4, $sources);
        $this->assertSame(['1080p', '720p', '480p', '360p'], array_column($sources, 'quality'));
        $this->assertStringStartsWith('https://www.animegg.org/play/', $sources[0]['url']);
        $this->assertSame('https://www.animegg.org/embed/123', $sources[0]['referer']);
    }

    public function test_anoboy_extracts_blogger_tokens(): void
    {
        $source = new AnoBoySource();
        $html = '<iframe src="/uploads/adsbatch720.php?url=AD6v5dzTokenOne123456789012345678901234&amp;origin=test"></iframe>'
            . '<a data-video="https://www.blogger.com/video.g?token=AD6v5dzTokenTwo987654321098765432109876">720p</a>';

        $tokens = $source->extractBloggerTokens($html);

        $this->assertSame([
            'AD6v5dzTokenOne123456789012345678901234',
            'AD6v5dzTokenTwo987654321098765432109876',
        ], $tokens);
    }

    public function test_resolves_video_embeds_extracts_itag_blogger_pixeldrain_and_xtwap(): void
    {
        $harness = new class
        {
            use ResolvesVideoEmbeds;

            public function blogger(string $html): array
            {
                return $this->extractBloggerMp4s('https://www.blogger.com/video.g?token=x', fn () => $html);
            }

            public function pixeldrain(string $url): ?array
            {
                return $this->extractPixeldrainMp4($url, '720p');
            }

            public function xtwap(string $html): ?array
            {
                return $this->extractXtwapHls('https://play.xtwap.top/hls.php?link=1', 'https://anime-indo.lol/', fn () => $html);
            }
        };

        $bloggerHtml = '{"url":"https://rr1.googlevideo.com/videoplayback?id=a\u0026itag=18"} '
            . '{"url":"https://rr2.googlevideo.com/videoplayback?id=b\u0026itag=22"}';
        $bloggerOut = $harness->blogger($bloggerHtml);
        $this->assertSame(['720p', '360p'], array_column($bloggerOut, 'quality'));

        $pd = $harness->pixeldrain('https://pixeldrain.com/u/AbCdEf12');
        $this->assertSame('https://pixeldrain.com/api/file/AbCdEf12', $pd['url'] ?? null);

        $xtwap = $harness->xtwap('<script>const src = "https://hls.xtwap.top/video/data/abc/index.m3u8";</script>');
        $this->assertTrue($xtwap['isM3U8'] ?? false);
        $this->assertSame('https://hls.xtwap.top/video/data/abc/index.m3u8', $xtwap['url'] ?? null);
        $this->assertSame('https://play.xtwap.top/', $xtwap['referer'] ?? null);
    }

    public function test_anipm_extracts_settlar_embed_token(): void
    {
        $source = new AniPmSource();
        $token = $source->extractEmbedToken('https://embed.settlar.io/embed/v1?t=eyJhbGciOiJ0ZXN0In0.sig&lang=en');

        $this->assertSame('eyJhbGciOiJ0ZXN0In0.sig', $token);
        $this->assertNull($source->extractEmbedToken('https://embed.settlar.io/embed/v1'));
    }

    public function test_nontonanime_parses_multi_quality_and_stream_v2_payloads(): void
    {
        $source = new NontonAnimeSource();
        $multiPayload = base64_encode(json_encode([
            ['html' => '360p', 'url' => 'https://mystorageindo.com/ep1_360p.mp4'],
            ['html' => '720p', 'url' => 'https://mystorageindo.com/ep1_720p.mp4'],
            ['html' => '480p', 'url' => 'https://mystorageindo.com/ep1_480p.mp4'],
        ]));
        $v2Payload = base64_encode('https://storage.animekita.org/ro/ep1_1080p.mp4');

        $html = '<button data-url="https://yoredesu.blogspot.com/?type=multi&amp;link=' . urlencode($multiPayload) . '">S1</button>'
            . '<button data-url="https://nontonanime.id/stream/v2/' . $v2Payload . '">S2</button>';

        $sources = $source->parseEpisodeSources($html);

        $this->assertCount(4, $sources);
        $this->assertSame(['1080p', '720p', '480p', '360p'], array_column($sources, 'quality'));
        $this->assertSame('https://storage.animekita.org/ro/ep1_1080p.mp4', $sources[0]['url']);
        $this->assertSame('https://mystorageindo.com/ep1_720p.mp4', $sources[1]['url']);
        $this->assertNull($sources[1]['referer']);
    }

    public function test_resolves_video_embeds_extracts_filedon_and_ondesuhd(): void
    {
        $harness = new class
        {
            use ResolvesVideoEmbeds;

            public function filedon(string $url, string $html): ?array
            {
                return $this->extractFiledonMp4($url, fn () => $html, '720p');
            }

            public function ondesu(string $html): array
            {
                return $this->extractOndesuHdMp4s('https://desustream.net/dstream/ondesu/new/hd/index.php?id=1', fn () => $html);
            }
        };

        $pageJson = htmlspecialchars(json_encode(['props' => ['url' => 'https://r2.filedon.co/video/ep1_720p.mp4?sig=abc']]), ENT_QUOTES);
        $fd = $harness->filedon('https://filedon.co/view/K9RhHNwVZp', '<div id="app" data-page="' . $pageJson . '"></div>');
        $this->assertSame('https://r2.filedon.co/video/ep1_720p.mp4?sig=abc', $fd['url'] ?? null);
        $this->assertSame('720p', $fd['quality'] ?? null);
        $this->assertSame('https://filedon.co/', $fd['referer'] ?? null);

        $ondesu = $harness->ondesu('var src = "https://rr3.googlevideo.com/videoplayback?id=abc\\u0026itag=22";');
        $this->assertCount(1, $ondesu);
        $this->assertSame('720p', $ondesu[0]['quality']);
        $this->assertNull($ondesu[0]['referer']);
    }

    public function test_matches_titles_puts_symbol_cleaned_titles_first(): void
    {
        $harness = new class
        {
            use MatchesTitles;

            public function candidates(array $anime): array
            {
                return $this->titleCandidates($anime, 4);
            }

            public function queries(string $title): array
            {
                return $this->searchQueries($title);
            }
        };

        $lucky = $harness->candidates(['title' => 'Lucky☆Star', 'altTitles' => ['らき☆すた']]);
        $this->assertSame(['Lucky Star', 'Lucky☆Star'], $lucky);

        $jjk = $harness->candidates([
            'title' => 'JUJUTSU KAISEN',
            'altTitles' => ['Jujutsu Kaisen', '呪術廻戦'],
        ]);
        $this->assertSame(['JUJUTSU KAISEN'], $jjk);

        $hxh = $harness->candidates(['title' => 'Hunter × Hunter']);
        $this->assertSame('Hunter x Hunter', $hxh[0]);

        $queries = $harness->queries('Lucky Star');
        $this->assertSame(['Lucky Star', 'lucky', 'star'], $queries);
    }

    public function test_sankavollerei_respects_rate_limit_cooldown_circuit_breaker(): void
    {
        Cache::put('sankavollerei_rl_v1', 1, 15);

        $called = 0;
        $source = new class($called) extends SankavollereiSource
        {
            public function __construct(public int &$called)
            {
                parent::__construct();
            }

            protected function fetchRaw(string $url, array $headers = []): ?string
            {
                $this->called++;

                return parent::fetchRaw($url, $headers);
            }
        };

        $this->assertSame([], $source->episodesFor(['title' => 'Lucky Star']));
        $this->assertNull($source->streamForEpisode(['title' => 'Lucky Star'], 1));
        $this->assertSame(0, $called);
        $this->assertSame('http_429', $source->lastError());

        Cache::forget('sankavollerei_rl_v1');
    }
}
