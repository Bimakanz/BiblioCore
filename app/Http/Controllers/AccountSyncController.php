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
                'avatarUrl' => $user->avatar_data,
                'joinedAt' => $user->created_at?->format('M Y'),
            ],
            'library' => $this->syncService->payloadFor($user),
            'csrfToken' => $csrf,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Save or remove the authenticated user's compressed profile picture.
     */
    public function updateAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'avatar' => ['nullable', 'string', 'max:100000'],
        ]);

        $raw = isset($validated['avatar']) ? trim($validated['avatar']) : '';

        if ($raw === '') {
            $user->avatar_data = null;
            $user->save();

            return response()->json([
                'ok' => true,
                'avatarUrl' => null,
            ])->header('Cache-Control', 'private, no-store');
        }

        if (! preg_match('#^data:image/(webp|jpeg|png);base64,([A-Za-z0-9+/=\r\n]+)$#', $raw, $m)) {
            return response()->json([
                'error' => 'Invalid image format. Use JPG, PNG, or WebP.',
            ], 422);
        }

        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > 65536) {
            return response()->json([
                'error' => 'Avatar image is too large (max 64 KB after compression).',
            ], 422);
        }

        $info = @getimagesizefromstring($binary);
        if (! is_array($info) || ($info[0] ?? 0) < 16 || ($info[1] ?? 0) < 16 || ($info[0] ?? 0) > 512 || ($info[1] ?? 0) > 512) {
            return response()->json([
                'error' => 'Corrupted or unsupported image dimensions.',
            ], 422);
        }

        $cleanDataUrl = 'data:image/' . $m[1] . ';base64,' . base64_encode($binary);
        $user->avatar_data = $cleanDataUrl;
        $user->save();

        return response()->json([
            'ok' => true,
            'avatarUrl' => $cleanDataUrl,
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
