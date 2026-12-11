<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvatarAndCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function makePngDataUrl(int $width = 32, int $height = 32): string
    {
        $im = imagecreatetruecolor($width, $height);
        $teal = imagecolorallocate($im, 15, 118, 110);
        imagefill($im, 0, 0, $teal);
        ob_start();
        imagepng($im);
        $raw = (string) ob_get_clean();
        imagedestroy($im);

        return 'data:image/png;base64,' . base64_encode($raw);
    }

    private function makeGifDataUrl(int $width = 24, int $height = 24): string
    {
        $im = imagecreatetruecolor($width, $height);
        $orange = imagecolorallocate($im, 249, 115, 22);
        imagefill($im, 0, 0, $orange);
        ob_start();
        imagegif($im);
        $raw = (string) ob_get_clean();
        imagedestroy($im);

        return 'data:image/gif;base64,' . base64_encode($raw);
    }

    public function test_user_can_upload_and_remove_profile_picture(): void
    {
        $user = User::factory()->create(['username' => 'bima_test']);
        $png = $this->makePngDataUrl(64, 64);

        // Reject invalid payload
        $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => 'not-an-image'])
            ->assertStatus(422);

        // Upload valid PNG
        $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => $png])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('avatarUrl', $png);

        // Appears in /account/me
        $this->actingAs($user)
            ->getJson('/account/me')
            ->assertOk()
            ->assertJsonPath('user.avatarUrl', $png);

        // Remove avatar
        $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => null])
            ->assertOk()
            ->assertJsonPath('avatarUrl', null);

        $this->assertNull($user->fresh()->avatar_data);
    }

    public function test_comments_support_text_gif_spoiler_replies_likes_and_owner_delete(): void
    {
        $alice = User::factory()->create(['username' => 'alice_dev']);
        $bob = User::factory()->create(['username' => 'bob_fan']);
        $gif = $this->makeGifDataUrl();

        // Guest cannot post
        $this->postJson('/api/comments', [
            'type' => 'anime',
            'id' => '10165',
            'body' => 'Hello!',
        ])->assertStatus(401);

        // Alice posts a GIF-only spoiler comment on episode 12
        $createRes = $this->actingAs($alice)->postJson('/api/comments', [
            'type' => 'anime',
            'id' => '10165',
            'ep' => 'ep-12',
            'media' => $gif,
            'is_spoiler' => true,
        ]);
        $createRes->assertStatus(201)
            ->assertJsonPath('comment.isGif', true)
            ->assertJsonPath('comment.isSpoiler', true)
            ->assertJsonPath('comment.author.username', 'alice_dev');

        $commentId = (int) $createRes->json('comment.id');

        // Series-level thread should NOT contain ep-12 comment
        $this->getJson('/api/comments?type=anime&id=10165')
            ->assertOk()
            ->assertJsonPath('totalCount', 0);

        // Episode 12 thread DOES contain it
        $this->getJson('/api/comments?type=anime&id=10165&ep=ep-12')
            ->assertOk()
            ->assertJsonPath('totalCount', 1);

        // Bob replies to Alice's comment
        $this->actingAs($bob)->postJson('/api/comments', [
            'type' => 'anime',
            'id' => '10165',
            'ep' => 'ep-12',
            'parent_id' => $commentId,
            'body' => 'That scene was hilarious!',
        ])->assertStatus(201)
            ->assertJsonPath('comment.parentId', $commentId);

        // Bob likes Alice's comment, then unlikes it
        $this->actingAs($bob)->postJson("/api/comments/{$commentId}/like")
            ->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('likesCount', 1);

        $this->actingAs($bob)->postJson("/api/comments/{$commentId}/like")
            ->assertOk()
            ->assertJsonPath('liked', false)
            ->assertJsonPath('likesCount', 0);

        // Bob cannot delete Alice's comment
        $this->actingAs($bob)->deleteJson("/api/comments/{$commentId}")
            ->assertStatus(403);

        // Alice can delete her own comment (cascades reply)
        $this->actingAs($alice)->deleteJson("/api/comments/{$commentId}")
            ->assertOk()
            ->assertJsonPath('deletedCount', 2);

        $this->assertSame(0, Comment::count());
    }
}
