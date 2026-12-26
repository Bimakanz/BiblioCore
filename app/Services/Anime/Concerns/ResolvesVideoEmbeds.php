<?php

namespace App\Services\Anime\Concerns;

/**
 * Shared direct-MP4 / HLS extractors for anime mirrors that wrap direct
 * video files inside Blogger, YourUpload, Pixeldrain, OK.ru, Xtwap, or
 * Dean-Edwards packed JS players (StreamWish / VidHide / FileLions / Mp4upload).
 */
trait ResolvesVideoEmbeds
{
    /**
     * Extract direct GoogleVideo MP4 sources from a Blogger video.g player URL.
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer?: ?string}>
     */
    protected function extractBloggerMp4s(string $bloggerUrl, callable $fetcher): array
    {
        $html = $fetcher($bloggerUrl, []);
        if ($html === null || $html === '') {
            return [];
        }

        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace(['\\u003d', '\\u0026', '\\/', '\\"'], ['=', '&', '/', '"'], $decoded);

        $formats = [];
        if (preg_match_all(
            '#\{"itag":(\d+),"url":"(https://[^"]*googlevideo\.com/videoplayback\?[^"]+)"[^}]*"qualityLabel":"([^"]+)"#i',
            $decoded,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $row) {
                $url = trim((string) $row[2]);
                $quality = strtolower(trim((string) $row[3]));
                if ($url !== '') {
                    $formats[$url] = $quality !== '' ? $quality : $this->bloggerItagQuality((int) $row[1]);
                }
            }
        }

        // Fallback when Blogger omits qualityLabel or reorders JSON fields:
        // extract every googlevideo stream and map quality via its itag parameter.
        if (preg_match_all(
            '#https://[^"\'\\\\\s]+googlevideo\.com/videoplayback\?[^"\'\\\\\s]+#i',
            $decoded,
            $urlMatches
        )) {
            foreach ($urlMatches[0] as $rawUrl) {
                $url = trim((string) $rawUrl);
                if ($url === '' || isset($formats[$url])) {
                    continue;
                }
                $itag = 0;
                if (preg_match('/[?&]itag=(\d+)/i', $url, $im)) {
                    $itag = (int) $im[1];
                }
                $formats[$url] = $this->bloggerItagQuality($itag);
            }
        }

        if (empty($formats)) {
            return [];
        }

        $out = [];
        $seenQualities = [];
        foreach ($formats as $url => $quality) {
            // Avoid duplicate identical quality labels when Blogger repeats streams
            if (isset($seenQualities[$quality])) {
                continue;
            }
            $seenQualities[$quality] = true;
            $out[] = [
                'url' => $url,
                'quality' => $quality,
                'isM3U8' => false,
                'referer' => null,
            ];
        }

        usort($out, fn ($a, $b) => $this->embedQualityRank($b['quality']) <=> $this->embedQualityRank($a['quality']));

        return $out;
    }

    protected function bloggerItagQuality(int $itag): string
    {
        return match ($itag) {
            37, 137, 248 => '1080p',
            22, 136, 247 => '720p',
            59, 78, 135, 244 => '480p',
            18, 134, 243 => '360p',
            default => '360p',
        };
    }

    /**
     * Extract direct MP4 source from a YourUpload embed URL.
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array{url: string, quality: string, isM3U8: bool, referer: string}|null
     */
    protected function extractYourUploadMp4(string $embedUrl, string $referer, callable $fetcher, string $quality = '720p'): ?array
    {
        $html = $fetcher($embedUrl, ['Referer: '.$referer]);
        if ($html === null || $html === '') {
            return null;
        }

        if (! preg_match('#\bfile\s*:\s*[\'"](https?://[^\'"]+\.mp4(?:\?[^\'"]*)?)[\'"]#i', $html, $m)) {
            return null;
        }

        $mp4 = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($mp4 === '') {
            return null;
        }

        return [
            'url' => $mp4,
            'quality' => $quality !== '' ? $quality : '720p',
            'isM3U8' => false,
            'referer' => 'https://www.yourupload.com/',
        ];
    }

    /**
     * Rewrite a Pixeldrain share/embed URL into its direct file endpoint.
     *
     * @return array{url: string, quality: string, isM3U8: bool, referer: null}|null
     */
    protected function extractPixeldrainMp4(string $url, string $quality = '720p'): ?array
    {
        if (! preg_match('#https?://(?:www\.)?pixeldrain\.com/(?:u|e|api/file)/([A-Za-z0-9_-]{6,20})#i', $url, $m)) {
            return null;
        }

        return [
            'url' => 'https://pixeldrain.com/api/file/'.$m[1],
            'quality' => $quality !== '' ? $quality : '720p',
            'isM3U8' => false,
            'referer' => null,
        ];
    }

    /**
     * Extract signed Cloudflare R2 MP4 URL from a Filedon embed/view page
     * (Laravel Inertia `data-page` JSON `props.url`).
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array{url: string, quality: string, isM3U8: bool, referer: string}|null
     */
    protected function extractFiledonMp4(string $url, callable $fetcher, string $quality = '720p'): ?array
    {
        if (! preg_match('#https?://(?:www\.)?filedon\.co/(?:embed|view)/([A-Za-z0-9_-]{4,32})#i', $url, $m)) {
            return null;
        }

        $embedUrl = 'https://filedon.co/embed/'.$m[1];
        $html = $fetcher($embedUrl, ['Referer: https://filedon.co/']);
        if ($html === null || $html === '') {
            return null;
        }

        if (! preg_match('#data-page="([^"]+)"#i', $html, $pageMatch)) {
            return null;
        }

        $data = json_decode(html_entity_decode($pageMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        $videoUrl = trim((string) ($data['props']['url'] ?? ''));
        if ($videoUrl === '' || ! str_starts_with($videoUrl, 'http')) {
            return null;
        }

        return [
            'url' => $videoUrl,
            'quality' => $quality !== '' ? $quality : '720p',
            'isM3U8' => str_contains(strtolower($videoUrl), '.m3u8'),
            'referer' => 'https://filedon.co/',
        ];
    }

    /**
     * Follow a single `link.desustream.com/?id=...` 302 redirect to resolve a
     * direct Pixeldrain 720p/1080p MP4 endpoint.
     *
     * @return array{url: string, quality: string, isM3U8: bool, referer: null}|null
     */
    protected function extractDesustreamPixeldrain(string $redirectUrl, string $quality = '720p'): ?array
    {
        if (! str_contains(strtolower($redirectUrl), 'desustream.com/')) {
            return null;
        }

        $ch = curl_init($redirectUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        ]);
        $headers = curl_exec($ch);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);

        if ($location === '' && is_string($headers) && preg_match('/^Location:\s*(\S+)/im', $headers, $lm)) {
            $location = trim($lm[1]);
        }

        if ($location === '' || ! str_contains(strtolower($location), 'pixeldrain.com/')) {
            return null;
        }

        return $this->extractPixeldrainMp4($location, $quality);
    }

    /**
     * Extract 720p GoogleVideo MP4 (`itag=22`) from an Otakudesu OndesuHD embed page.
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer: null}>
     */
    protected function extractOndesuHdMp4s(string $embedUrl, callable $fetcher, string $referer = 'https://otakudesu.show/'): array
    {
        $html = $fetcher($embedUrl, ['Referer: '.$referer]);
        if ($html === null || $html === '') {
            return [];
        }

        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace(['\\u003d', '\\u0026', '\\/', '\\"'], ['=', '&', '/', '"'], $decoded);

        if (! preg_match_all('#https://[^"\'\\\\\s<>]+googlevideo\.com/videoplayback\?[^"\'\\\\\s<>]+#i', $decoded, $matches)) {
            return [];
        }

        $out = [];
        $seenQualities = [];
        foreach ($matches[0] as $rawUrl) {
            $u = trim((string) $rawUrl);
            if ($u === '') {
                continue;
            }
            $itag = 0;
            if (preg_match('/[?&]itag=(\d+)/i', $u, $im)) {
                $itag = (int) $im[1];
            }
            $quality = $this->bloggerItagQuality($itag);
            if (isset($seenQualities[$quality])) {
                continue;
            }
            $seenQualities[$quality] = true;
            $out[] = [
                'url' => $u,
                'quality' => $quality,
                'isM3U8' => false,
                'referer' => null,
            ];
        }

        usort($out, fn ($a, $b) => $this->embedQualityRank($b['quality']) <=> $this->embedQualityRank($a['quality']));

        return $out;
    }

    /**
     * Extract direct HLS (.m3u8) stream from play.xtwap.top/hls.php?link=...
     * (used by AnimeIndo / Sankavollerei stream API).
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array{url: string, quality: string, isM3U8: bool, referer: string}|null
     */
    protected function extractXtwapHls(string $embedUrl, string $referer, callable $fetcher): ?array
    {
        $html = $fetcher($embedUrl, ['Referer: '.$referer]);
        if ($html === null || $html === '') {
            return null;
        }

        if (! preg_match('#(https?://[^"\'\s<>]+\.m3u8(?:\?[^"\'\s<>]*)?)#i', $html, $m)) {
            return null;
        }

        $hls = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($hls === '') {
            return null;
        }

        $parsed = parse_url($embedUrl);
        $embedOrigin = isset($parsed['scheme'], $parsed['host'])
            ? $parsed['scheme'].'://'.$parsed['host'].'/'
            : 'https://play.xtwap.top/';

        return [
            'url' => $hls,
            'quality' => 'auto',
            'isM3U8' => true,
            'referer' => $embedOrigin,
        ];
    }

    /**
     * Extract multi-quality MP4 or HLS streams from an OK.ru videoembed URL.
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array<int, array{url: string, quality: string, isM3U8: bool, referer: ?string}>
     */
    protected function extractOkRuStreams(string $embedUrl, callable $fetcher): array
    {
        if (! preg_match('#ok\.ru/(?:videoembed|video)/(\d+)#i', $embedUrl, $m)) {
            return [];
        }

        $html = $fetcher('https://ok.ru/videoembed/'.$m[1], ['Referer: https://ok.ru/']);
        if ($html === null || $html === '') {
            return [];
        }

        if (! preg_match('#data-options="([^"]+)"#i', $html, $optMatch)) {
            return [];
        }

        $options = json_decode(html_entity_decode($optMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        if (! is_array($options)) {
            return [];
        }

        $metaRaw = $options['flashvars']['metadata'] ?? null;
        $meta = is_string($metaRaw) ? json_decode($metaRaw, true) : (is_array($metaRaw) ? $metaRaw : null);
        if (! is_array($meta)) {
            return [];
        }

        $qualityMap = [
            'full' => '1080p',
            'hd' => '720p',
            'sd' => '480p',
            'low' => '360p',
            'lowest' => '240p',
            'mobile' => '144p',
        ];

        $out = [];
        foreach ((array) ($meta['videos'] ?? []) as $video) {
            if (! is_array($video)) {
                continue;
            }
            $url = trim((string) ($video['url'] ?? ''));
            $name = strtolower(trim((string) ($video['name'] ?? '')));
            if ($url === '' || ! str_starts_with($url, 'http')) {
                continue;
            }
            $out[] = [
                'url' => $url,
                'quality' => $qualityMap[$name] ?? 'auto',
                'isM3U8' => false,
                'referer' => 'https://ok.ru/',
            ];
        }

        if (empty($out) && ! empty($meta['hlsManifestUrl']) && is_string($meta['hlsManifestUrl'])) {
            $out[] = [
                'url' => trim($meta['hlsManifestUrl']),
                'quality' => 'auto',
                'isM3U8' => true,
                'referer' => 'https://ok.ru/',
            ];
        }

        usort($out, fn ($a, $b) => $this->embedQualityRank($b['quality']) <=> $this->embedQualityRank($a['quality']));

        return $out;
    }

    /**
     * Extract HLS (.m3u8) or MP4 from StreamWish / VidHide / FileLions / Mp4upload
     * embed pages using raw regex and a pure-PHP Dean Edwards p,a,c,k,e,r unpacker.
     *
     * @param  callable(string, array<int, string>): ?string  $fetcher
     * @return array{url: string, quality: string, isM3U8: bool, referer: string}|null
     */
    protected function extractPackedStream(string $embedUrl, string $referer, callable $fetcher, string $quality = '720p'): ?array
    {
        $html = $fetcher($embedUrl, ['Referer: '.$referer]);
        if ($html === null || $html === '') {
            return null;
        }

        $searchText = $html;
        $unpacked = $this->unpackPacker($html);
        if ($unpacked !== null) {
            $searchText .= "\n".$unpacked;
        }

        $parsed = parse_url($embedUrl);
        $embedOrigin = isset($parsed['scheme'], $parsed['host'])
            ? $parsed['scheme'].'://'.$parsed['host'].'/'
            : $referer;

        if (preg_match('#["\'](https?://[^"\'\s<>]+\.m3u8(?:\?[^"\'\s<>]*)?)["\']#i', $searchText, $m)) {
            return [
                'url' => trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'quality' => 'auto',
                'isM3U8' => true,
                'referer' => $embedOrigin,
            ];
        }

        if (preg_match('#(?:src|file)\s*:\s*["\'](https?://[^"\'\s<>]+\.mp4(?:\?[^"\'\s<>]*)?)["\']#i', $searchText, $m)) {
            return [
                'url' => trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'quality' => $quality !== '' ? $quality : '720p',
                'isM3U8' => false,
                'referer' => $embedOrigin,
            ];
        }

        return null;
    }

    /**
     * Pure-PHP unpacker for Dean Edwards `eval(function(p,a,c,k,e,d){...})` blocks.
     */
    protected function unpackPacker(string $html): ?string
    {
        if (! preg_match(
            '#eval\(function\(p,a,c,k,e,[dr]\)\{.*?\}\(\'((?:\\\\\'|[^\'])+)\'\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*\'((?:\\\\\'|[^\'])+)\'\.split\(\'\|\'\)#s',
            $html,
            $m
        )) {
            return null;
        }

        $payload = stripslashes($m[1]);
        $radix = max(2, min(62, (int) $m[2]));
        $count = (int) $m[3];
        $symtab = explode('|', $m[4]);

        if ($count <= 0 || count($symtab) === 0) {
            return null;
        }

        $alphabet = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $encode = static function (int $num) use ($radix, $alphabet): string {
            if ($num === 0) {
                return '0';
            }
            $res = '';
            while ($num > 0) {
                $res = $alphabet[$num % $radix].$res;
                $num = intdiv($num, $radix);
            }

            return $res;
        };

        $dict = [];
        for ($i = 0; $i < $count; $i++) {
            $token = $encode($i);
            $replacement = $symtab[$i] ?? '';
            if ($replacement !== '') {
                $dict[$token] = $replacement;
            }
        }

        return preg_replace_callback('/\b[0-9a-zA-Z]+\b/', static fn ($match) => $dict[$match[0]] ?? $match[0], $payload);
    }

    protected function embedQualityRank(string $quality): int
    {
        $q = strtolower(trim($quality));
        if (str_contains($q, '4k') || str_contains($q, '2160')) {
            return 2160;
        }
        if (preg_match('/(\d{3,4})/', $q, $m)) {
            return (int) $m[1];
        }

        return match ($q) {
            'fullhd', 'fhd' => 1080,
            'hd' => 720,
            'sd' => 480,
            'auto' => 100,
            default => 0,
        };
    }
}
