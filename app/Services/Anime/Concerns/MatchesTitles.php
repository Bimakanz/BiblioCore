<?php

namespace App\Services\Anime\Concerns;

/**
 * Title matching shared by the HTML-scraped anime sources.
 *
 * Catalogue sites never use the same title as AniList: one ships the romaji
 * name, another the English one, a third appends "Season 2". Matching every
 * candidate title against every search hit (instead of only the query that
 * produced the hit) is what keeps a lookup from silently failing.
 */
trait MatchesTitles
{
    /**
     * Titles worth trying, best first.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, string>
     */
    protected function titleCandidates(array $anime, int $limit = 4): array
    {
        $all = $this->allTitles($anime);
        $latin = array_values(array_filter($all, static fn (string $t): bool => preg_match('/[A-Za-z]/', $t) === 1));
        $pool = ! empty($latin) ? $latin : $all;

        return array_slice($pool, 0, $limit);
    }

    /**
     * Every distinct title a catalogue row carries.
     *
     * @param  array<string, mixed>  $anime
     * @return array<int, string>
     */
    protected function allTitles(array $anime): array
    {
        $titles = [(string) ($anime['title'] ?? '')];

        foreach (['titles', 'altTitles', 'synonyms', 'englishTitle'] as $field) {
            $value = $anime[$field] ?? null;
            if (is_string($value)) {
                $titles[] = $value;

                continue;
            }
            foreach ((is_array($value) ? $value : []) as $title) {
                $titles[] = (string) $title;
            }
        }

        $out = [];
        $seenLower = [];
        $push = static function (string $value) use (&$out, &$seenLower): void {
            $key = mb_strtolower($value, 'UTF-8');
            if ($key === '' || isset($seenLower[$key])) {
                return;
            }
            $seenLower[$key] = true;
            $out[] = $value;
        };

        foreach ($titles as $title) {
            $title = trim($title);
            if ($title === '') {
                continue;
            }

            // When a Latin title contains decorative Unicode symbols such as
            // "Lucky☆Star", "Hunter × Hunter", or "Love♥Live", catalogue search
            // engines almost always index the plain-text form ("Lucky Star").
            // Put the symbol-cleaned form first so single-query sources hit on
            // the first request instead of burning their budget on 0-hit queries.
            if (preg_match('/[A-Za-z]/', $title) && preg_match('/[\p{S}・·]/u', $title)) {
                $cleaned = str_replace(['×', '✕'], ' x ', $title);
                $cleaned = (string) preg_replace('/[\p{S}・·]+/u', ' ', $cleaned);
                $cleaned = trim((string) preg_replace('/\s+/', ' ', $cleaned));
                if ($cleaned !== '' && $cleaned !== $title) {
                    $push($cleaned);
                }
            }

            $push($title);
        }

        return $out;
    }

    protected function normaliseTitle(string $title): string
    {
        $title = strtolower(trim($title));
        // "2nd Season" and "Season 2" must land on the same tokens.
        $title = (string) preg_replace('/\b(\d+)(?:st|nd|rd|th)\b/', '$1', $title);
        $title = (string) preg_replace('/[^a-z0-9]+/', ' ', $title);

        return trim((string) preg_replace('/\s+/', ' ', $title));
    }

    /**
     * Similarity in the 0..1 range. Exact and containment matches score
     * highest, then token overlap, then character-level similarity.
     */
    protected function titleScore(string $a, string $b): float
    {
        $na = $this->normaliseTitle($a);
        $nb = $this->normaliseTitle($b);
        if ($na === '' || $nb === '') {
            return 0.0;
        }
        if ($na === $nb) {
            return 1.0;
        }

        $tokensA = $this->tokens($na);
        $tokensB = $this->tokens($nb);
        $jaccard = 0.0;
        if ($tokensA && $tokensB) {
            $intersection = count(array_intersect($tokensA, $tokensB));
            $union = count(array_unique(array_merge($tokensA, $tokensB)));
            $jaccard = $union > 0 ? $intersection / $union : 0.0;
        }

        similar_text($na, $nb, $percent);
        $ratio = $percent / 100;
        if (count($tokensA) >= 3 && count($tokensB) >= 3 && count(array_intersect($tokensA, $tokensB)) <= 1) {
            $ratio = min($ratio, 0.55);
        }

        // Guard against a single generic/common word ("everyday", "life",
        // "hero") inflating character similarity against an unrelated title
        // ("Everyday Host Anime").
        $weak = $this->weakAnchorTokens();
        $singleWeakA = count($tokensA) === 1 && (strlen($tokensA[0]) < 5 || in_array($tokensA[0], $weak, true));
        $singleWeakB = count($tokensB) === 1 && (strlen($tokensB[0]) < 5 || in_array($tokensB[0], $weak, true));
        if (($singleWeakA && count($tokensB) >= 2) || ($singleWeakB && count($tokensA) >= 2)) {
            $ratio = min($ratio, 0.50);
        }

        // "Frieren" inside "Frieren Beyond Journeys End Season 2" is a real
        // match, but containment alone must stay below an exact token match
        // and must not trigger on a single common/weak word ("everyday").
        $containment = 0.0;
        $shorter = strlen($na) <= strlen($nb) ? $na : $nb;
        $longer = strlen($na) <= strlen($nb) ? $nb : $na;
        if ($shorter !== '' && preg_match('/\b'.preg_quote($shorter, '/').'\b/', $longer) === 1) {
            $shortTokens = $this->tokens($shorter);
            $longTokens = $this->tokens($longer);
            if (count($shortTokens) >= 2) {
                $containment = 0.75;
            } elseif (count($shortTokens) === 1) {
                $only = $shortTokens[0];
                $isWeak = strlen($only) < 5 || in_array($only, $weak, true);
                if (! $isWeak) {
                    $containment = count($longTokens) <= 6 ? 0.75 : 0.65;
                }
            }
        }

        return max($ratio, $jaccard * 0.95, $containment);
    }

    /**
     * @return array<int, string>
     */
    protected function tokens(string $normalised): array
    {
        $stop = ['the', 'a', 'an', 'of', 'no', 'to', 'in', 'on', 'and', 'wa', 'ga', 'o'];
        $words = array_values(array_filter(explode(' ', $normalised), function ($word) use ($stop) {
            return $word !== '' && ! in_array($word, $stop, true);
        }));

        return array_values(array_unique($words));
    }

    /**
     * Words that describe the release, not the show. Matching on them finds
     * random sequels ("season 2" -> Black Clover Season 2), so they are
     * dropped from anchors and search queries.
     *
     * @return array<int, string>
     */
    protected function genericTokens(): array
    {
        return [
            'season', 'seasons', 'part', 'parts', 'cour', 'movie', 'special',
            'specials', 'ova', 'ona', 'final', 'finale', 'end', 'arc', 'chapter',
            's', 'ii', 'iii', 'iv', 'v', 'vi',
        ];
    }

    /**
     * Words common enough across unrelated anime titles that sharing just one
     * of them is not proof of a match ("High School DxD" vs "Daily Lives of
     * High School Boys").
     *
     * @return array<int, string>
     */
    protected function weakAnchorTokens(): array
    {
        return [
            'school', 'high', 'highschool', 'daily', 'lives', 'life', 'days', 'boys', 'girls',
            'world', 'love', 'story', 'stories', 'hero', 'heroes', 'magic', 'magical', 'black',
            'white', 'blue', 'zero', 'time', 'house', 'club', 'king', 'queen', 'angel', 'death',
            'blood', 'sword', 'night', 'summer', 'winter', 'spring', 'autumn', 'another',
            'nichijou', 'monogatari', 'koukousei', 'gakuen', 'seishun', 'sensei',
            'isekai', 'tensei', 'mahou', 'yuusha', 'kawaii', 'kanojo', 'kareshi',
            'everyday', 'ordinary', 'anime', 'animation', 'project', 'series', 'official',
            'edition', 'version', 'complete', 'collection', 'host', 'monster', 'battle', 'game',
            'dream', 'star', 'dark', 'light', 'fire', 'wind', 'dragon', 'demon',
            'witch', 'knight', 'princess', 'prince', 'maid', 'wolf', 'secret',
            'shadow', 'ghost', 'music', 'song', 'home', 'town', 'city', 'island',
            'forest', 'ocean', 'space', 'future', 'past', 'today', 'tomorrow',
            'yesterday', 'odekake', 'little', 'great', 'super', 'ultra',
            'reincarnated', 'reincarnation', 'villainess', 'dungeon', 'academy',
            'alchemist', 'classroom', 'vampire', 'assassin', 'kingdom', 'fantasy',
            'chronicles', 'chronicle', 'adventure', 'adventures', 'daughter',
            'overlord', 'slime', 'revenge', 'journey', 'saint', 'hunter', 'master',
            'legend', 'legends', 'tales', 'tale', 'records', 'record', 'diary',
            'diaries', 'guild', 'level', 'skill', 'skills', 'cheat', 'slow',
        ];
    }

    /**
     * @param  array<int, string>  $hitTokens
     */
    protected function sharesStrongAnchor(string $anchor, array $hitTokens): bool
    {
        return $anchor !== ''
            && strlen($anchor) >= 7
            && ! in_array($anchor, $this->weakAnchorTokens(), true)
            && in_array($anchor, $hitTokens, true);
    }

    /**
     * Non-generic, non-numeric tokens in the order they appear.
     *
     * @return array<int, string>
     */
    protected function distinctiveTokens(string $title): array
    {
        $generic = $this->genericTokens();
        $out = [];
        foreach ($this->tokens($this->normaliseTitle($title)) as $token) {
            if ($token === '' || ctype_digit($token) || in_array($token, $generic, true)) {
                continue;
            }
            $out[$token] = true;
        }

        return array_keys($out);
    }

    /**
     * The token that identifies a title best: the longest distinctive word
     * ("Frieren: Beyond Journey's End Season 2" -> "frieren"). Catalogue
     * search engines rank by relevance, so a first hit sharing this token is
     * the same show even when the full titles look nothing alike.
     */
    protected function anchorToken(string $title): string
    {
        $tokens = $this->distinctiveTokens($title);
        if (empty($tokens)) {
            return '';
        }

        $order = array_flip($tokens);
        usort($tokens, function ($a, $b) use ($order) {
            $byLength = strlen($b) <=> strlen($a);
            if ($byLength !== 0) {
                return $byLength;
            }

            return $order[$a] <=> $order[$b];
        });

        return $tokens[0];
    }

    /**
     * Queries worth spending a request on, best first. The full title comes
     * first because some catalogues index it verbatim; when it returns
     * nothing, the distinctive word(s) still resolve the show.
     *
     * @return array<int, string>
     */
    protected function searchQueries(string $title): array
    {
        $queries = [trim($title)];

        $clean = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $title);
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean));
        if ($clean !== '') {
            $queries[] = $clean;
        }

        $tokens = $this->distinctiveTokens($title);
        $order = array_flip($tokens);
        usort($tokens, function ($a, $b) use ($order) {
            $byLength = strlen($b) <=> strlen($a);
            if ($byLength !== 0) {
                return $byLength;
            }

            return $order[$a] <=> $order[$b];
        });
        foreach (array_slice($tokens, 0, 2) as $token) {
            $queries[] = $token;
        }

        $out = [];
        $seenLower = [];
        foreach ($queries as $query) {
            $query = trim($query);
            $key = mb_strtolower($query, 'UTF-8');
            if ($query !== '' && ! isset($seenLower[$key])) {
                $seenLower[$key] = true;
                $out[] = $query;
            }
        }

        return $out;
    }

    /**
     * Season/part number a title declares, or null when it declares none.
     * "2nd Season", "Season 2", "Part 2" and "Cour 2" all answer 2.
     */
    protected function seasonHint(string $title): ?int
    {
        $normalised = $this->normaliseTitle($title);
        foreach ([
            '/\bseason\s*(\d{1,2})\b/',
            '/\b(\d{1,2})\s*season\b/',
            '/\bs([2-9])\b/',
            '/\bpart\s*(\d{1,2})\b/',
            '/\b(\d{1,2})\s*part\b/',
            '/\bcour\s*(\d{1,2})\b/',
        ] as $pattern) {
            if (preg_match($pattern, $normalised, $m)) {
                return (int) $m[1];
            }
        }

        $roman = ['ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6];
        if (preg_match('/\b(ii|iii|iv|v|vi)\b/', $normalised, $m)) {
            return $roman[$m[1]];
        }

        // Trailing bare season number such as "Psycho Pass 2" or "K On 2"
        // (ignores years like 2024 and single-word titles like "86").
        if (preg_match('/^[a-z].*\s([2-9])$/', $normalised, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Push a candidate towards the requested season and away from its
     * neighbours: the same show's first and second season share almost every
     * token, so plain similarity alone serves the wrong cour.
     */
    protected function adjustForSeason(string $title, string $candidate, float $score): float
    {
        $wanted = $this->seasonHint($title);
        $found = $this->seasonHint($candidate);

        if ($wanted !== null && $found !== null) {
            if ($wanted !== $found) {
                return $score * 0.35;
            }

            // Only reward matching season numbers when the underlying show titles
            // actually match. Otherwise two unrelated sequels ("Little Shark's Day Out
            // Season 2" vs "Skeleton Knight in Another World Season 2") would both
            // receive +0.30 and cross the match threshold.
            $distA = $this->distinctiveTokens($title);
            $distB = $this->distinctiveTokens($candidate);
            $sharedDistinctive = array_intersect($distA, $distB);

            if ($score < 0.55 || (count($distA) >= 2 && count($distB) >= 2 && empty($sharedDistinctive))) {
                return empty($sharedDistinctive) ? $score * 0.8 : $score;
            }

            return min(1.0, $score + 0.25);
        }

        // The title names no season, so a "season 2" hit is a different cour.
        if ($found !== null && $found >= 2 && $wanted === null) {
            return $score * 0.5;
        }

        // Conversely, when the viewer explicitly wants Season 2+, do not serve
        // Season 1 (which carries no season marker) as a confident match.
        if ($wanted !== null && $wanted >= 2 && $found === null) {
            return $score * 0.45;
        }

        // Do not let "Specials", "OVA", or "Live Action" outrank the TV series,
        // and do not serve the TV series when the viewer asked for a Movie/OVA.
        $normTitle = $this->normaliseTitle($title);
        $normCandidate = $this->normaliseTitle($candidate);
        foreach (['specials', 'special', 'ova', 'ona', 'movie', 'live action'] as $extra) {
            $wantedExtra = preg_match('/\b'.preg_quote($extra, '/').'\b/', $normTitle) === 1;
            $foundExtra = preg_match('/\b'.preg_quote($extra, '/').'\b/', $normCandidate) === 1;
            if ($foundExtra && ! $wantedExtra) {
                return $score * 0.55;
            }
            if ($wantedExtra && ! $foundExtra) {
                return $score * 0.45;
            }
        }

        return $score;
    }
}
