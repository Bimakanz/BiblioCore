<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\User;
use App\Services\Notifications\DiscordCommentNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CommentController extends Controller
{
    private const PER_PAGE = 15;
    private const MAX_STATIC_BYTES = 262144; // 256 KB
    private const MAX_GIF_BYTES = 1572864;   // 1.5 MB
    private const COOLDOWN_SECONDS = 5;
    private const MAX_PER_MINUTE = 5;
    private const MAX_PER_HOUR = 30;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:manga,anime'],
            'id' => ['required', 'string', 'max:120'],
            'ep' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'string', 'in:newest,top'],
            'page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $type = $validated['type'];
        $mediaId = trim($validated['id']);
        $ep = isset($validated['ep']) && trim($validated['ep']) !== '' ? trim($validated['ep']) : null;
        $sort = $validated['sort'] ?? 'newest';
        $page = (int) ($validated['page'] ?? 1);

        $baseQuery = Comment::query()
            ->where('media_type', $type)
            ->where('media_id', $mediaId)
            ->when($ep !== null, fn ($q) => $q->where('episode_key', $ep))
            ->when($ep === null, fn ($q) => $q->whereNull('episode_key'));

        $totalCount = (clone $baseQuery)->count();

        $topLevelQuery = (clone $baseQuery)
            ->whereNull('parent_id')
            ->with([
                'user:id,username,name,avatar_data',
                'replies' => fn ($q) => $q->with('user:id,username,name,avatar_data'),
            ]);

        if ($sort === 'top') {
            $topLevelQuery->orderByDesc('likes_count')->orderByDesc('created_at');
        } else {
            $topLevelQuery->orderByDesc('created_at');
        }

        $totalTopLevel = (clone $topLevelQuery)->count();
        $rows = $topLevelQuery
            ->skip(($page - 1) * self::PER_PAGE)
            ->take(self::PER_PAGE)
            ->get();

        $viewer = $request->user();
        $likedIds = [];
        if ($viewer && $rows->isNotEmpty()) {
            $allIds = $rows->pluck('id')
                ->merge($rows->flatMap(fn (Comment $c) => $c->replies->pluck('id')))
                ->all();

            $likedIds = DB::table('comment_likes')
                ->where('user_id', $viewer->id)
                ->whereIn('comment_id', $allIds)
                ->pluck('comment_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }
        $likedMap = array_flip($likedIds);

        $items = $rows->map(function (Comment $c) use ($viewer, $likedMap) {
            $formatted = $this->serializeComment($c, $viewer, $likedMap);
            $formatted['replies'] = $c->replies
                ->map(fn (Comment $r) => $this->serializeComment($r, $viewer, $likedMap))
                ->values()
                ->all();

            return $formatted;
        })->values()->all();

        return response()->json([
            'comments' => $items,
            'totalCount' => $totalCount,
            'page' => $page,
            'hasMore' => ($page * self::PER_PAGE) < $totalTopLevel,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Please sign in to post a comment.'], 401);
        }

        // Honeypot check: bots often auto-fill hidden fields
        if (trim((string) $request->input('website', '')) !== '') {
            return response()->json(['error' => 'Unable to post comment.'], 422);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:manga,anime'],
            'id' => ['required', 'string', 'max:120'],
            'ep' => ['nullable', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'body' => ['nullable', 'string', 'max:1000'],
            'media' => ['nullable', 'string', 'max:2300000'],
            'is_spoiler' => ['nullable', 'boolean'],
        ]);

        $body = isset($validated['body']) ? trim($validated['body']) : '';
        $rawMedia = isset($validated['media']) ? trim($validated['media']) : '';

        if ($body === '' && $rawMedia === '') {
            return response()->json([
                'error' => 'Write a comment or attach an image/GIF.',
            ], 422);
        }

        // Atomic concurrency lock prevents parallel F12/fetch burst bypasses
        $lock = null;
        $lockAcquired = false;
        try {
            $lock = Cache::lock('comment_post_user_' . $user->id, self::COOLDOWN_SECONDS);
            $lockAcquired = $lock->get();
            if (! $lockAcquired) {
                return response()->json([
                    'error' => 'Slow down! Please wait a few seconds before posting again.',
                    'retryAfter' => self::COOLDOWN_SECONDS,
                ], 429)->header('Retry-After', (string) self::COOLDOWN_SECONDS);
            }
        } catch (\Throwable) {
            // Fall through to DB-backed anti-spam checks if cache lock is unavailable
        }

        try {
            $spamBlock = $this->checkAntiSpam(
                $user,
                $validated['type'],
                trim($validated['id']),
                isset($validated['ep']) && trim($validated['ep']) !== '' ? trim($validated['ep']) : null,
                $body
            );
            if ($spamBlock !== null) {
                if ($lockAcquired && $lock) {
                    try {
                        $lock->release();
                    } catch (\Throwable) {
                    }
                }

                return $spamBlock;
            }

            $mediaData = null;
            $mediaMime = null;

            if ($rawMedia !== '') {
                $parsed = $this->validateMediaDataUrl($rawMedia);
                if ($parsed['error'] !== null) {
                    if ($lockAcquired && $lock) {
                        try {
                            $lock->release();
                        } catch (\Throwable) {
                        }
                    }

                    return response()->json(['error' => $parsed['error']], 422);
                }
                $mediaData = $parsed['dataUrl'];
                $mediaMime = $parsed['mime'];
            }

            $ep = isset($validated['ep']) && trim($validated['ep']) !== '' ? trim($validated['ep']) : null;
            $parentId = $validated['parent_id'] ?? null;

            if ($parentId !== null) {
                $parent = Comment::query()->find($parentId);
                if (! $parent || $parent->media_type !== $validated['type'] || $parent->media_id !== trim($validated['id'])) {
                    if ($lockAcquired && $lock) {
                        try {
                            $lock->release();
                        } catch (\Throwable) {
                        }
                    }

                    return response()->json(['error' => 'Parent comment not found.'], 404);
                }
                // Enforce 1-level nesting: replying to a reply attaches to its top-level parent
                $parentId = $parent->parent_id ?? $parent->id;
                $ep = $parent->episode_key;
            }

            $comment = Comment::create([
                'user_id' => $user->id,
                'media_type' => $validated['type'],
                'media_id' => trim($validated['id']),
                'episode_key' => $ep,
                'parent_id' => $parentId,
                'body' => $body !== '' ? $body : null,
                'media_data' => $mediaData,
                'media_mime' => $mediaMime,
                'is_spoiler' => (bool) ($validated['is_spoiler'] ?? false),
                'likes_count' => 0,
            ]);

            $comment->setRelation('user', $user);
            app(DiscordCommentNotifier::class)->notify($comment, $user, $request);

            $formatted = $this->serializeComment($comment, $user, []);
            if ($parentId === null) {
                $formatted['replies'] = [];
            }

            return response()->json([
                'ok' => true,
                'comment' => $formatted,
                'cooldownSeconds' => self::COOLDOWN_SECONDS,
            ], 201)->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            if ($lockAcquired && $lock) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                }
            }
            throw $e;
        }
    }

    /**
     * Database-backed anti-spam guard (works reliably across serverless instances).
     */
    private function checkAntiSpam(User $user, string $mediaType, string $mediaId, ?string $ep, string $body): ?JsonResponse
    {
        $now = now();

        // 1. Per-user cooldown between consecutive comments
        $latest = Comment::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->first(['id', 'created_at']);

        if ($latest && $latest->created_at) {
            $elapsed = $latest->created_at->diffInSeconds($now, false);
            if ($elapsed < self::COOLDOWN_SECONDS) {
                $wait = max(1, (int) ceil(self::COOLDOWN_SECONDS - $elapsed));

                return response()->json([
                    'error' => "Slow down! Please wait {$wait}s before posting again.",
                    'retryAfter' => $wait,
                ], 429)->header('Retry-After', (string) $wait);
            }
        }

        // 2. Short-window burst limit (max 5 comments per minute)
        $recentMinuteCount = Comment::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', $now->copy()->subMinute())
            ->count();

        if ($recentMinuteCount >= self::MAX_PER_MINUTE) {
            return response()->json([
                'error' => 'Too many comments in a short time. Please wait a minute before posting again.',
                'retryAfter' => 60,
            ], 429)->header('Retry-After', '60');
        }

        // 3. Hourly flood limit (max 30 comments per hour)
        $recentHourCount = Comment::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', $now->copy()->subHour())
            ->count();

        if ($recentHourCount >= self::MAX_PER_HOUR) {
            return response()->json([
                'error' => 'Hourly comment limit reached. Please try again later.',
                'retryAfter' => 300,
            ], 429)->header('Retry-After', '300');
        }

        // 4. Duplicate text flood guard on the same thread within 10 minutes
        if ($body !== '') {
            $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $body) ?? $body);
            $recentBodies = Comment::query()
                ->where('user_id', $user->id)
                ->where('media_type', $mediaType)
                ->where('media_id', $mediaId)
                ->when($ep !== null, fn ($q) => $q->where('episode_key', $ep))
                ->when($ep === null, fn ($q) => $q->whereNull('episode_key'))
                ->where('created_at', '>=', $now->copy()->subMinutes(10))
                ->whereNotNull('body')
                ->pluck('body');

            foreach ($recentBodies as $prevBody) {
                $prevNorm = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $prevBody)) ?? '');
                if ($prevNorm === $normalized) {
                    return response()->json([
                        'error' => 'You already posted this exact comment recently.',
                    ], 422);
                }
            }
        }

        return null;
    }

    public function toggleLike(Request $request, Comment $comment): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Please sign in to like comments.'], 401);
        }

        $result = DB::transaction(function () use ($comment, $user) {
            $exists = DB::table('comment_likes')
                ->where('comment_id', $comment->id)
                ->where('user_id', $user->id)
                ->exists();

            if ($exists) {
                DB::table('comment_likes')
                    ->where('comment_id', $comment->id)
                    ->where('user_id', $user->id)
                    ->delete();
                $liked = false;
            } else {
                DB::table('comment_likes')->insertOrIgnore([
                    'comment_id' => $comment->id,
                    'user_id' => $user->id,
                    'created_at' => now(),
                ]);
                $liked = true;
            }

            $count = DB::table('comment_likes')
                ->where('comment_id', $comment->id)
                ->count();

            $comment->likes_count = $count;
            $comment->save();

            return ['liked' => $liked, 'likesCount' => $count];
        });

        return response()->json([
            'ok' => true,
            'liked' => $result['liked'],
            'likesCount' => $result['likesCount'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        if ((int) $comment->user_id !== (int) $user->id) {
            return response()->json(['error' => 'You can only delete your own comments.'], 403);
        }

        $deletedCount = 1 + $comment->replies()->count();
        $comment->delete();

        return response()->json([
            'ok' => true,
            'deletedCount' => $deletedCount,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * @return array{dataUrl: ?string, mime: ?string, error: ?string}
     */
    private function validateMediaDataUrl(string $raw): array
    {
        if (! preg_match('#^data:image/(webp|jpeg|png|gif);base64,([A-Za-z0-9+/=\r\n]+)$#', $raw, $m)) {
            return ['dataUrl' => null, 'mime' => null, 'error' => 'Unsupported attachment format. Use JPG, PNG, WebP, or GIF.'];
        }

        $subtype = strtolower($m[1]);
        $mime = 'image/' . $subtype;
        $binary = base64_decode($m[2], true);

        if ($binary === false || strlen($binary) === 0) {
            return ['dataUrl' => null, 'mime' => null, 'error' => 'Invalid image data.'];
        }

        $maxBytes = $subtype === 'gif' ? self::MAX_GIF_BYTES : self::MAX_STATIC_BYTES;
        if (strlen($binary) > $maxBytes) {
            $label = $subtype === 'gif' ? '1.5 MB' : '256 KB';

            return ['dataUrl' => null, 'mime' => null, 'error' => "Attachment is too large (max {$label})."];
        }

        if ($subtype === 'gif' && ! str_starts_with($binary, 'GIF87a') && ! str_starts_with($binary, 'GIF89a')) {
            return ['dataUrl' => null, 'mime' => null, 'error' => 'Corrupted or invalid GIF file.'];
        }

        $info = @getimagesizefromstring($binary);
        if (! is_array($info)
            || ($info['mime'] ?? '') !== $mime
            || ($info[0] ?? 0) < 16 || ($info[1] ?? 0) < 16
            || ($info[0] ?? 0) > 2000 || ($info[1] ?? 0) > 2000) {
            return ['dataUrl' => null, 'mime' => null, 'error' => 'Corrupted or unsupported image dimensions.'];
        }

        return [
            'dataUrl' => 'data:' . $mime . ';base64,' . base64_encode($binary),
            'mime' => $mime,
            'error' => null,
        ];
    }

    /**
     * @param  array<int, int>  $likedMap
     * @return array<string, mixed>
     */
    private function serializeComment(Comment $comment, ?User $viewer, array $likedMap): array
    {
        $author = $comment->user;
        $username = (string) ($author?->username ?: $author?->name ?: 'user');

        return [
            'id' => (int) $comment->id,
            'parentId' => $comment->parent_id ? (int) $comment->parent_id : null,
            'body' => $comment->body ?? '',
            'mediaUrl' => $comment->media_data,
            'mediaMime' => $comment->media_mime,
            'isGif' => $comment->media_mime === 'image/gif',
            'isSpoiler' => (bool) $comment->is_spoiler,
            'likesCount' => (int) $comment->likes_count,
            'likedByMe' => isset($likedMap[(int) $comment->id]),
            'isOwner' => $viewer !== null && (int) $viewer->id === (int) $comment->user_id,
            'createdAtHuman' => $comment->created_at?->diffForHumans() ?? 'just now',
            'author' => [
                'id' => (int) $comment->user_id,
                'username' => $username,
                'initials' => strtoupper(mb_substr($username, 0, 2)),
                'avatarUrl' => $author?->avatarUrl(),
            ],
        ];
    }
}
