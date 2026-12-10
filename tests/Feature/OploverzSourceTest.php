<?php

use App\Services\Anime\AnimeExtraSources;
use App\Services\Anime\AnimeStreamProvider;
use App\Services\Anime\OploverzSource;
use Illuminate\Support\Facades\Cache;

class FakeOploverzSource extends OploverzSource
{
    /** @var array<string, string> */
    public array $responses = [];

    public function __construct(array $responses = [])
    {
        parent::__construct();
        $this->base = 'https://oploverz.am';
        $this->responses = $responses;
    }

    protected function fetch(string $url, array $headers = []): ?string
    {
        return $this->responses[$url] ?? null;
    }
}

beforeEach(function () {
    Cache::flush();
});

test('OploverzSource resolves series episodes and skips specials/OVAs', function () {
    $source = new FakeOploverzSource([
        'https://oploverz.am/?s=Sousou%20no%20Frieren' => <<<'HTML'
            <a href="https://oploverz.am/anime/sousou-no-frieren-season-2/" title="Sousou no Frieren Season 2">S2</a>
            <a href="https://oploverz.am/anime/sousou-no-frieren/" title="Sousou no Frieren">S1</a>
        HTML,
        'https://oploverz.am/anime/sousou-no-frieren/' => <<<'HTML'
            <a href="https://oploverz.am/sousou-no-frieren-episode-1-subtitle-indonesia/">Ep 1</a>
            <a href="https://oploverz.am/sousou-no-frieren-episode-2-subtitle-indonesia/">Ep 2</a>
            <a href="https://oploverz.am/sousou-no-frieren-ova-episode-1-subtitle-indonesia/">OVA</a>
        HTML,
    ]);

    $eps = $source->episodesFor(['title' => 'Sousou no Frieren']);

    expect($eps)->toHaveCount(2);
    expect($eps[0]['id'])->toBe('op|sousou-no-frieren|1');
    expect($eps[1]['number'])->toBe(2);
});

test('OploverzSource extracts direct GoogleVideo MP4 from base64 blogger option', function () {
    $bloggerUrl = 'https://www.blogger.com/video.g?token=FAKE_TOKEN';
    $iframeEncoded = base64_encode('<iframe src="' . $bloggerUrl . '"></iframe>');

    $source = new FakeOploverzSource([
        'https://oploverz.am/?s=Sousou%20no%20Frieren' => '<a href="https://oploverz.am/anime/sousou-no-frieren/" title="Sousou no Frieren">S1</a>',
        'https://oploverz.am/anime/sousou-no-frieren/' => '<a href="https://oploverz.am/sousou-no-frieren-episode-1-subtitle-indonesia/">Ep 1</a>',
        'https://oploverz.am/sousou-no-frieren-episode-1-subtitle-indonesia/' => '<select><option value="' . $iframeEncoded . '">google v2</option></select>',
        $bloggerUrl => '{"itag":22,"url":"https://rr1.googlevideo.com/videoplayback?id=abc","qualityLabel":"720p"}',
    ]);

    $stream = $source->streamForEpisode(['title' => 'Sousou no Frieren'], 1);

    expect($stream)->not->toBeNull();
    expect($stream['kind'])->toBe('mp4');
    expect($stream['provider'])->toBe('oploverz');
    expect($stream['hard_sub'])->toBeTrue();
    expect($stream['hard_sub_lang'])->toBe('id');
    expect($stream['proxy_file'])->toBeTrue();
    expect($stream['sources'][0]['url'])->toBe('https://rr1.googlevideo.com/videoplayback?id=abc');
    expect($stream['sources'][0]['quality'])->toBe('720p');
});

test('OploverzSource fails soft for unknown titles', function () {
    $source = new FakeOploverzSource([
        'https://oploverz.am/?s=Definitely%20Unknown%20Title' => '<html><body>No results</body></html>',
    ]);

    expect($source->episodesFor(['title' => 'Definitely Unknown Title']))->toBe([]);
    expect($source->streamForEpisode(['title' => 'Definitely Unknown Title'], 1))->toBeNull();
});

test('AnimeStreamProvider routes op prefix back to OploverzSource', function () {
    $bloggerUrl = 'https://www.blogger.com/video.g?token=ROUTE_TEST';
    $iframeEncoded = base64_encode('<iframe src="' . $bloggerUrl . '"></iframe>');

    $oploverz = new FakeOploverzSource([
        'https://oploverz.am/anime/sousou-no-frieren/' => '<a href="https://oploverz.am/sousou-no-frieren-episode-1-subtitle-indonesia/">Ep 1</a>',
        'https://oploverz.am/sousou-no-frieren-episode-1-subtitle-indonesia/' => '<option value="' . $iframeEncoded . '">google v2</option>',
        $bloggerUrl => '{"itag":22,"url":"https://rr1.googlevideo.com/videoplayback?id=route","qualityLabel":"720p"}',
    ]);

    $extra = new AnimeExtraSources(oploverz: $oploverz);
    $provider = new AnimeStreamProvider($extra);

    $stream = $provider->getStream('op|sousou-no-frieren|1');

    expect($stream)->not->toBeNull();
    expect($stream['provider'])->toBe('oploverz');
    expect($stream['sources'][0]['url'])->toBe('https://rr1.googlevideo.com/videoplayback?id=route');
});

test('OploverzSource does not pick Season 2 when Season 1 is requested', function () {
    $source = new FakeOploverzSource([
        'https://oploverz.am/?s=Kaguya-sama' => <<<'HTML'
            <a href="https://oploverz.am/anime/kaguya-sama-season-2/" title="Kaguya-sama Season 2">S2</a>
            <a href="https://oploverz.am/anime/kaguya-sama-ova/" title="Kaguya-sama OVA">OVA</a>
        HTML,
        'https://oploverz.am/anime/kaguya-sama-season-2/' => '<a href="https://oploverz.am/kaguya-sama-season-2-episode-1/">Ep 1</a>',
    ]);

    expect($source->episodesFor(['title' => 'Kaguya-sama']))->toBe([]);
});
