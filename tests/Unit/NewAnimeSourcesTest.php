<?php

namespace Tests\Unit;

use App\Services\Anime\AnimeGGSource;
use App\Services\Anime\AnoBoySource;
use App\Services\Anime\Concerns\ResolvesVideoEmbeds;
use App\Services\Anime\ZokoAnimeSource;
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
}
