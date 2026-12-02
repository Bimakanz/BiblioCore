<?php

namespace App\Services\Anime;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Resolves opening/ending skip intervals via AniSkip (MyAnimeList ID based),
 * cached for 6 hours per MAL ID + episode.
 */
class AniSkipService
{
    /**
     * @return array{intro: ?array{start: float, end: float}, outro: ?array{start: float, end: float}}
     */
    public function getSkipTimes(int $malId, int $episode): array
    {
        $data = Cache::remember("aniskip_v2_{$malId}_{$episode}", 21600, function () use ($malId, $episode) {
            try {
                $res = Http::timeout(5)
                    ->acceptJson()
                    ->get("https://api.aniskip.com/v2/skip-times/{$malId}/{$episode}", [
                        'types' => ['op', 'ed'],
                        'episodeLength' => 0,
                    ]);

                return $res->ok() ? $res->json() : null;
            } catch (\Throwable $e) {
                Log::warning("AniSkip failed for MAL {$malId} ep {$episode}: " . $e->getMessage());

                return null;
            }
        });

        $intro = null;
        $outro = null;

        if (is_array($data) && ! empty($data['found']) && is_array($data['results'] ?? null)) {
            foreach ($data['results'] as $result) {
                $interval = $result['interval'] ?? null;
                if (! is_array($interval) || ! isset($interval['startTime'], $interval['endTime'])) {
                    continue;
                }
                $slot = [
                    'start' => (float) $interval['startTime'],
                    'end' => (float) $interval['endTime'],
                ];
                $type = $result['skipType'] ?? '';
                if ($type === 'op' || $type === 'mixed-op') {
                    $intro = $slot;
                } elseif ($type === 'ed' || $type === 'mixed-ed') {
                    $outro = $slot;
                }
            }
        }

        return ['intro' => $intro, 'outro' => $outro];
    }
}
