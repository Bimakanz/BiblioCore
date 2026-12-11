<?php

namespace App\Http\Controllers;

use App\Services\Account\LibrarySyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountSyncController extends Controller
{
    public function __construct(
        protected LibrarySyncService $syncService
    ) {}

    /**
     * Hydrate the current session state & synced library for the public shell
     * without breaking Vercel edge caching on public HTML pages.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $csrf = csrf_token();

        if (! $user) {
            return response()->json([
                'authenticated' => false,
                'user' => null,
                'library' => null,
                'csrfToken' => $csrf,
            ])->header('Cache-Control', 'private, no-store');
        }

        $user->loadMissing('libraryState');
        $username = (string) ($user->username ?: $user->name);
        $initials = strtoupper(mb_substr($username, 0, 2));

        return response()->json([
            'authenticated' => true,
            'user' => [
                'id' => $user->id,
                'username' => $username,
                'initials' => $initials,
                'joinedAt' => $user->created_at?->format('M Y'),
            ],
            'library' => $this->syncService->payloadFor($user),
            'csrfToken' => $csrf,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Merge or replace the authenticated user's anime/manga history & favorites.
     */
    public function sync(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:merge,replace'],
            'animeHistory' => ['nullable', 'array'],
            'mangaHistory' => ['nullable', 'array'],
            'animeFavorites' => ['nullable', 'array'],
            'mangaFavorites' => ['nullable', 'array'],
        ]);

        $mode = $validated['mode'] ?? 'merge';
        $this->syncService->sync($user, $validated, $mode);

        return response()->json([
            'ok' => true,
            'library' => $this->syncService->payloadFor($user),
        ])->header('Cache-Control', 'private, no-store');
    }
}
