<?php

namespace App\Services\Anime;

use App\Services\Anime\Concerns\MatchesTitles;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * AllAnime GraphQL streaming source (Sub & Dub) — direct PHP implementation.
 *
 * Uses the same public GraphQL API (`api.allanime.day/api`) that `ani-cli`
 * uses, requiring zero external microservices. Supports both Japanese Sub and
 * English Dub tracks and resolves direct HLS (.m3u8) or MP4 streams.
 *
 * Episode references look like: aa|{showId}|{episodeNumber}|{sub|dub}
 */
class AllAnimeSource
{
    use MatchesTitles;

    protected string $apiUrl;

    protected string $referer = 'https://allmanga.to';

    protected const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    public function __construct()
    {
        $this->apiUrl = rtrim((string) env('ALLANIME_API_URL', 'https://api.allanime.day/api'), '/');
    }

    public function enabled(): bool
    {
        return $this->apiUrl !== '' && filter_var(env('ALLANIME_ENABLED', true), FILTER_VALIDATE_BOOL);
    }

    /**
     * Fetch episode list for an anime (Sub or Dub) by AniList metadata.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, array<string, mixed>>
     */
    public function episodesFor(array $anime, string $audio = 'sub'): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $audio = $audio === 'dub' ? 'dub' : 'sub';
        $titles = $this->allTitles($anime);
        if (empty($titles)) {
            return [];
        }

        $anilistId = (int) ($anime['anilistId'] ?? 0);
        $cacheKey = 'allanime_eps_v2_' . md5(($anilistId > 0 ? $anilistId . '|' : '') . strtolower($titles[0]) . '|' . $audio);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $show = $this->findShow($titles, $audio);
        if (! $show || empty($show['_id'])) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $showId = (string) $show['_id'];
        $detail = $show['availableEpisodesDetail'][$audio] ?? [];
        if (! is_array($detail) || empty($detail)) {
            Cache::put($cacheKey, [], 300);

            return [];
        }

        $out = [];
        foreach ($detail as $epStr) {
            $epStr = trim((string) $epStr);
            if ($epStr === '' || ! is_numeric($epStr)) {
                continue;
            }
            $num = (float) $epStr;
            if ($num <= 0 || floor($num) !== $num) {
                continue;
            }
            $intNum = (int) $num;
            $out[$intNum] = [
                'id' => 'aa|' . $showId . '|' . $intNum . '|' . $audio,
                'number' => $intNum,
                'title' => '',
                'image' => null,
                'duration' => null,
            ];
        }

        ksort($out);
        $result = array_values($out);
        Cache::put($cacheKey, $result, empty($result) ? 300 : 21600);

        return $result;
    }

    /**
     * Resolve an `aa|{showId}|{episodeNumber}|{sub|dub}` reference into playable streams.
     *
     * @return array<string, mixed>|null
     */
    public function streamFor(string $reference): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $parts = explode('|', $reference);
        if (count($parts) < 4 || $parts[0] !== 'aa') {
            return null;
        }

        $showId = trim($parts[1]);
        $epNum = trim($parts[2]);
        $audio = $parts[3] === 'dub' ? 'dub' : 'sub';

        if ($showId === '' || $epNum === '') {
            return null;
        }

        $gql = 'query ($showId: String!, $translationType: VaildTranslationTypeEnumType!, $episodeString: String!) {
            episode(showId: $showId, translationType: $translationType, episodeString: $episodeString) {
                episodeString
                sourceUrls
            }
        }';

        $data = $this->graphql($gql, [
            'showId' => $showId,
            'translationType' => $audio,
            'episodeString' => $epNum,
        ]);

        $sourceUrls = $data['data']['episode']['sourceUrls'] ?? [];
        if (! is_array($sourceUrls) || empty($sourceUrls)) {
            return null;
        }

        // Prioritize direct/clock sources known to yield playable HLS/MP4
        usort($sourceUrls, function ($a, $b) {
            return ((float) ($b['priority'] ?? 0)) <=> ((float) ($a['priority'] ?? 0));
        });

        $hlsSources = [];
        $mp4Sources = [];
        $subtitles = [];

        foreach ($sourceUrls as $entry) {
            if (! is_array($entry) || empty($entry['sourceUrl'])) {
                continue;
            }

            $decoded = $this->decodeSourceUrl((string) $entry['sourceUrl']);
            if ($decoded === '') {
                continue;
            }

            // Relative clock endpoint -> resolve JSON links
            if (str_starts_with($decoded, '/apivtwo/clock')) {
                $clockPath = str_replace('/apivtwo/clock', '/apivtwo/clock.json', $decoded);
                $clockData = $this->getJson('https://allanime.day' . $clockPath);
                foreach (($clockData['links'] ?? []) as $link) {
                    if (! is_array($link) || empty($link['link'])) {
                        continue;
                    }
                    $url = trim((string) $link['link']);
                    if (! str_starts_with($url, 'http')) {
                        continue;
                    }
                    $isHls = ! empty($link['hls']) || str_contains(strtolower($url), '.m3u8');
                    $quality = (string) ($link['resolutionStr'] ?? ($isHls ? 'auto' : '720p'));
                    if ($isHls) {
                        $hlsSources[] = ['url' => $url, 'quality' => $quality, 'isM3U8' => true];
                    } elseif (str_contains(strtolower($url), '.mp4') || ! empty($link['mp4'])) {
                        $mp4Sources[] = ['url' => $url, 'quality' => $quality, 'isM3U8' => false];
                    }
                    foreach (($link['subtitles'] ?? []) as $sub) {
                        if (! is_array($sub) || empty($sub['src'])) {
                            continue;
                        }
                        $subUrl = (string) $sub['src'];
                        if (str_contains(strtolower($subUrl), 'sprite') || str_contains(strtolower($subUrl), 'thumbnail')) {
                            continue;
                        }
                        $lang = strtolower((string) ($sub['lang'] ?? 'en'));
                        $subtitles[] = [
                            'lang' => $lang,
                            'label' => (string) ($sub['label'] ?? strtoupper($lang)),
                            'url' => $subUrl,
                        ];
                    }
                }
            } elseif (str_starts_with($decoded, 'http')) {
                $lower = strtolower($decoded);
                if (str_contains($lower, '.m3u8')) {
                    $hlsSources[] = ['url' => $decoded, 'quality' => 'auto', 'isM3U8' => true];
                } elseif (str_contains($lower, '.mp4')) {
                    $mp4Sources[] = ['url' => $decoded, 'quality' => '720p', 'isM3U8' => false];
                }
            }

            if (! empty($hlsSources) || ! empty($mp4Sources)) {
                break;
            }
        }

        if (! empty($hlsSources)) {
            return [
                'sources' => $hlsSources,
                'subtitles' => $subtitles,
                'referer' => $this->referer,
                'intro' => null,
                'outro' => null,
                'provider' => 'AllAnime',
                'server' => null,
            ];
        }

        if (! empty($mp4Sources)) {
            return [
                'kind' => 'mp4',
                'sources' => $mp4Sources,
                'subtitles' => $subtitles,
                'referer' => $this->referer,
                'intro' => null,
                'outro' => null,
                'provider' => 'AllAnime',
                'server' => null,
            ];
        }

        return null;
    }

    /**
     * Find the best matching AllAnime show for the given candidate titles.
     *
     * @param  array<int, string>  $titles
     * @return array<string, mixed>|null
     */
    protected function findShow(array $titles, string $audio): ?array
    {
        $gql = 'query ($search: SearchInput, $limit: Int, $page: Int, $translationType: VaildTranslationTypeEnumType, $countryOrigin: VaildCountryOriginEnumType) {
            shows(search: $search, limit: $limit, page: $page, translationType: $translationType, countryOrigin: $countryOrigin) {
                edges {
                    _id
                    name
                    englishName
                    nativeName
                    availableEpisodesDetail
                }
            }
        }';

        foreach (array_slice($titles, 0, 2) as $query) {
            $data = $this->graphql($gql, [
                'search' => [
                    'allowAdult' => false,
                    'allowUnknown' => false,
                    'query' => $query,
                ],
                'limit' => 15,
                'page' => 1,
                'translationType' => $audio,
                'countryOrigin' => 'ALL',
            ]);

            $edges = $data['data']['shows']['edges'] ?? [];
            if (! is_array($edges) || empty($edges)) {
                continue;
            }

            $best = null;
            $bestScore = 0.0;
            foreach ($edges as $edge) {
                if (! is_array($edge) || empty($edge['availableEpisodesDetail'][$audio])) {
                    continue;
                }
                $edgeTitles = array_values(array_filter([
                    $edge['name'] ?? null,
                    $edge['englishName'] ?? null,
                    $edge['nativeName'] ?? null,
                ]));
                $score = $this->bestMatchScore($titles, $edgeTitles);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $edge;
                }
            }

            if ($best !== null && $bestScore >= 0.72) {
                return $best;
            }
        }

        return null;
    }

    /**
     * Decode AllAnime's `--<hex>` XOR-0x38 obfuscated sourceUrl (same algorithm as ani-cli).
     */
    protected function decodeSourceUrl(string $raw): string
    {
        $raw = trim($raw);
        if (! str_starts_with($raw, '--')) {
            return $raw;
        }

        $hex = substr($raw, 2);
        if ($hex === '' || strlen($hex) % 2 !== 0 || ! ctype_xdigit($hex)) {
            return '';
        }

        $out = '';
        $len = strlen($hex);
        for ($i = 0; $i < $len; $i += 2) {
            $byte = hexdec(substr($hex, $i, 2));
            $out .= chr($byte ^ 0x38);
        }

        return $out;
    }

    /**
     * Compute similarity score (0..1) between target titles and candidate titles.
     *
     * @param  array<int, string>  $targets
     * @param  array<int, string>  $candidates
     */
    protected function bestMatchScore(array $targets, array $candidates): float
    {
        $best = 0.0;

        foreach ($targets as $t) {
            $t = trim((string) $t);
            if ($t === '') {
                continue;
            }
            foreach ($candidates as $c) {
                $c = trim((string) $c);
                if ($c === '') {
                    continue;
                }
                $score = $this->titleScore($t, $c);
                $score = $this->adjustForSeason($t, $c, $score);
                if ($score > $best) {
                    $best = $score;
                }
            }
        }

        return $best;
    }

    protected function graphql(string $query, array $variables): ?array
    {
        $url = $this->apiUrl . '?' . http_build_query([
            'variables' => json_encode($variables),
            'query' => $query,
        ]);

        return $this->getJson($url);
    }

    protected function getJson(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
            'Referer: ' . $this->referer,
        ]);
        curl_setopt($ch, CURLOPT_USERAGENT, self::UA);

        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code < 200 || $code >= 400) {
            Log::debug("AllAnime request failed ({$code}): {$url}");

            return null;
        }

        $decoded = json_decode($res, true);

        return is_array($decoded) ? $decoded : null;
    }
}
