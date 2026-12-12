<?php

namespace App\Services\Notifications;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DiscordCommentNotifier
{
    public function notify(Comment $comment, User $author, Request $request): void
    {
        $webhookUrl = trim((string) config('services.discord.comments_webhook', ''));
        if ($webhookUrl === '') {
            return;
        }

        try {
            $username = (string) ($author->username ?: $author->name ?: 'user');
            $isAnime = $comment->media_type === 'anime';
            $isReply = $comment->parent_id !== null;
            $typeLabel = $isAnime ? 'Anime' : 'Manga';
            $actionLabel = $isReply ? 'Reply' : 'Comment';

            $pageUrl = $this->resolvePageUrl($comment, $request);
            $avatarUrl = $this->resolveAbsoluteAvatarUrl($author, $request);

            $isGif = $comment->media_mime === 'image/gif';
            $rawBody = trim((string) ($comment->body ?? ''));
            if ($rawBody === '') {
                $description = $comment->media_data
                    ? ($isGif ? '*Sent a GIF*' : '*Sent an image*')
                    : '*Empty comment*';
            } else {
                $clipped = mb_strlen($rawBody) > 1500 ? mb_substr($rawBody, 0, 1497) . '...' : $rawBody;
                $description = $comment->is_spoiler ? '||' . $clipped . '||' : $clipped;
            }

            $mediaTitle = trim((string) $request->input('media_title', ''));
            if (mb_strlen($mediaTitle) > 180) {
                $mediaTitle = mb_substr($mediaTitle, 0, 177) . '...';
            }

            $locationParts = [$mediaTitle !== '' ? $mediaTitle : ($typeLabel . ' #' . $comment->media_id)];
            $epLabel = $this->formatEpisodeKey($comment->episode_key);
            if ($epLabel !== null) {
                $locationParts[] = $epLabel;
            }

            $fields = [
                [
                    'name' => 'Where',
                    'value' => implode(' · ', $locationParts),
                    'inline' => true,
                ],
            ];

            $flags = [];
            if ($comment->is_spoiler) {
                $flags[] = 'Spoiler';
            }
            if ($comment->media_data) {
                $flags[] = $isGif ? 'GIF' : 'Image';
            }
            if ($flags !== []) {
                $fields[] = [
                    'name' => 'Tags',
                    'value' => implode(' · ', $flags),
                    'inline' => true,
                ];
            }

            $embed = [
                'author' => array_filter([
                    'name' => '@' . $username,
                    'icon_url' => $avatarUrl,
                ]),
                'title' => ($isReply ? '↩️ ' : '💬 ') . "New {$typeLabel} {$actionLabel}",
                'url' => $pageUrl,
                'description' => $description,
                'color' => $comment->is_spoiler ? 15357964 : ($isAnime ? 1013358 : 16347926),
                'fields' => $fields,
                'footer' => [
                    'text' => 'BiblioCore · Comment #' . $comment->id,
                ],
                'timestamp' => ($comment->created_at ?? now())->toIso8601String(),
            ];

            $attachment = $this->extractMediaAttachment($comment);
            if ($attachment !== null) {
                $embed['image'] = ['url' => 'attachment://' . $attachment['filename']];
            }

            $payload = [
                'username' => 'BiblioCore Comments',
                'embeds' => [$embed],
                'allowed_mentions' => ['parse' => []],
            ];

            $client = Http::connectTimeout(2)->timeout(4);

            if ($attachment !== null) {
                $client
                    ->attach('files[0]', $attachment['binary'], $attachment['filename'])
                    ->post($webhookUrl, [
                        'payload_json' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]);
            } else {
                $client->asJson()->post($webhookUrl, $payload);
            }
        } catch (\Throwable $e) {
            Log::warning('Discord comment webhook failed: ' . $e->getMessage());
        }
    }

    private function formatEpisodeKey(?string $episodeKey): ?string
    {
        $raw = trim((string) $episodeKey);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^ep-(.+)$/i', $raw, $m)) {
            return 'Episode ' . $m[1];
        }
        if (preg_match('/^ch-(.+)$/i', $raw, $m)) {
            return 'Chapter ' . $m[1];
        }

        return $raw;
    }

    private function resolvePageUrl(Comment $comment, Request $request): string
    {
        $origin = rtrim((string) $request->getSchemeAndHttpHost(), '/');
        $referer = trim((string) $request->headers->get('referer', ''));

        if ($referer !== '' && str_starts_with($referer, $origin . '/')) {
            return $referer;
        }

        $path = $comment->media_type === 'anime'
            ? '/anime/' . rawurlencode((string) $comment->media_id)
            : '/manga/' . rawurlencode((string) $comment->media_id);

        return $origin . $path;
    }

    private function resolveAbsoluteAvatarUrl(User $author, Request $request): ?string
    {
        $relative = $author->avatarUrl();
        if (! $relative) {
            return null;
        }

        $origin = rtrim((string) $request->getSchemeAndHttpHost(), '/');
        if ($origin === '' || str_contains($origin, 'localhost') || str_contains($origin, '127.0.0.1')) {
            return null;
        }

        return $origin . $relative;
    }

    /**
     * @return array{binary: string, filename: string}|null
     */
    private function extractMediaAttachment(Comment $comment): ?array
    {
        $raw = (string) ($comment->media_data ?? '');
        if ($raw === '' || ! preg_match('#^data:image/(webp|jpeg|png|gif);base64,([A-Za-z0-9+/=\r\n]+)$#', $raw, $m)) {
            return null;
        }

        $binary = base64_decode($m[2], true);
        if ($binary === false || $binary === '') {
            return null;
        }

        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $prefix = $comment->is_spoiler ? 'SPOILER_' : '';

        return [
            'binary' => $binary,
            'filename' => $prefix . 'comment_' . $comment->id . '.' . $ext,
        ];
    }
}
