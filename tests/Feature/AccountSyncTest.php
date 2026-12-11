<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_registers_with_username_only_and_migrates_browser_history_snapshot(): void
    {
        $snapshot = [
            'animeHistory' => [
                [
                    'id' => '10165',
                    'title' => 'Nichijou',
                    'coverUrl' => 'https://cdn.example/nichijou.jpg',
                    'episodeId' => 'ep-12',
                    'episodeNumber' => 12,
                    'positionSec' => 684,
                    'durationSec' => 1420,
                    'finished' => false,
                    'updatedAt' => 1765000000000,
                ],
            ],
            'mangaHistory' => [
                [
                    'id' => 'al_105398',
                    'title' => 'Solo Leveling',
                    'coverUrl' => 'https://cdn.example/solo.jpg',
                    'chapterId' => 'ch-45',
                    'chapterNumber' => '45',
                    'source' => 'Kiryuu',
                    'language' => 'id',
                    'page' => 14,
                    'totalPages' => 38,
                    'updatedAt' => 1765000000000,
                ],
            ],
            'animeFavorites' => [
                ['id' => '10165', 'title' => 'Nichijou', 'coverUrl' => 'https://cdn.example/nichijou.jpg', 'status' => 'Finished'],
            ],
            'mangaFavorites' => [],
        ];

        $response = $this->post('/register', [
            'username' => 'bima_reader',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'library_snapshot' => json_encode($snapshot),
        ]);

        $response->assertRedirect(route('manga.index'));
        $this->assertAuthenticated();

        $user = User::where('username', 'bima_reader')->firstOrFail();
        $this->assertNull($user->email);

        $me = $this->getJson('/account/me');
        $me->assertOk()
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('user.username', 'bima_reader')
            ->assertJsonPath('user.initials', 'BI')
            ->assertJsonPath('library.animeHistory.0.title', 'Nichijou')
            ->assertJsonPath('library.animeHistory.0.episodeNumber', 12)
            ->assertJsonPath('library.animeHistory.0.positionSec', 684)
            ->assertJsonPath('library.mangaHistory.0.chapterNumber', '45')
            ->assertJsonPath('library.mangaHistory.0.page', 14);
    }

    public function test_login_merges_browser_history_with_existing_account_newest_wins(): void
    {
        $user = User::create([
            'name' => 'kuro_dev',
            'username' => 'kuro_dev',
            'email' => null,
            'password' => bcrypt('pass1234'),
            'role' => 'member',
        ]);

        $user->libraryState()->create([
            'anime_history' => [
                [
                    'id' => '10165',
                    'title' => 'Nichijou',
                    'episodeNumber' => 10,
                    'positionSec' => 200,
                    'durationSec' => 1420,
                    'updatedAt' => 1000,
                ],
                [
                    'id' => '154587',
                    'title' => 'Frieren',
                    'episodeNumber' => 5,
                    'positionSec' => 500,
                    'durationSec' => 1440,
                    'updatedAt' => 3000,
                ],
            ],
            'manga_history' => [],
            'anime_favorites' => [],
            'manga_favorites' => [],
            'synced_at' => now(),
        ]);

        $guestSnapshot = [
            'animeHistory' => [
                [
                    'id' => '10165',
                    'title' => 'Nichijou',
                    'episodeNumber' => 12,
                    'positionSec' => 700,
                    'durationSec' => 1420,
                    'updatedAt' => 5000, // newer than account's 1000 -> wins
                ],
            ],
            'mangaHistory' => [],
            'animeFavorites' => [],
            'mangaFavorites' => [],
        ];

        $this->post('/login', [
            'username' => 'kuro_dev',
            'password' => 'pass1234',
            'library_snapshot' => json_encode($guestSnapshot),
        ])->assertRedirect(route('manga.index'));

        $me = $this->getJson('/account/me')->assertOk();
        $history = $me->json('library.animeHistory');

        $this->assertCount(2, $history);
        $this->assertSame('10165', $history[0]['id']);
        $this->assertSame(12, $history[0]['episodeNumber']);
        $this->assertSame(700, $history[0]['positionSec']);
        $this->assertSame('154587', $history[1]['id']);
    }

    public function test_sync_endpoint_supports_replace_mode_for_deletions_and_logout_clears_session(): void
    {
        $user = User::create([
            'name' => 'sync_user',
            'username' => 'sync_user',
            'email' => null,
            'password' => bcrypt('pass1234'),
            'role' => 'member',
        ]);

        $this->actingAs($user)
            ->postJson('/account/sync', [
                'mode' => 'merge',
                'animeHistory' => [
                    ['id' => '1', 'title' => 'One Piece', 'episodeNumber' => 1, 'positionSec' => 45, 'updatedAt' => 100],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'library.animeHistory');

        // Replace mode persists explicit user deletion
        $this->actingAs($user)
            ->postJson('/account/sync', [
                'mode' => 'replace',
                'animeHistory' => [],
            ])
            ->assertOk()
            ->assertJsonCount(0, 'library.animeHistory');

        $this->actingAs($user)->post('/logout')->assertRedirect('/');

        $this->getJson('/account/me')
            ->assertOk()
            ->assertJsonPath('authenticated', false)
            ->assertJsonPath('user', null);
    }
}
