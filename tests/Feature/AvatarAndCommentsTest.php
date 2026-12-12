<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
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
        $pngRes = $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => $png])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $pngUrl = (string) $pngRes->json('avatarUrl');
        $this->assertStringStartsWith('/account/avatar/' . $user->id . '?v=', $pngUrl);

        // Public avatar route serves binary PNG with immutable cache header
        $this->get($pngUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // Appears in /account/me
        $this->actingAs($user)
            ->getJson('/account/me')
            ->assertOk()
            ->assertJsonPath('user.avatarUrl', $pngUrl);

        // Upload valid animated/static GIF avatar
        $gif = $this->makeGifDataUrl(64, 64);
        $gifRes = $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => $gif])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $gifUrl = (string) $gifRes->json('avatarUrl');
        $this->assertStringStartsWith('/account/avatar/' . $user->id . '?v=', $gifUrl);
        $this->assertNotSame($pngUrl, $gifUrl);

        $this->get($gifUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif');

        // Reject fake GIF payload without GIF header
        $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => 'data:image/gif;base64,' . base64_encode('not-a-real-gif')])
            ->assertStatus(422);

        // Remove avatar
        $this->actingAs($user)
            ->postJson('/account/avatar', ['avatar' => null])
            ->assertOk()
            ->assertJsonPath('avatarUrl', null);

        $this->assertNull($user->fresh()->avatar_data);
        $this->get('/account/avatar/' . $user->id)->assertNotFound();
    }

    public function test_profile_settings_page_username_and_password_updates(): void
    {
        $user = User::factory()->create([
            'username' => 'mimi_old',
            'password' => Hash::make('oldpass123'),
        ]);
        User::factory()->create(['username' => 'taken_name']);

        // Guest redirected to login
        $this->get('/profile')->assertRedirect('/login');

        // Authenticated user can view profile settings
        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Profile Settings');

        // Reject taken username
        $this->actingAs($user)
            ->postJson('/account/username', ['username' => 'taken_name'])
            ->assertStatus(422);

        // Update username successfully
        $this->actingAs($user)
            ->postJson('/account/username', ['username' => 'mimi_new'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('user.username', 'mimi_new');

        $this->assertSame('mimi_new', $user->fresh()->username);

        // Reject wrong current password
        $this->actingAs($user)
            ->postJson('/account/password', [
                'current_password' => 'wrongpass',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertStatus(422);

        // Update password successfully
        $this->actingAs($user)
            ->postJson('/account/password', [
                'current_password' => 'oldpass123',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
    }

    public function test_comments_support_text_gif_spoiler_replies_likes_and_owner_delete(): void
    {
        $alice = User::factory()->create(['username' => 'alice_dev']);
        $bob = User::factory()->create(['username' => 'bob_fan']);
        $gif = $this->makeGifDataUrl();

        // Guest cannot post
        $this->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '10165',
            'body' => 'Hello!',
        ])->assertStatus(401);

        // Alice posts a GIF-only spoiler comment on episode 12
        $createRes = $this->actingAs($alice)->postJson('/discussion/comments', [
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
        $this->getJson('/discussion/comments?type=anime&id=10165')
            ->assertOk()
            ->assertJsonPath('totalCount', 0);

        // Episode 12 thread DOES contain it
        $this->getJson('/discussion/comments?type=anime&id=10165&ep=ep-12')
            ->assertOk()
            ->assertJsonPath('totalCount', 1);

        // Bob replies to Alice's comment
        $this->actingAs($bob)->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '10165',
            'ep' => 'ep-12',
            'parent_id' => $commentId,
            'body' => 'That scene was hilarious!',
        ])->assertStatus(201)
            ->assertJsonPath('comment.parentId', $commentId);

        // Bob likes Alice's comment, then unlikes it
        $this->actingAs($bob)->postJson("/discussion/comments/{$commentId}/like")
            ->assertOk()
            ->assertJsonPath('liked', true)
            ->assertJsonPath('likesCount', 1);

        $this->actingAs($bob)->postJson("/discussion/comments/{$commentId}/like")
            ->assertOk()
            ->assertJsonPath('liked', false)
            ->assertJsonPath('likesCount', 0);

        // Bob cannot delete Alice's comment
        $this->actingAs($bob)->deleteJson("/discussion/comments/{$commentId}")
            ->assertStatus(403);

        // Alice can delete her own comment (cascades reply)
        $this->actingAs($alice)->deleteJson("/discussion/comments/{$commentId}")
            ->assertOk()
            ->assertJsonPath('deletedCount', 2);

        $this->assertSame(0, Comment::count());
    }

    public function test_comments_enforce_anti_spam_honeypot_cooldown_and_duplicate_guard(): void
    {
        $user = User::factory()->create(['username' => 'spam_tester']);

        // 1. Honeypot filled -> rejected
        $this->actingAs($user)->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '21',
            'body' => 'Bot comment',
            'website' => 'https://spam.example',
        ])->assertStatus(422);

        // 2. First legitimate comment succeeds
        $this->actingAs($user)->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '21',
            'body' => 'Great episode!',
        ])->assertStatus(201);

        // 3. Immediate second comment hits cooldown (429)
        $this->actingAs($user)->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '21',
            'body' => 'Second rapid comment!',
        ])->assertStatus(429)
            ->assertJsonStructure(['error', 'retryAfter']);

        // 4. After cooldown passes, duplicate text on same thread is still rejected (422)
        $this->travel(10)->seconds();
        $this->actingAs($user)->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '21',
            'body' => '  great   episode! ',
        ])->assertStatus(422);

        // 5. After cooldown passes, a different comment succeeds
        $this->actingAs($user)->postJson('/discussion/comments', [
            'type' => 'anime',
            'id' => '21',
            'body' => 'Loved the ending theme too.',
        ])->assertStatus(201);
    }

    public function test_new_comment_dispatches_discord_webhook_notification(): void
    {
        config(['services.discord.comments_webhook' => 'https://discord.example.test/api/webhooks/123/abc']);
        Http::fake(['*' => Http::response('', 204)]);

        $user = User::factory()->create(['username' => 'bima_discord']);

        $this->actingAs($user)
            ->withHeaders(['Referer' => 'https://biblio-core.vercel.app/anime/10165/watch?ep=12&n=12'])
            ->postJson('/discussion/comments', [
                'type' => 'anime',
                'id' => '10165',
                'media_title' => 'Nichijou',
                'ep' => 'ep-12',
                'body' => 'Spoiler alert: Nano wins!',
                'is_spoiler' => true,
            ])
            ->assertStatus(201);

        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://discord.example.test/api/webhooks/123/abc') {
                return false;
            }
            $embed = $request->data()['embeds'][0] ?? [];
            $where = $embed['fields'][0]['value'] ?? '';

            return ($embed['author']['name'] ?? '') === '@bima_discord'
                && ($embed['description'] ?? '') === '||Spoiler alert: Nano wins!||'
                && $where === 'Nichijou · Episode 12'
                && str_contains((string) ($embed['title'] ?? ''), 'New Anime Comment');
        });
    }
}
