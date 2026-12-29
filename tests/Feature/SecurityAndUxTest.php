<?php

use App\Services\Anime\AnimeProxyService;
use App\Services\Manga\MangaService;
use App\Services\Security\SafeUrlGuard;
use Illuminate\Support\Facades\Cache;

test('SafeUrlGuard blocks private, loopback, metadata, and non-http URLs', function () {
    expect(SafeUrlGuard::isSafe('http://127.0.0.1/secret'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('http://localhost/admin'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('http://169.254.169.254/latest/meta-data/'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('http://10.0.0.1/internal'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('http://[::1]/loopback'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('file:///etc/passwd'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('gopher://127.0.0.1:6379/'))->toBeFalse();
    expect(SafeUrlGuard::isSafe('http://service.internal/api'))->toBeFalse();
});

test('AnimeProxyService signs, verifies, and rejects expired or tampered tokens', function () {
    $proxy = app(AnimeProxyService::class);

    $validToken = $proxy->signPayload(['u' => 'https://example.com/master.m3u8', 'r' => null]);
    $decoded = $proxy->verifyPayload($validToken);
    expect($decoded)->not->toBeNull();
    expect($decoded['u'])->toBe('https://example.com/master.m3u8');

    // Tampered signature must fail
    expect($proxy->verifyPayload($validToken . 'x'))->toBeNull();

    // Expired token must fail
    $expiredToken = $proxy->signPayload([
        'u' => 'https://example.com/master.m3u8',
        'exp' => time() - 10,
    ]);
    expect($proxy->verifyPayload($expiredToken))->toBeNull();
});

test('readPath query parameter rejects untrusted hosts and does not poison chapter cache', function () {
    $evil = base64_encode('http://169.254.169.254/latest/meta-data/');
    $chapterId = 'kmd_poison_test_1';

    Cache::forget("kmd_url_{$chapterId}");

    $this->mock(MangaService::class, function ($mock) {
        $mock->shouldReceive('getChapterPages')->andReturn(null);
        $mock->shouldReceive('getDetail')->andReturn(null);
    });

    $response = $this->get("/manga/al_1/chapter/{$chapterId}/pages-json?p=" . urlencode($evil));
    $response->assertStatus(404);
    expect(Cache::has("kmd_url_{$chapterId}"))->toBeFalse();
});

test('warm and diag endpoints fail closed when WARM_TOKEN is missing outside local env', function () {
    $prevEnv = $_ENV['WARM_TOKEN'] ?? null;
    $prevServer = $_SERVER['WARM_TOKEN'] ?? null;
    unset($_ENV['WARM_TOKEN'], $_SERVER['WARM_TOKEN']);
    putenv('WARM_TOKEN');

    try {
        $this->get('/warm')->assertStatus(403);
        $this->get('/warm/diag')->assertStatus(403);
    } finally {
        if ($prevEnv !== null) {
            $_ENV['WARM_TOKEN'] = $prevEnv;
        }
        if ($prevServer !== null) {
            $_SERVER['WARM_TOKEN'] = $prevServer;
        }
    }
});

test('manga homepage live search points view-all link to root query route', function () {
    $this->mock(MangaService::class, function ($mock) {
        $mock->shouldReceive('getPopular')->andReturn([
            'data' => [],
            'total' => 0,
            'totalPages' => 1,
        ]);
        $mock->shouldReceive('getGenres')->andReturn([]);
    });

    $response = $this->get('/');
    $response->assertOk();
    $response->assertSee("'/?q='", false);
    $response->assertDontSee("'/manga?q='", false);
});

test('unknown route renders custom branded 404 page', function () {
    $response = $this->get('/this-route-definitely-does-not-exist-xyz');
    $response->assertStatus(404);
    $response->assertSee('Page not found');
    $response->assertSee('Browse Manga');
    $response->assertSee('Browse Anime');
});

test('modes json returns only available modes for an anime episode', function () {
    $this->mock(\App\Services\Anime\AnimeService::class, function ($mock) {
        $mock->shouldReceive('getDetail')->with('al_999')->andReturn([
            'id' => 'al_999',
            'anilistId' => 999,
            'title' => 'Test Anime',
        ]);
    });

    $this->mock(\App\Services\Anime\AnimeStreamProvider::class, function ($mock) {
        $mock->shouldReceive('modes')->andReturn([
            ['id' => '', 'label' => 'Standard', 'lang' => null, 'hardSub' => false],
            ['id' => 'animeheaven', 'label' => 'Burned-in · EN', 'lang' => 'en', 'hardSub' => true],
            ['id' => 'id', 'label' => 'Burned-in · ID', 'lang' => 'id', 'hardSub' => true],
        ]);
        $mock->shouldReceive('availableModes')->once()->andReturn([
            ['id' => '', 'label' => 'Standard', 'lang' => null, 'hardSub' => false],
        ]);
    });

    $response = $this->getJson('/anime/al_999/modes.json?n=1');
    $response->assertOk();
    $response->assertJsonCount(1, 'modes');
    $response->assertJsonPath('modes.0.label', 'Standard');
});
