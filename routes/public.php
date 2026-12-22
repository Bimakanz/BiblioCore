<?php

use App\Http\Controllers\AccountSyncController;
use App\Http\Controllers\AnimeController;
use App\Http\Controllers\MangaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes (no session, edge-cache friendly)
|--------------------------------------------------------------------------
|
| These routes are intentionally registered WITHOUT the "web" middleware
| group. Manga pages are fully anonymous (favourites/history live in
| localStorage), so skipping session + CSRF lets Vercel cache the HTML at
| the edge and serve it instantly from the nearest POP.
|
*/

Route::get('/', [MangaController::class, 'index'])->name('manga.index');
Route::get('/landing', [MangaController::class, 'index'])->name('landing');

// Stateless edge-cacheable user avatar endpoint (JPG/PNG/WebP/GIF)
Route::get('/account/avatar/{userId}', [AccountSyncController::class, 'showAvatar'])
    ->whereNumber('userId')
    ->middleware('throttle:120,1')
    ->name('account.avatar.show');

// API Live Search Debounce
Route::get('/manga/api/live-search', [MangaController::class, 'liveSearch'])
    ->middleware('throttle:60,1')
    ->name('manga.api.live-search');

// Cache warm-up endpoint (token protected, see WARM_TOKEN env)
Route::get('/warm', [MangaController::class, 'warm'])
    ->middleware('throttle:10,1')
    ->name('manga.warm');
Route::get('/warm/diag', [MangaController::class, 'diag'])
    ->middleware('throttle:10,1')
    ->name('manga.warm.diag');

// Deployment marker: shows which server-side build is actually live.
Route::get('/version.json', function () {
    return response()->json([
        'cache' => \App\Services\Manga\MangaService::CACHE_VERSION,
        'asura' => class_exists(\App\Services\Manga\Providers\AsuraScansProvider::class),
        'parser' => \App\Services\Manga\Providers\MultiSourceProvider::PARSER_VERSION,
    ])->header('Cache-Control', 'no-store');
})->middleware('throttle:30,1')->name('version.json');

// Detail Manga, async chapter list & reader
Route::get('/manga/{id}/chapters.json', [MangaController::class, 'chaptersJson'])
    ->middleware('throttle:60,1')
    ->name('manga.chapters.json');
Route::get('/manga/{id}/chapter/{chapterId}/pages-json', [MangaController::class, 'chapterPagesJson'])
    ->middleware('throttle:60,1')
    ->name('manga.chapter.pages-json');
Route::get('/manga/{id}/chapter/{chapterId}', [MangaController::class, 'read'])->name('manga.read');
Route::get('/manga/{id}', [MangaController::class, 'show'])->name('manga.show');

// Anime mode (AniList catalogue + own HLS player, embed fallback)
Route::get('/anime', [AnimeController::class, 'index'])->name('anime.index');
Route::get('/anime/schedule', [AnimeController::class, 'schedule'])->name('anime.schedule');
Route::get('/anime/api/live-search', [AnimeController::class, 'liveSearch'])
    ->middleware('throttle:60,1')
    ->name('anime.api.live-search');
Route::get('/anime/proxy/playlist', [AnimeController::class, 'playlistProxy'])
    ->middleware('throttle:120,1')
    ->name('anime.proxy.playlist');
Route::get('/anime/proxy/segment', [AnimeController::class, 'segmentProxy'])
    ->middleware('throttle:360,1')
    ->name('anime.proxy.segment');
Route::get('/anime/proxy/file', [AnimeController::class, 'fileProxy'])
    ->middleware('throttle:180,1')
    ->name('anime.proxy.file');
Route::get('/anime/proxy/subtitle', [AnimeController::class, 'subtitleProxy'])
    ->middleware('throttle:120,1')
    ->name('anime.proxy.subtitle');
Route::get('/anime/subtitle/id.vtt', [AnimeController::class, 'translatedSubtitle'])
    ->middleware('throttle:15,1')
    ->name('anime.subtitle.id');
Route::get('/anime/subtitle/en-auto.vtt', [AnimeController::class, 'autoEnglishSubtitle'])
    ->middleware('throttle:15,1')
    ->name('anime.subtitle.en-auto');
Route::get('/anime/{id}/episodes.json', [AnimeController::class, 'episodesJson'])
    ->middleware('throttle:60,1')
    ->name('anime.episodes.json');
Route::get('/anime/{id}/recommendations.json', [AnimeController::class, 'recommendationsJson'])
    ->middleware('throttle:60,1')
    ->name('anime.recommendations.json');
Route::get('/anime/{id}/stream.json', [AnimeController::class, 'streamJson'])
    ->middleware('throttle:30,1')
    ->name('anime.stream.json');
Route::get('/anime/{id}/skip-times.json', [AnimeController::class, 'skipTimesJson'])
    ->middleware('throttle:60,1')
    ->name('anime.skip-times.json');
Route::get('/anime/{id}/modes.json', [AnimeController::class, 'modesJson'])
    ->middleware('throttle:60,1')
    ->name('anime.modes.json');
Route::get('/anime/{id}/watch', [AnimeController::class, 'watch'])->name('anime.watch');
Route::get('/anime/{id}', [AnimeController::class, 'show'])->name('anime.show');

// Proxy Gambar untuk Bypass Blokir ISP / Sensor DNS
Route::get('/manga/proxy/image', [MangaController::class, 'proxyImage'])
    ->middleware('throttle:240,1')
    ->name('manga.proxy.image');
