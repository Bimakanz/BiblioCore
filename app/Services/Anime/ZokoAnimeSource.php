<?php

namespace App\Services\Anime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * ZokoAnime: 1-call multi-quality HLS (360p/720p/1080p) resolver keyed by MAL ID.
 *
 * Endpoint:
 *   GET https://zokoanime.video/stream/mal/{malId}/{episode}/{sub|dub}
 *
 * The HTML page embeds a Base64+XOR payload (static key "otaku-embed-v1") that
 * decodes locally with zero external decryption APIs into a master HLS playlist
 * plus English VTT softsub tracks.
 */
class ZokoAnimeSource
{
    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    protected const XOR_KEY = 'otaku-embed-v1';

    protected ?string $base;

    public function __construct()
    {
        $base = trim((string) env('ZOKOANIME_URL', 'https://zokoanime.video'));
        $this->base = $base === '' ? null : rtrim($base, '/');
    }

    public function enabled(): bool
    {
        return $this->base !== null;
    }

    /**
     * Resolve a direct 360p/720p/1080p HLS stream by MAL ID.
     *
     * @return array<string, mixed>|null
     */
    public function streamForEpisode(int $malId, int $episodeNumber, string $audio = 'sub'): ?array
    {
        if (! $this->enabled() || $malId <= 0 || $episodeNumber < 1) {
            return null;
        }

        $audio = $audio === 'dub' ? 'dub' : 'sub';
        $cacheKey = "zokoanime_stream_v1_{$malId}_{$episodeNumber}_{$audio}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return empty($cached['sources']) ? null : $cached;
        }

        $url = "{$this->base}/stream/mal/{$malId}/{$episodeNumber}/{$audio}";
        $html = $this->fetchHtml($url);
        if ($html === null || $html === '') {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $payload = $this->decodePayload($html);
        if (! is_array($payload)) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $src = trim((string) ($payload['src'] ?? ''));
        if ($src === '' || ! str_starts_with($src, 'http')) {
            Cache::put($cacheKey, ['sources' => []], 300);

            return null;
        }

        $subtitles = [];
        foreach ((array) ($payload['subtitles'] ?? []) as $sub) {
            if (! is_array($sub)) {
                continue;
            }
            $subUrl = trim((string) ($sub['src'] ?? $sub['url'] ?? $sub['file'] ?? ''));
            $label = trim((string) ($sub['label'] ?? 'English'));
            if ($subUrl === '' || str_contains(strtolower($label), 'thumbnail')) {
                continue;
            }
            $subtitles[] = [
                'lang' => strtolower((string) ($sub['lang'] ?? 'en')),
                'label' => $label !== '' ? $label : 'English',
                'url' => $subUrl,
            ];
        }

        $stream = [
            'sources' => [[
                'url' => $src,
                'quality' => 'auto',
                'isM3U8' => true,
            ]],
            'subtitles' => $subtitles,
            'kind' => 'hls',
            'embed' => null,
            'referer' => $this->base.'/',
            'intro' => null,
            'outro' => null,
            'provider' => 'zokoanime',
            'server' => 'zokoanime',
        ];

        Cache::put($cacheKey, $stream, 1800);

        return $stream;
    }

    /**
     * Decode the Base64 + repeating XOR JSON payload embedded in the stream page.
     *
     * @return array<string, mixed>|null
     */
    public function decodePayload(string $html): ?array
    {
        if (! preg_match_all('/"([A-Za-z0-9+\/=]{160,})"/', $html, $matches)) {
            return null;
        }

        $key = self::XOR_KEY;
        $keyLen = strlen($key);

        foreach ($matches[1] as $candidate) {
            $raw = base64_decode($candidate, true);
            if ($raw === false || strlen($raw) < 20) {
                continue;
            }

            $out = '';
            $len = strlen($raw);
            for ($i = 0; $i < $len; $i++) {
                $out .= $raw[$i] ^ $key[$i % $keyLen];
            }

            $decoded = json_decode($out, true);
            if (is_array($decoded) && ! empty($decoded['src']) && is_string($decoded['src'])) {
                return $decoded;
            }
        }

        return null;
    }

    protected function fetchHtml(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml,*/*;q=0.8',
                'Referer: '.$this->base.'/',
            ],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 400) {
            Log::debug("ZokoAnime request failed ({$code} {$err}): {$url}");

            return null;
        }

        return (string) $body;
    }
}
