<?php

namespace App\Services\Anime;

use App\Services\Security\SafeUrlGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Detects the real language of a WebVTT track from its cue text.
 *
 * Providers routinely lie about `srclang`: anikoto, for example, tags every
 * one of its 33 tracks as "en" while the first one is Simplified Chinese.
 * Labels are usually honest, but even a label can be wrong, so before the
 * player trusts an "English" label we sample the actual cues.
 */
class SubtitleLanguageDetector
{
    /**
     * Detect the language of a remote VTT track. Returns a language code
     * ('en', 'id', 'zh', 'ja', 'ko', 'ar', ...), 'sprite' for thumbnail
     * tracks, or null when the track cannot be sampled/classified.
     */
    public function detect(string $url): ?string
    {
        $cacheKey = 'anime_sublang_' . md5($url);
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $cached === 'unknown' ? null : $cached;
        }

        $sample = $this->fetchSample($url);
        if ($sample === null) {
            // Do not cache transient fetch failures: the next request may
            // reach the CDN fine.
            return null;
        }

        $lang = $this->classify($sample);
        Cache::put($cacheKey, $lang ?? 'unknown', 21600);

        return $lang;
    }

    /** Classify a VTT document (first cues only). */
    public function classify(string $vtt): ?string
    {
        $texts = [];
        $lines = preg_split("/\r\n|\n|\r/", $vtt);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, 'WEBVTT') || str_starts_with($line, 'NOTE')
                || str_contains($line, '-->') || preg_match('/^\d+$/', $line)) {
                continue;
            }
            $line = trim(strip_tags($line));
            if ($line !== '') {
                $texts[] = $line;
            }
            if (count($texts) >= 30) {
                break;
            }
        }

        $sample = implode(' ', $texts);
        if (trim($sample) === '') {
            return null;
        }
        if (str_contains($sample, 'thumbnails/sprite') || str_contains($sample, '#xywh=')) {
            return 'sprite';
        }

        $kana = preg_match_all('/[\x{3040}-\x{30FF}]/u', $sample);
        $han = preg_match_all('/[\x{4E00}-\x{9FFF}]/u', $sample);
        $hangul = preg_match_all('/[\x{AC00}-\x{D7AF}]/u', $sample);
        $arabic = preg_match_all('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}]/u', $sample);
        $thai = preg_match_all('/[\x{0E00}-\x{0E7F}]/u', $sample);
        $cyrillic = preg_match_all('/[\x{0400}-\x{04FF}]/u', $sample);
        $hebrew = preg_match_all('/[\x{0590}-\x{05FF}]/u', $sample);
        $latin = preg_match_all('/[A-Za-z]/', $sample);

        if ($hangul > 5 && $hangul >= $han) {
            return 'ko';
        }
        if ($kana > 5) {
            return 'ja';
        }
        if ($han > 5) {
            return 'zh';
        }
        if ($arabic > 5) {
            return 'ar';
        }
        if ($thai > 5) {
            return 'th';
        }
        if ($hebrew > 5) {
            return 'he';
        }
        if ($cyrillic > 10 && $cyrillic > $latin) {
            return 'ru';
        }
        if ($latin > 5) {
            return $this->classifyLatin($sample);
        }

        return null;
    }

    /** Latin script: distinguish English from Indonesian by stopwords. */
    protected function classifyLatin(string $sample): ?string
    {
        $lower = ' ' . mb_strtolower($sample, 'UTF-8') . ' ';
        $english = [' the ', ' and ', ' to ', ' of ', ' is ', ' you ', ' that ', ' it ', ' in ',
            ' this ', ' what ', ' for ', ' we ', ' not ', ' with ', ' on ', ' are ', ' be ', ' have '];
        $indonesian = [' yang ', ' dan ', ' di ', ' itu ', ' ini ', ' tidak ', ' aku ', ' kamu ',
            ' dengan ', ' untuk ', ' dari ', ' ke ', ' ada ', ' akan ', ' saya ', ' kita ',
            ' mereka ', ' sudah ', ' belum ', ' bisa ', ' adalah '];

        $enScore = 0;
        foreach ($english as $word) {
            $enScore += substr_count($lower, $word);
        }
        $idScore = 0;
        foreach ($indonesian as $word) {
            $idScore += substr_count($lower, $word);
        }

        if ($idScore >= 2 && $idScore > $enScore * 1.5) {
            return 'id';
        }

        if ($enScore >= 1) {
            return 'en';
        }

        return null;
    }

    /**
     * Detect languages for multiple remote VTT tracks in parallel using curl_multi.
     *
     * @param  array<int, string>  $urls
     * @return array<string, string|null>
     */
    public function detectMany(array $urls): array
    {
        $results = [];
        $toFetch = [];

        foreach (array_values(array_unique($urls)) as $url) {
            if ($url === '') {
                continue;
            }
            $cacheKey = 'anime_sublang_' . md5($url);
            $cached = Cache::get($cacheKey);
            if (is_string($cached)) {
                $results[$url] = $cached === 'unknown' ? null : $cached;
                continue;
            }
            if (! SafeUrlGuard::isSafe($url)) {
                $results[$url] = null;
                continue;
            }
            $toFetch[] = $url;
        }

        if (empty($toFetch)) {
            return $results;
        }

        if (count($toFetch) === 1) {
            $u = $toFetch[0];
            $results[$u] = $this->detect($u);

            return $results;
        }

        $multi = curl_multi_init();
        $handles = [];
        foreach ($toFetch as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_RANGE => '0-16384',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ]);
            SafeUrlGuard::applySafeCurlOptions($ch);
            curl_multi_add_handle($multi, $ch);
            $handles[$url] = $ch;
        }

        $running = null;
        $deadline = microtime(true) + 3.2;
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running && microtime(true) < $deadline) {
                curl_multi_select($multi, 0.15);
            }
        } while ($running && microtime(true) < $deadline && $status === CURLM_OK);

        foreach ($handles as $url => $ch) {
            $res = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);

            if (! is_string($res) || $res === '' || $code < 200 || $code >= 400) {
                $results[$url] = null;
                continue;
            }
            $lang = $this->classify(substr($res, 0, 20000));
            Cache::put('anime_sublang_' . md5($url), $lang ?? 'unknown', 21600);
            $results[$url] = $lang;
        }

        curl_multi_close($multi);

        return $results;
    }

    /** Fetch only the head of a VTT file (enough for classification). */
    protected function fetchSample(string $url): ?string
    {
        if (! SafeUrlGuard::isSafe($url)) {
            return null;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_RANGE => '0-16384',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ]);
        SafeUrlGuard::applySafeCurlOptions($ch);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code >= 400 || !is_string($res) || $res === '') {
            Log::debug("Subtitle language sample failed ({$code}) for {$url}");
            return null;
        }

        return substr($res, 0, 20000);
    }
}
