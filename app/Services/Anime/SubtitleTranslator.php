<?php

namespace App\Services\Anime;

use App\Services\NineRouter\NineRouterClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Best-effort subtitle translation (English -> Indonesian, and any
 * language -> English for "English (Auto)" tracks).
 *
 * Takes a WebVTT track, translates only the cue TEXT (timings are copied
 * verbatim, so sync is preserved) and caches the result for 30 days: an
 * episode is translated once, every later viewer gets it instantly.
 *
 * Safety properties:
 * - Translation runs in chunks; if a chunk comes back with a different cue
 *   count than it was sent with, that chunk silently keeps the English text
 *   instead of corrupting the timeline.
 * - Any failure returns null and the player simply keeps the English track.
 */
class SubtitleTranslator
{
    protected function fetchText(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }
        // SSRF guard, same approach as MangaController::proxyImage.
        $ip = gethostbyname($host);
        $ipToCheck = filter_var($host, FILTER_VALIDATE_IP) ? $host : $ip;
        if (!filter_var($ipToCheck, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Single retry for cold/flaky CDNs. Never retried on 4xx-5xx: a
        // missing track stays missing and must not cost another 12s.
        if ($res === false) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
            curl_setopt($ch, CURLOPT_TIMEOUT, 12);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }

        return ($res === false || $code >= 400) ? null : $res;
    }

    protected function translateChunk(array $lines, string $sourceLang = 'en', string $targetLang = 'id'): array
    {
        $text = implode("\n", $lines);
        $query = 'client=gtx&sl=' . urlencode($sourceLang)
            . '&tl=' . urlencode($targetLang) . '&dt=t&q=' . urlencode($text);

        // Google occasionally rate-limits one host while another still
        // answers, so try both before giving up.
        foreach (['https://translate.googleapis.com', 'https://translate.google.com'] as $host) {
            $json = $this->fetchText($host . '/translate_a/single?' . $query);
            if ($json === null) {
                continue;
            }
            $data = json_decode($json, true);
            if (!isset($data[0]) || !is_array($data[0])) {
                continue;
            }
            $translated = '';
            foreach ($data[0] as $segment) {
                $translated .= $segment[0] ?? '';
            }
            $out = explode("\n", trim($translated));
            // Alignment check: never risk a shifted timeline.
            if (count($out) === count($lines)) {
                return array_map(fn ($l) => trim($l) === '' ? $l : trim($l), $out);
            }
        }

        // Free Google endpoint is cheap but rate-limited. If it failed or
        // returned a misaligned chunk, let the 9Router gateway try the same
        // chunk before we give up on the track.
        $ai = $this->translateChunkWithNineRouter($lines, $sourceLang, $targetLang);
        if ($ai !== null) {
            return $ai;
        }

        return $lines;
    }

    /**
     * Translate one chunk through 9Router. The model is asked for a JSON
     * array with exactly one string per input line, so the cue count (and
     * therefore the timing) can be verified before it is used.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>|null
     */
    protected function translateChunkWithNineRouter(array $lines, string $sourceLang, string $targetLang): ?array
    {
        if (! config('ninerouter.translation.enabled')) {
            return null;
        }

        /** @var NineRouterClient $client */
        $client = app(NineRouterClient::class);
        if (! $client->enabled()) {
            return null;
        }

        $names = [
            'en' => 'English',
            'id' => 'Indonesian',
            'auto' => 'the source language detected in the text',
        ];
        $from = $names[$sourceLang] ?? $sourceLang;
        $to = $names[$targetLang] ?? $targetLang;

        $numbered = '';
        foreach ($lines as $i => $line) {
            $numbered .= ($i + 1) . '. ' . ($line === '' ? '(empty)' : $line) . "\n";
        }

        $content = $client->chat([
            [
                'role' => 'system',
                'content' => 'You are a subtitle translator. Translate every line from ' . $from . ' to ' . $to
                    . '. Preserve the original order and meaning. Reply with ONLY a JSON array of strings, '
                    . 'with exactly one translated string per input line. No markdown, no numbering, no explanations.',
            ],
            ['role' => 'user', 'content' => $numbered],
        ], (string) config('ninerouter.translation.model'), ['temperature' => 0.2]);

        if ($content === null) {
            return null;
        }

        // Some models wrap the JSON in a code fence.
        $content = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($content)));
        $data = json_decode($content, true);
        if (! is_array($data) || ! array_is_list($data) || count($data) !== count($lines)) {
            Log::warning('9Router subtitle translation returned a misaligned chunk');

            return null;
        }

        $out = [];
        foreach ($data as $line) {
            if (! is_string($line)) {
                return null;
            }
            $out[] = trim($line);
        }

        return $out;
    }

    /**
     * Return Indonesian VTT content for an English VTT URL, or null.
     */
    public function indonesianVtt(string $englishVttUrl): ?string
    {
        return $this->translatedVtt($englishVttUrl, 'en', 'id', 'Indonesian (Auto)', 'anime_sub_id_');
    }

    /**
     * Return English VTT content for a track in any language, or null.
     * Used when a provider ships no English track at all so the player can
     * still default to English instead of silently showing Arabic/Thai/...
     */
    public function englishVtt(string $sourceVttUrl): ?string
    {
        return $this->translatedVtt($sourceVttUrl, 'auto', 'en', 'English (Auto)', 'anime_sub_en_');
    }

    protected function translatedVtt(
        string $sourceVttUrl,
        string $sourceLang,
        string $targetLang,
        string $label,
        string $cachePrefix,
    ): ?string {
        $cacheKey = $cachePrefix . md5($sourceVttUrl . '|' . $targetLang);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $vtt = Cache::remember('anime_sub_raw_' . md5($sourceVttUrl), 21600, function () use ($sourceVttUrl) {
            return $this->fetchText($sourceVttUrl);
        });
        if (!is_string($vtt) || $vtt === '' || !str_contains($vtt, '-->')) {
            return null;
        }

        $blocks = preg_split('/\r?\n\r?\n/', trim($vtt));
        $header = [];
        $cues = []; // each: ['timing' => string, 'text' => string]

        foreach ($blocks as $block) {
            $lines = explode("\n", str_replace("\r\n", "\n", $block));
            $timingIdx = null;
            foreach ($lines as $i => $line) {
                if (str_contains($line, '-->')) {
                    $timingIdx = $i;
                    break;
                }
            }
            if ($timingIdx === null) {
                $header[] = $block;
                continue;
            }
            $textLines = array_slice($lines, $timingIdx + 1);
            $cleanedLines = [];
            foreach ($textLines as $rawLine) {
                $lineText = (string) preg_replace('/\{[^}\r\n]*\}/', '', $rawLine);
                $lineText = str_replace(['\\N', '\\n', '\\h'], ' ', $lineText);
                $lineText = trim(strip_tags($lineText));
                if ($lineText === '' || preg_match('/^\s*m\s+-?\d+(?:\.\d+)?(?:\s+-?\d+(?:\.\d+)?)+(?:\s+[mnlbspc](?:\s+-?\d+(?:\.\d+)?)*)*\s*$/i', $lineText)) {
                    continue;
                }
                $cleanedLines[] = $lineText;
            }
            $plain = trim(preg_replace('/\s{2,}/', ' ', implode(' ', $cleanedLines)) ?? '');
            if ($plain === '') {
                continue;
            }
            $cues[] = [
                'timing' => $lines[$timingIdx],
                'text' => $plain,
            ];
        }

        if (empty($cues) || count($cues) > 1500) {
            return null;
        }

        // Translate in ~3200-char chunks of flattened cue texts.
        $texts = array_map(fn ($c) => $c['text'] === '' ? '...' : $c['text'], $cues);
        $translated = [];
        $chunk = [];
        $chunkLen = 0;
        $flush = function () use (&$chunk, &$translated, &$chunkLen, $sourceLang, $targetLang) {
            if (!empty($chunk)) {
                $translated = array_merge($translated, $this->translateChunk($chunk, $sourceLang, $targetLang));
                $chunk = [];
                $chunkLen = 0;
            }
        };
        foreach ($texts as $t) {
            if ($chunkLen + strlen($t) > 3200 && !empty($chunk)) {
                $flush();
            }
            $chunk[] = $t;
            $chunkLen += strlen($t) + 1;
        }
        $flush();

        if (count($translated) !== count($cues)) {
            Log::warning('Subtitle translation alignment failed, serving none');
            return null;
        }

        // A failed/rate-limited translation returns the source lines
        // unchanged. Serving that as "English (Auto)" would silently show
        // Arabic/Indonesian/... under an English label, so treat it as a
        // failure and let the player fall back instead of caching it.
        $changed = false;
        foreach ($translated as $i => $line) {
            if (trim((string) $line) !== trim((string) $texts[$i])) {
                $changed = true;
                break;
            }
        }
        if (!$changed) {
            Log::warning('Subtitle translation produced no changes; serving none');
            return null;
        }

        // English output must actually be English: a partially failed
        // translation can still contain mostly Arabic/CJK/Thai script under
        // an "English (Auto)" label, which is exactly what we must prevent.
        if ($targetLang === 'en') {
            $joined = implode(' ', $translated);
            $latin = preg_match_all('/[A-Za-z]/', $joined);
            $other = preg_match_all('/[\x{0600}-\x{06FF}\x{0E00}-\x{0E7F}\x{4E00}-\x{9FFF}\x{3040}-\x{30FF}\x{AC00}-\x{D7AF}\x{0400}-\x{04FF}]/u', $joined);
            if ($latin < 20 || $other > $latin) {
                Log::warning('Subtitle translation did not produce English output; serving none');
                return null;
            }
        }

        $out = "WEBVTT - {$label}\n\n";
        foreach ($cues as $i => $cue) {
            $out .= $cue['timing'] . "\n" . $translated[$i] . "\n\n";
        }

        Cache::put($cacheKey, $out, 2592000);
        return $out;
    }
}
