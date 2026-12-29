<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_identical_or_timestamp_only_sync_skips_database_update(): void
    {
        $user = User::create([
            'name' => 'quiet_sync',
            'username' => 'quiet_sync',
            'email' => null,
            'password' => bcrypt('pass1234'),
            'role' => 'member',
        ]);

        $payload = [
            'mode' => 'merge',
            'animeHistory' => [
                [
                    'id' => '1887',
                    'title' => 'Lucky Star',
                    'coverUrl' => 'https://cdn.example/lucky.jpg',
                    'bannerUrl' => '',
                    'episodeId' => 'ep-4',
                    'episodeNumber' => 4,
                    'positionSec' => 300,
                    'durationSec' => 1420,
                    'server' => 'sanka',
                    'audio' => 'sub',
                    'finished' => false,
                    'updatedAt' => 1765000000000,
                    'watchedAt' => '2026-12-26T10:00:00Z',
                ],
            ],
            'mangaHistory' => [
                [
                    'id' => 'al_105398',
                    'title' => 'Solo Leveling',
                    'coverUrl' => 'https://cdn.example/solo.jpg',
                    'chapterId' => 'ch-10',
                    'chapterNumber' => '10',
                    'chapterTitle' => '',
                    'source' => 'MangaDex',
                    'language' => 'id',
                    'readPath' => null,
                    'page' => 5,
                    'totalPages' => 24,
                    'updatedAt' => 1765000000000,
                    'readAt' => '26 Dec, 10:00 AM',
                ],
            ],
            'animeFavorites' => [
                ['id' => '1887', 'title' => 'Lucky Star', 'coverUrl' => 'https://cdn.example/lucky.jpg', 'status' => 'Finished'],
            ],
            'mangaFavorites' => [],
        ];

        $this->actingAs($user)
            ->postJson('/account/sync', $payload)
            ->assertOk()
            ->assertJsonPath('library.animeHistory.0.positionSec', 300);

        $initialSyncedAt = $user->libraryState()->value('synced_at');
        $this->assertNotNull($initialSyncedAt);

        $this->travel(5)->seconds();
        DB::enableQueryLog();
        DB::flushQueryLog();

        $timestampOnlyPayload = $payload;
        $timestampOnlyPayload['animeHistory'][0]['updatedAt'] = 1765000099000;
        $timestampOnlyPayload['animeHistory'][0]['watchedAt'] = '2026-12-26T10:05:00Z';
        $timestampOnlyPayload['mangaHistory'][0]['updatedAt'] = 1765000099000;
        $timestampOnlyPayload['mangaHistory'][0]['readAt'] = '26 Dec, 10:05 AM';

        $this->actingAs($user)
            ->postJson('/account/sync', $timestampOnlyPayload)
            ->assertOk()
            ->assertJsonPath('library.animeHistory.0.positionSec', 300);

        $updateQueries = array_filter(
            DB::getQueryLog(),
            fn (array $q) => str_contains(strtolower($q['query']), 'update')
                && str_contains(strtolower($q['query']), 'user_library_states')
        );
        $this->assertCount(0, $updateQueries);
        $this->assertSame((string) $initialSyncedAt, (string) $user->libraryState()->value('synced_at'));

        // A real position change must still persist with an UPDATE.
        DB::flushQueryLog();
        $changedPayload = $timestampOnlyPayload;
        $changedPayload['animeHistory'][0]['positionSec'] = 330;
        $changedPayload['animeHistory'][0]['updatedAt'] = 1765000199000;

        $this->actingAs($user)
            ->postJson('/account/sync', $changedPayload)
            ->assertOk()
            ->assertJsonPath('library.animeHistory.0.positionSec', 330);

        $realUpdateQueries = array_filter(
            DB::getQueryLog(),
            fn (array $q) => str_contains(strtolower($q['query']), 'update')
                && str_contains(strtolower($q['query']), 'user_library_states')
        );
        $this->assertGreaterThanOrEqual(1, count($realUpdateQueries));
        $this->assertSame(330, $user->libraryState()->first()->anime_history[0]['positionSec']);
    }

    public function test_compact_keepalive_merge_preserves_existing_favorites_and_updates_last_watched(): void
    {
        $user = User::create([
            'name' => 'cross_device',
            'username' => 'cross_device',
            'email' => null,
            'password' => bcrypt('pass1234'),
            'role' => 'member',
        ]);

        // Device A saves episode 4 + favorites.
        $this->actingAs($user)
            ->postJson('/account/sync', [
                'mode' => 'merge',
                'animeHistory' => [
                    [
                        'id' => '1887',
                        'title' => 'Lucky Star',
                        'coverUrl' => 'https://cdn.example/lucky.jpg',
                        'bannerUrl' => '',
                        'episodeId' => 'ep-4',
                        'episodeNumber' => 4,
                        'positionSec' => 120,
                        'durationSec' => 1420,
                        'server' => '',
                        'audio' => 'sub',
                        'finished' => false,
                        'updatedAt' => 1765000000000,
                        'watchedAt' => '2026-12-28T10:00:00Z',
                    ],
                ],
                'mangaHistory' => [],
                'animeFavorites' => [
                    ['id' => '1887', 'title' => 'Lucky Star', 'coverUrl' => 'https://cdn.example/lucky.jpg', 'status' => 'Finished'],
                ],
                'mangaFavorites' => [
                    ['id' => 'al_105398', 'title' => 'Solo Leveling', 'coverUrl' => 'https://cdn.example/solo.jpg', 'status' => 'Finished'],
                ],
            ])
            ->assertOk();

        // Device B sends compact keepalive merge payload (histories only, no favorites keys).
        $this->actingAs($user)
            ->postJson('/account/sync', [
                'mode' => 'merge',
                'animeHistory' => [
                    [
                        'id' => '1887',
                        'title' => 'Lucky Star',
                        'coverUrl' => 'https://cdn.example/lucky.jpg',
                        'bannerUrl' => '',
                        'episodeId' => 'ep-5',
                        'episodeNumber' => 5,
                        'positionSec' => 420,
                        'durationSec' => 1420,
                        'server' => '',
                        'audio' => 'sub',
                        'finished' => false,
                        'updatedAt' => 1765000500000,
                        'watchedAt' => '2026-12-29T10:00:00Z',
                    ],
                ],
                'mangaHistory' => [],
            ])
            ->assertOk()
            ->assertJsonPath('library.animeHistory.0.episodeNumber', 5)
            ->assertJsonPath('library.animeHistory.0.positionSec', 420)
            ->assertJsonCount(1, 'library.animeFavorites')
            ->assertJsonPath('library.animeFavorites.0.id', '1887')
            ->assertJsonCount(1, 'library.mangaFavorites')
            ->assertJsonPath('library.mangaFavorites.0.id', 'al_105398');
    }
}
