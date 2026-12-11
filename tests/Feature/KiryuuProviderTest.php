<?php

namespace Tests\Feature;

use App\Services\Manga\Providers\KiryuuProvider;
use Tests\TestCase;

class KiryuuProviderTest extends TestCase
{
    public function test_parses_chapters_and_roundtrips_stateless_chapter_ids(): void
    {
        $provider = new KiryuuProvider('https://v7.kiryuu.to');

        $html = '
            <a href="https://v7.kiryuu.to/manga/one-piece/chapter-1.147848/">Chapter 1</a>
            <a href="https://v7.kiryuu.to/manga/one-piece/chapter-10-5.147999/">Chapter 10.5</a>
            <a href="https://v7.kiryuu.to/manga/one-piece/chapter-1.147848/">Duplicate</a>
        ';

        $chapters = $provider->parseSeriesChapters($html);
        $this->assertCount(2, $chapters);
        $this->assertSame('1', $chapters[0]['chapter']);
        $this->assertSame('10.5', $chapters[1]['chapter']);
        $this->assertSame('id', $chapters[0]['language']);
        $this->assertSame('Kiryuu', $chapters[0]['provider']);

        $decoded = $provider->decodeChapterPath($chapters[0]['id']);
        $this->assertSame('/manga/one-piece/chapter-1.147848/', $decoded);
    }

    public function test_extracts_cdn_reader_images_and_skips_theme_logos(): void
    {
        $provider = new KiryuuProvider('https://v7.kiryuu.to');

        $html = '
            <img src="https://v7.kiryuu.to/wp-content/uploads/2021/05/logo-kiryuu.png" />
            <img data-src="https://cdn.kiryuu.io/ycdn/imgsc/o/one-piece/1/1.jpg" />
            <img src="https://cdn.kiryuu.io/ycdn/imgsc/o/one-piece/1/2.jpg" />
        ';

        $imgs = $provider->parseChapterImages($html);
        $this->assertSame([
            'https://cdn.kiryuu.io/ycdn/imgsc/o/one-piece/1/1.jpg',
            'https://cdn.kiryuu.io/ycdn/imgsc/o/one-piece/1/2.jpg',
        ], $imgs);
    }
}
