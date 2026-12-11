<?php

use App\Http\Controllers\AccountSyncController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - BiblioManga (authenticated area)
|--------------------------------------------------------------------------
|
| Public manga pages live in routes/public.php and are registered without
| the "web" middleware group so Vercel can cache them at the edge.
|
*/

// Account state hydration, avatar & cloud library sync (always uncached, session-aware)
Route::get('/account/me', [AccountSyncController::class, 'me'])->name('account.me');
Route::post('/account/sync', [AccountSyncController::class, 'sync'])
    ->middleware(['auth', 'throttle:60,1'])
    ->name('account.sync');
Route::post('/account/avatar', [AccountSyncController::class, 'updateAvatar'])
    ->middleware(['auth', 'throttle:15,1'])
    ->name('account.avatar');
Route::post('/account/username', [AccountSyncController::class, 'updateUsername'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('account.username');
Route::post('/account/password', [AccountSyncController::class, 'updatePassword'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('account.password');

// Manga & Anime comments endpoints (kept outside /api/* so Vercel's /api/index.php rewrite does not strip the prefix)
Route::get('/discussion/comments', [CommentController::class, 'index'])->name('comments.index');
Route::post('/discussion/comments', [CommentController::class, 'store'])
    ->middleware(['auth', 'throttle:12,1'])
    ->name('comments.store');
Route::post('/discussion/comments/{comment}/like', [CommentController::class, 'toggleLike'])
    ->middleware(['auth', 'throttle:45,1'])
    ->name('comments.like');
Route::delete('/discussion/comments/{comment}', [CommentController::class, 'destroy'])
    ->middleware(['auth', 'throttle:20,1'])
    ->name('comments.destroy');

// Optional User Profile & Auth routes (untuk kompatibilitas)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
