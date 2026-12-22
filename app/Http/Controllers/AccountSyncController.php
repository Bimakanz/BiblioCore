<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Account\LibrarySyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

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
                'avatarUrl' => $user->avatarUrl(),
                'joinedAt' => $user->created_at?->format('M Y'),
            ],
            'library' => $this->syncService->payloadFor($user),
            'csrfToken' => $csrf,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Serve a user's avatar binary directly so animated GIFs & static images
     * can be cached by browsers and Vercel Edge CDN without bloating JSON.
     */
    public function showAvatar(int $userId, Request $request): Response
    {
        $raw = User::whereKey($userId)->value('avatar_data');
        if (! is_string($raw) || ! preg_match('#^data:image/(webp|jpeg|png|gif);base64,([A-Za-z0-9+/=\r\n]+)$#', $raw, $m)) {
            abort(404);
        }

        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) === 0) {
            abort(404);
        }

        $hash = substr(md5($raw), 0, 10);
        $versionMatches = (string) $request->query('v', '') === $hash;
        $cacheHeader = $versionMatches
            ? 'public, max-age=31536000, immutable'
            : 'public, max-age=300';

        return response($binary, 200, [
            'Content-Type' => 'image/' . $m[1],
            'Cache-Control' => $cacheHeader,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Save or remove the authenticated user's profile picture (JPG, PNG, WebP, or animated GIF).
     */
    public function updateAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'avatar' => ['nullable', 'string', 'max:1500000'],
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

        if (! preg_match('#^data:image/(webp|jpeg|png|gif);base64,([A-Za-z0-9+/=\r\n]+)$#', $raw, $m)) {
            return response()->json([
                'error' => 'Invalid image format. Use JPG, PNG, WebP, or GIF.',
            ], 422);
        }

        $format = $m[1];
        $isGif = $format === 'gif';
        $binary = base64_decode($m[2], true);
        $maxBytes = $isGif ? 1048576 : 65536;

        if ($binary === false || strlen($binary) === 0 || strlen($binary) > $maxBytes) {
            return response()->json([
                'error' => $isGif
                    ? 'GIF avatar is too large (max 1 MB).'
                    : 'Avatar image is too large (max 64 KB after compression).',
            ], 422);
        }

        if ($isGif && ! str_starts_with($binary, 'GIF87a') && ! str_starts_with($binary, 'GIF89a')) {
            return response()->json([
                'error' => 'Corrupted or invalid GIF file.',
            ], 422);
        }

        $info = @getimagesizefromstring($binary);
        $maxDim = $isGif ? 1024 : 512;
        $expectedMime = 'image/' . $format;
        if (! is_array($info)
            || ($info['mime'] ?? '') !== $expectedMime
            || ($info[0] ?? 0) < 16 || ($info[1] ?? 0) < 16
            || ($info[0] ?? 0) > $maxDim || ($info[1] ?? 0) > $maxDim) {
            return response()->json([
                'error' => 'Corrupted or unsupported image dimensions.',
            ], 422);
        }

        $cleanDataUrl = 'data:image/' . $format . ';base64,' . base64_encode($binary);
        $user->avatar_data = $cleanDataUrl;
        $user->save();

        return response()->json([
            'ok' => true,
            'avatarUrl' => $user->avatarUrl(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Update the authenticated user's username.
     */
    public function updateUsername(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $request->merge([
            'username' => trim((string) $request->input('username', '')),
        ]);

        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'min:3',
                'max:24',
                'alpha_dash',
                Rule::unique(User::class, 'username')->ignore($user->id),
            ],
        ], [
            'username.required' => 'Username is required.',
            'username.min' => 'Username must be at least 3 characters.',
            'username.max' => 'Username may not exceed 24 characters.',
            'username.alpha_dash' => 'Username may only contain letters, numbers, underscores, and dashes.',
            'username.unique' => 'That username is already taken.',
        ]);

        $user->username = $validated['username'];
        $user->name = $validated['username'];
        $user->save();

        $initials = strtoupper(mb_substr($user->username, 0, 2));

        return response()->json([
            'ok' => true,
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'initials' => $initials,
                'avatarUrl' => $user->avatarUrl(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Update the authenticated user's password.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(6)],
        ], [
            'current_password.required' => 'Current password is required.',
            'current_password.current_password' => 'Current password is incorrect.',
            'password.required' => 'New password is required.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password.min' => 'New password must be at least 6 characters.',
        ]);

        $user->password = Hash::make($validated['password']);
        $user->save();

        return response()->json([
            'ok' => true,
            'message' => 'Password updated.',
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
