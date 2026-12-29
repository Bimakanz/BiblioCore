<?php

namespace App\Services\Anime;

use App\Services\Security\SafeUrlGuard;
use Illuminate\Support\Facades\Cache;

/**
 * Stateless HMAC-signed proxy utilities for HLS playlists, segments, subtitles,
 * and range-capable MP4 streaming across serverless containers.
 */
class AnimeProxyService
{
    /** Largest slice the MP4 proxy streams in one request (2 MiB, under Vercel's 4.5 MB cap). */
    public const FILE_CHUNK = 2 * 1024 * 1024;

    /** Default lifetime (seconds) for HMAC-signed stateless proxy URLs (12 hours). */
    public const PROXY_TOKEN_TTL = 43200;

    /** MP4 hosts that block Cloudflare Worker egress IPs (403/429/502). */
    protected const WORKER_BLOCKED_FILE_HOSTS = ['pixeldrain.com'];

    /**
     * External Cloudflare Worker base URL when MEDIA_PROXY_URL is configured
     * with a signing secret (returns null when disabled).
     */
    public function externalProxyUrl(): ?string
    {
        $url = rtrim((string) config('services.media_proxy.url', ''), '/');
        if ($url === '' || ! str_starts_with($url, 'http')) {
            return null;
        }

        return $url;
    }

    /**
     * Signing secret for external worker tokens (falls back to APP_KEY if unset).
     */
    protected function externalSigningKey(): string
    {
        $secret = (string) config('services.media_proxy.secret', '');

        return $secret !== '' ? $secret : (string) config('app.key');
    }

    /**
     * Build an HMAC-signed, URL-safe token with expiry so proxy URLs work across stateless Vercel lambdas.
     *
     * @param  array<string, mixed>  $payload
     */
    public function signPayload(array $payload, int $ttl = self::PROXY_TOKEN_TTL, ?string $secret = null): string
    {
        if (! isset($payload['exp'])) {
            // Quantize expiry to 6-hour buckets so identical upstream URLs yield
            // stable tokens across requests and hit CDN edge caches.
            $bucket = 21600;
            $payload['exp'] = (int) (ceil(time() / $bucket) * $bucket) + max($bucket, $ttl);
        }
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $b64 = rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
        $key = $secret !== null && $secret !== '' ? $secret : (string) config('app.key');
        $sig = substr(hash_hmac('sha256', $b64, $key), 0, 24);

        return $b64 . '.' . $sig;
    }

    /**
     * Verify an HMAC-signed proxy token; returns null if missing, tampered, or expired.
     * Accepts tokens signed with APP_KEY or MEDIA_PROXY_SECRET (for worker fallback).
     *
     * @return array<string, mixed>|null
     */
    public function verifyPayload(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $keys = array_filter([
            (string) config('app.key'),
            (string) config('services.media_proxy.secret', ''),
        ], fn (string $k) => $k !== '');

        $valid = false;
        foreach ($keys as $key) {
            $expected = substr(hash_hmac('sha256', $parts[0], $key), 0, 24);
            if (hash_equals($expected, $parts[1])) {
                $valid = true;
                break;
            }
        }
        if (! $valid) {
            return null;
        }
        $raw = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return null;
        }
        if (isset($data['exp']) && is_numeric($data['exp']) && (int) $data['exp'] < time()) {
            return null;
        }

        return $data;
    }

    /**
     * Rewrite an HLS playlist so nested playlists, segments, and encryption keys
     * route through our stateless signed proxy endpoints.
     */
    public function rewritePlaylist(string $content, string $baseUrl, ?string $referer): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = explode("\n", $normalized);
        $nextLineIsVariantPlaylist = false;

        foreach ($lines as &$line) {
            $trim = trim($line);
            if ($trim === '') {
                continue;
            }
            if ($trim[0] !== '#') {
                $absolute = $this->resolveUrl($baseUrl, $trim);
                $isPlaylist = $nextLineIsVariantPlaylist || str_contains($absolute, '.m3u8');
                $nextLineIsVariantPlaylist = false;
                $line = $isPlaylist
                    ? $this->playlistProxyUrl($absolute, $referer)
                    : $this->segmentProxyUrl($absolute, $referer);
            } else {
                if (str_starts_with($trim, '#EXT-X-STREAM-INF:') || str_starts_with($trim, '#EXT-X-I-FRAME-STREAM-INF:')) {
                    $nextLineIsVariantPlaylist = str_starts_with($trim, '#EXT-X-STREAM-INF:');
                } else {
                    $nextLineIsVariantPlaylist = false;
                }

                if (str_contains($trim, 'URI="')) {
                    $isKeyOrMap = str_starts_with($trim, '#EXT-X-KEY:') || str_starts_with($trim, '#EXT-X-MAP:');
                    $isMediaPlaylist = str_starts_with($trim, '#EXT-X-MEDIA:')
                        && (str_contains($trim, 'TYPE=AUDIO') || str_contains($trim, 'TYPE=SUBTITLES'));

                    $line = preg_replace_callback('/URI="([^"]+)"/', function ($m) use ($baseUrl, $referer, $isKeyOrMap, $isMediaPlaylist) {
                        $absolute = $this->resolveUrl($baseUrl, $m[1]);
                        if (! $isKeyOrMap && ($isMediaPlaylist || str_contains($absolute, '.m3u8'))) {
                            return 'URI="' . $this->playlistProxyUrl($absolute, $referer) . '"';
                        }

                        return 'URI="' . $this->segmentProxyUrl($absolute, $referer) . '"';
                    }, $line);
                }
            }
        }
        unset($line);

        return implode("\n", $lines);
    }

    /** Return a stateless HMAC-signed proxy URL for an HLS playlist. */
    public function playlistProxyUrl(string $absolute, ?string $referer, ?string $proxyKey = null): string
    {
        $worker = $this->externalProxyUrl();
        if ($worker !== null) {
            $token = $this->signPayload(['u' => $absolute, 'r' => $referer], self::PROXY_TOKEN_TTL, $this->externalSigningKey());

            return $worker . '/playlist?t=' . rawurlencode($token);
        }

        $params = ['t' => $this->signPayload(['u' => $absolute, 'r' => $referer])];
        if ($proxyKey !== null) {
            $params['k'] = $proxyKey;
        }

        return route('anime.proxy.playlist', $params);
    }

    /** Return a stateless HMAC-signed proxy URL for a segment or encryption key. */
    public function segmentProxyUrl(string $absolute, ?string $referer): string
    {
        $worker = $this->externalProxyUrl();
        if ($worker !== null) {
            $token = $this->signPayload(['u' => $absolute, 'r' => $referer], self::PROXY_TOKEN_TTL, $this->externalSigningKey());

            return $worker . '/segment?t=' . rawurlencode($token);
        }

        $segToken = $this->signPayload([
            'u' => $absolute,
            'r' => $referer,
        ]);

        return route('anime.proxy.segment', ['t' => $segToken]);
    }

    /** Whether an MP4 host is known to block Cloudflare Worker egress IPs. */
    protected function isWorkerBlockedFileHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        foreach (self::WORKER_BLOCKED_FILE_HOSTS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                return true;
            }
        }

        return false;
    }

    /** Return a stateless HMAC-signed local proxy URL for a range-streamed MP4 file. */
    public function localFileProxyUrl(string $absolute, ?string $referer, ?string $cacheKey = null): string
    {
        $params = ['t' => $this->signPayload(['u' => $absolute, 'r' => $referer])];
        if ($cacheKey !== null) {
            $params['k'] = $cacheKey;
        }

        return route('anime.proxy.file', $params);
    }

    /** Return a stateless HMAC-signed proxy URL for a range-streamed MP4 file. */
    public function fileProxyUrl(string $absolute, ?string $referer, ?string $cacheKey = null): string
    {
        $worker = $this->externalProxyUrl();
        if ($worker !== null && ! $this->isWorkerBlockedFileHost($absolute)) {
            $token = $this->signPayload(['u' => $absolute, 'r' => $referer], self::PROXY_TOKEN_TTL, $this->externalSigningKey());

            return $worker . '/file?t=' . rawurlencode($token);
        }

        return $this->localFileProxyUrl($absolute, $referer, $cacheKey);
    }

    /** Return a stateless HMAC-signed proxy URL for a VTT subtitle track. */
    public function subtitleProxyUrl(string $absolute, ?string $referer, ?string $proxyKey = null, ?int $idx = null): string
    {
        $worker = $this->externalProxyUrl();
        if ($worker !== null) {
            $token = $this->signPayload(['u' => $absolute, 'r' => $referer], self::PROXY_TOKEN_TTL, $this->externalSigningKey());

            return $worker . '/subtitle?t=' . rawurlencode($token);
        }

        $params = ['t' => $this->signPayload(['u' => $absolute, 'r' => $referer])];
        if ($proxyKey !== null) {
            $params['k'] = $proxyKey;
        }
        if ($idx !== null) {
            $params['idx'] = $idx;
        }

        return route('anime.proxy.subtitle', $params);
    }

    /** Return a stateless HMAC-signed external worker URL for a manga fallback image (null when disabled). */
    public function externalImageProxyUrl(string $absolute, ?string $referer = null): ?string
    {
        $worker = $this->externalProxyUrl();
        if ($worker === null) {
            return null;
        }

        $token = $this->signPayload(['u' => $absolute, 'r' => $referer], self::PROXY_TOKEN_TTL, $this->externalSigningKey());

        return $worker . '/image?t=' . rawurlencode($token);
    }

    public function resolveUrl(string $base, string $relative): string
    {
        if (str_starts_with($relative, 'http://') || str_starts_with($relative, 'https://')) {
            return $relative;
        }
        $parts = parse_url($base);
        $scheme = $parts['scheme'] ?? 'https';
        if (str_starts_with($relative, '//')) {
            return $scheme . ':' . $relative;
        }
        $root = $scheme . '://' . ($parts['host'] ?? '');
        if (isset($parts['port'])) {
            $root .= ':' . $parts['port'];
        }
        if (str_starts_with($relative, '/')) {
            return $root . $relative;
        }
        $basePath = (string) ($parts['path'] ?? '');
        $lastSlash = strrpos($basePath, '/');
        $dir = $lastSlash === false ? '/' : substr($basePath, 0, $lastSlash + 1);

        // Normalize dot segments (./ and ../) in the path portion while keeping query/fragment intact.
        [$relPath, $suffix] = array_pad(preg_split('/(?=[?#])/', $relative, 2), 2, '');
        $segments = explode('/', $dir . $relPath);
        $resolved = [];
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($resolved);
            } else {
                $resolved[] = $seg;
            }
        }

        return $root . '/' . implode('/', $resolved) . $suffix;
    }

    /**
     * Total size and range support, learned with a two-byte request so the
     * proxy can answer Content-Length/Content-Range before streaming.
     *
     * @param  array<string, mixed>  $entry
     * @return array{0: int, 1: bool} [total bytes (0 when unknown), supports ranges]
     */
    public function probeFile(array $entry): array
    {
        $cacheKey = 'anime_file_meta_' . md5((string) $entry['url']);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['total'], $cached['ranges'])) {
            return [(int) $cached['total'], (bool) $cached['ranges']];
        }

        if (! SafeUrlGuard::isSafe((string) $entry['url'])) {
            return [0, false];
        }

        $headers = ['Accept: */*'];
        if (! empty($entry['referer'])) {
            $headers[] = 'Referer: ' . $entry['referer'];
        }
        $headers[] = 'Range: bytes=0-1';

        $response = [];
        $status = 0;
        $ch = curl_init((string) $entry['url']);
        SafeUrlGuard::applySafeCurlOptions($ch);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$response, &$status) {
                $trim = trim($line);
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $trim, $m)) {
                    $status = (int) $m[1];
                    $response = [];
                } elseif (str_contains($trim, ':')) {
                    [$name, $value] = explode(':', $trim, 2);
                    $response[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);
        curl_exec($ch);
        curl_close($ch);

        if ($status === 206 && preg_match('#bytes\s+\d+-\d+/(\d+)#i', (string) ($response['content-range'] ?? ''), $m)) {
            $result = [(int) $m[1], true];
        } elseif ($status === 200 && isset($response['content-length'])) {
            $result = [(int) $response['content-length'], false];
        } else {
            return [0, false];
        }

        Cache::put($cacheKey, ['total' => $result[0], 'ranges' => $result[1]], 21600);

        return $result;
    }

    /**
     * @return array{0: int|null, 1: int, 2: int} [start (null when unsatisfiable), end, status]
     */
    public function fileBounds(string $range, int $total): array
    {
        if ($total <= 0) {
            return [0, 0, 200];
        }

        if (preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $start = max(0, $total - (int) $m[2]);
                $end = $total - 1;
            } else {
                $start = (int) $m[1];
                $end = $m[2] === '' ? $total - 1 : min((int) $m[2], $total - 1);
            }

            if ($start >= $total || $start > $end) {
                return [null, 0, 416];
            }

            return [$start, $end, 206];
        }

        return [0, $total - 1, 200];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public function streamFile(array $entry, ?string $range): void
    {
        if (! SafeUrlGuard::isSafe((string) $entry['url'])) {
            return;
        }

        $headers = ['Accept: */*'];
        if (! empty($entry['referer'])) {
            $headers[] = 'Referer: ' . $entry['referer'];
        }
        if ($range !== null) {
            $headers[] = 'Range: ' . $range;
        }

        $ch = curl_init((string) $entry['url']);
        SafeUrlGuard::applySafeCurlOptions($ch);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 60,
            CURLOPT_BUFFERSIZE => 65536,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) {
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();

                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        curl_close($ch);
    }

    /**
     * Cheap liveness check for a hard-subtitled MP4: HEAD first, then a small
     * ranged GET for CDNs that reject HEAD.
     */
    public function mp4Reachable(string $url, ?string $referer = null): bool
    {
        if (! SafeUrlGuard::isSafe($url)) {
            return false;
        }

        foreach ([true, false] as $headOnly) {
            $ch = curl_init($url);
            SafeUrlGuard::applySafeCurlOptions($ch);
            curl_setopt($ch, CURLOPT_NOBODY, $headOnly);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
            $headers = $headOnly ? [] : ['Accept: video/*,*/*'];
            if ($referer !== null && $referer !== '') {
                $headers[] = 'Referer: ' . $referer;
            }
            if (! empty($headers)) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if (! $headOnly) {
                curl_setopt($ch, CURLOPT_RANGE, '0-1024');
            }
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
            curl_close($ch);

            if (in_array($code, [200, 206], true)) {
                // Reject HTML/JSON error or challenge pages masquerading as 200 OK
                if ($contentType !== '' && (
                    str_contains($contentType, 'text/html')
                    || str_contains($contentType, 'application/xhtml')
                    || str_contains($contentType, 'application/json')
                    || str_contains($contentType, 'text/plain')
                )) {
                    return false;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Parallel liveness check for multiple MP4 quality candidates using one
     * ranged GET wave (bytes=0-1024) instead of sequential HEAD + GET loops.
     *
     * @param  array<string, array{url: string, referer: ?string}>  $candidates
     * @return array<string, bool>
     */
    public function mp4ReachableBatch(array $candidates): array
    {
        if (empty($candidates)) {
            return [];
        }

        $results = [];
        $multi = curl_multi_init();
        $handles = [];

        foreach ($candidates as $sig => $entry) {
            $url = (string) ($entry['url'] ?? '');
            $referer = $entry['referer'] ?? null;
            if ($url === '' || ! SafeUrlGuard::isSafe($url)) {
                $results[$sig] = false;
                continue;
            }

            $ch = curl_init($url);
            SafeUrlGuard::applySafeCurlOptions($ch);
            $headers = ['Accept: video/*,*/*'];
            if (is_string($referer) && $referer !== '') {
                $headers[] = 'Referer: ' . $referer;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_RANGE => '0-1024',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                CURLOPT_HTTPHEADER => $headers,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$sig] = $ch;
        }

        if (! empty($handles)) {
            $running = null;
            $deadline = microtime(true) + 4.2;
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running && microtime(true) < $deadline) {
                    curl_multi_select($multi, 0.15);
                }
            } while ($running && microtime(true) < $deadline && $status === CURLM_OK);

            foreach ($handles as $sig => $ch) {
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $contentType = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);

                if (in_array($code, [200, 206], true)) {
                    $isFakeErrorPage = $contentType !== '' && (
                        str_contains($contentType, 'text/html')
                        || str_contains($contentType, 'application/xhtml')
                        || str_contains($contentType, 'application/json')
                        || str_contains($contentType, 'text/plain')
                    );
                    $results[$sig] = ! $isFakeErrorPage;
                } else {
                    $results[$sig] = false;
                }
            }
        }

        curl_multi_close($multi);

        return $results;
    }

    public function fetchRemote(string $url, ?string $referer = null, int $timeout = 20): ?string
    {
        if (! SafeUrlGuard::isSafe($url)) {
            return null;
        }

        $headers = ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'];
        if ($referer) {
            $headers[] = 'Referer: ' . $referer;
            $refParts = parse_url($referer);
            if (! empty($refParts['scheme']) && ! empty($refParts['host'])) {
                $headers[] = 'Origin: ' . $refParts['scheme'] . '://' . $refParts['host'];
            }
        }

        $ch = curl_init($url);
        SafeUrlGuard::applySafeCurlOptions($ch);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, max(2, $timeout)));
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_ENCODING, '');
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($res === false || $code >= 400) ? null : $res;
    }
}
