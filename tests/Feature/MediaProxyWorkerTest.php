<?php

namespace Tests\Feature;

use App\Services\Anime\AnimeProxyService;
use Tests\TestCase;

class MediaProxyWorkerTest extends TestCase
{
    public function test_anime_proxy_service_uses_local_routes_when_worker_is_unset(): void
    {
        config()->set('services.media_proxy.url', '');
        config()->set('services.media_proxy.secret', '');

        $service = app(AnimeProxyService::class);

        $this->assertNull($service->externalProxyUrl());
        $this->assertStringContainsString('/anime/proxy/segment', $service->segmentProxyUrl('https://cdn.example.com/1.ts', null));
        $this->assertStringContainsString('/anime/proxy/file', $service->fileProxyUrl('https://cdn.example.com/1.mp4', null, 'k1'));
        $this->assertStringContainsString('/anime/proxy/playlist', $service->playlistProxyUrl('https://cdn.example.com/m.m3u8', null, 'k1'));
        $this->assertStringContainsString('/anime/proxy/subtitle', $service->subtitleProxyUrl('https://cdn.example.com/s.vtt', null, 'k1', 0));
        $this->assertNull($service->externalImageProxyUrl('https://uploads.mangadex.org/data/1.jpg'));
    }

    public function test_anime_proxy_service_routes_to_cloudflare_worker_when_configured(): void
    {
        config()->set('services.media_proxy.url', 'https://bibliocore-media-proxy.example.workers.dev/');
        config()->set('services.media_proxy.secret', 'shared-worker-secret-1234567890');

        $service = app(AnimeProxyService::class);

        $segUrl = $service->segmentProxyUrl('https://cdn.example.com/1.ts', 'https://ref.example.com/');
        $fileUrl = $service->fileProxyUrl('https://cdn.example.com/1.mp4', 'https://ref.example.com/', 'k1');
        $plUrl = $service->playlistProxyUrl('https://cdn.example.com/m.m3u8', 'https://ref.example.com/', 'k1');
        $subUrl = $service->subtitleProxyUrl('https://cdn.example.com/s.vtt', 'https://ref.example.com/', 'k1', 0);
        $imgUrl = $service->externalImageProxyUrl('https://uploads.mangadex.org/data/1.jpg');

        $this->assertStringStartsWith('https://bibliocore-media-proxy.example.workers.dev/segment?t=', $segUrl);
        $this->assertStringStartsWith('https://bibliocore-media-proxy.example.workers.dev/file?t=', $fileUrl);
        $this->assertStringStartsWith('https://bibliocore-media-proxy.example.workers.dev/playlist?t=', $plUrl);
        $this->assertStringStartsWith('https://bibliocore-media-proxy.example.workers.dev/subtitle?t=', $subUrl);
        $this->assertStringStartsWith('https://bibliocore-media-proxy.example.workers.dev/image?t=', (string) $imgUrl);

        // Verify signature matches expected HMAC-SHA256 format with MEDIA_PROXY_SECRET
        parse_str((string) parse_url($segUrl, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('t', $query);
        [$b64, $sig] = explode('.', $query['t'], 2);
        $expectedSig = substr(hash_hmac('sha256', $b64, 'shared-worker-secret-1234567890'), 0, 24);
        $this->assertSame($expectedSig, $sig);
    }

    public function test_file_proxy_bypasses_cloudflare_worker_for_pixeldrain(): void
    {
        config()->set('services.media_proxy.url', 'https://bibliocore-media-proxy.example.workers.dev/');
        config()->set('services.media_proxy.secret', 'shared-worker-secret-1234567890');

        $service = app(AnimeProxyService::class);
        $pixeldrainFile = $service->fileProxyUrl('https://pixeldrain.com/api/file/ufLXYVtA', null, 'k1');

        $this->assertStringContainsString('/anime/proxy/file?t=', $pixeldrainFile);
        $this->assertStringNotContainsString('bibliocore-media-proxy.example.workers.dev', $pixeldrainFile);
    }

    public function test_manga_image_fallback_redirects_to_worker_when_configured(): void
    {
        config()->set('services.media_proxy.url', 'https://bibliocore-media-proxy.example.workers.dev');
        config()->set('services.media_proxy.secret', 'shared-worker-secret-1234567890');

        $response = $this->get('/manga/proxy/image?url=' . urlencode('https://uploads.mangadex.org/data/abc/1.jpg') . '&fallback=1');

        $response->assertStatus(302);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://bibliocore-media-proxy.example.workers.dev/image?t=', $location);
    }

    public function test_segment_proxy_preserves_binary_mpeg_ts_disguised_as_txt(): void
    {
        $binaryTs = "\x47\x40\x00\x1D\x00\x00\xB0\x0A\r\n\x47\x41\x00\x10";
        $segmentUrl = 'https://nekotube.cc/anime/abc/seg-286-f2-v1-a1.txt?mod=1';

        $proxy = \Mockery::mock(AnimeProxyService::class)->makePartial();
        $proxy->shouldReceive('fetchRemote')
            ->once()
            ->with($segmentUrl, 'https://megaplay.buzz/')
            ->andReturn($binaryTs);
        $this->app->instance(AnimeProxyService::class, $proxy);

        $token = $proxy->signPayload([
            'u' => $segmentUrl,
            'r' => 'https://megaplay.buzz/',
        ]);

        $response = $this->get('/anime/proxy/segment?t=' . urlencode($token));

        $response->assertOk();
        $this->assertSame($binaryTs, $response->getContent());
        $this->assertStringNotContainsString('WEBVTT', $response->getContent());
    }
}
