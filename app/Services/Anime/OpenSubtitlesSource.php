<?php

namespace App\Services\Anime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Free Indonesian soft-subtitles resolved from the public OpenSubtitles v3
 * Stremio addon (keyed by IMDb ID + season + episode, no API key required).
 *
 * Used to attach real human-translated Indonesian subtitle tracks to Standard
 * HLS streams whenever the streaming provider only ships English tracks.
 */
class OpenSubtitlesSource
{
    protected string $base;

    public function __construct(?string $base = null)
    {
        $configured = $base ?? (string) env('OPENSUBTITLES_STREMIO_URL', 'https://opensubtitles-v3.strem.io');
        $this->base = rtrim(trim($configured), '/') ?: 'https://opensubtitles-v3.strem.io';
    }

    /**
     * Find an Indonesian soft-subtitle track for an episode.
     *
     * @param  array<int, string>  $titles
     * @return array{lang: string, label: string, url: string}|null
     */
    public function indonesianTrackFor(
        string $imdbId,
        int $episode,
        array $titles = [],
        bool $isMovie = false
    ): ?array {
        $imdbId = trim($imdbId);
        if ($imdbId === '' || ! preg_match('/^tt\d+$/', $imdbId) || $episode < 1) {
            return null;
        }

        $season = $this->detectSeason($titles);
        $cacheKey = 'opensubs_id_v1_' . md5("{$imdbId}|{$season}|{$episode}|" . ($isMovie ? 'm' : 's'));

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return ! empty($cached['url']) ? $cached : null;
        }

        $endpoints = $isMovie
            ? [
                "{$this->base}/subtitles/movie/{$imdbId}.json",
                "{$this->base}/subtitles/series/{$imdbId}:1:{$episode}.json",
            ]
            : [
                "{$this->base}/subtitles/series/{$imdbId}:{$season}:{$episode}.json",
            ];

        // If season > 1 returned nothing, some IMDb anime entries use absolute
        // episode numbering under season 1, so only fall back when season > 1 and
        // we didn't get a hit.
        foreach ($endpoints as $url) {
            $data = $this->fetchJson($url);
            if (! is_array($data)) {
                continue;
            }
            $track = $this->pickIndonesianTrack($data['subtitles'] ?? []);
            if ($track !== null) {
                Cache::put($cacheKey, $track, 86400);

                return $track;
            }
        }

        Cache::put($cacheKey, [], 3600);

        return null;
    }

    /**
     * Pick the best Indonesian subtitle entry from a Stremio OpenSubtitles list.
     *
     * @param  mixed  $subtitles
     * @return array{lang: string, label: string, url: string}|null
     */
    public function pickIndonesianTrack(mixed $subtitles): ?array
    {
        if (! is_array($subtitles) || empty($subtitles)) {
            return null;
        }

        $candidates = [];
        foreach ($subtitles as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $lang = strtolower(trim((string) ($entry['lang'] ?? '')));
            if (! in_array($lang, ['ind', 'id', 'indonesian'], true)) {
                continue;
            }
            $url = trim((string) ($entry['url'] ?? ''));
            if ($url === '' || ! str_starts_with($url, 'http')) {
                continue;
            }
            $encoding = strtoupper(trim((string) ($entry['SubEncoding'] ?? '')));
            $score = $encoding === 'UTF-8' ? 2 : 1;
            $candidates[] = ['url' => $url, 'score' => $score];
        }

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        return [
            'lang' => 'id',
            'label' => 'Indonesian',
            'url' => $candidates[0]['url'],
        ];
    }

    /**
     * Infer the season number from an anime's titles (defaults to 1).
     *
     * @param  array<int, string>  $titles
     */
    public function detectSeason(array $titles): int
    {
        foreach ($titles as $title) {
            $t = (string) $title;
            if (preg_match('/\bseason\s+(\d{1,2})\b/i', $t, $m)) {
                return max(1, (int) $m[1]);
            }
            if (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)\s+season\b/i', $t, $m)) {
                return max(1, (int) $m[1]);
            }
            if (preg_match('/\bS(\d{1,2})\b/', $t, $m)) {
                return max(1, (int) $m[1]);
            }
        }

        return 1;
    }

    /**
     * Convert SubRip (.srt) text into valid WebVTT (.vtt). Already-VTT input
     * is returned untouched.
     */
    public static function srtToVtt(string $content): string
    {
        // Strip UTF-8 BOM and normalize line endings
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        if (preg_match('/^\s*WEBVTT\b/i', $clean)) {
            return $clean;
        }

        // Convert SRT timestamp commas (00:01:23,456) to WebVTT dots (00:01:23.456)
        $converted = preg_replace(
            '/(\d{2}:\d{2}:\d{2}),(\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}),(\d{3})/',
            '$1.$2 --> $3.$4',
            $clean
        ) ?? $clean;

        return "WEBVTT\n\n" . ltrim($converted, "\n");
    }

    protected function fetchJson(string $url): ?array
    {
        try {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            curl_setopt($ch, CURLOPT_TIMEOUT_MS, 2500);
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
            curl_setopt($ch, CURLOPT_USERAGENT, 'BiblioCore/1.0');
            $body = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if ($body === false || $code >= 400) {
                return null;
            }

            $decoded = json_decode((string) $body, true);

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable $e) {
            Log::debug('OpenSubtitlesSource fetch failed: ' . $e->getMessage());

            return null;
        }
    }
}
