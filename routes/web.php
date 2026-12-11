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

// Manga & Anime comments API (session-aware, supports images & short GIFs)
Route::get('/api/comments', [CommentController::class, 'index'])->name('comments.index');
Route::post('/api/comments', [CommentController::class, 'store'])
    ->middleware(['auth', 'throttle:15,1'])
    ->name('comments.store');
Route::post('/api/comments/{comment}/like', [CommentController::class, 'toggleLike'])
    ->middleware(['auth', 'throttle:60,1'])
    ->name('comments.like');
Route::delete('/api/comments/{comment}', [CommentController::class, 'destroy'])
    ->middleware(['auth', 'throttle:30,1'])
    ->name('comments.destroy');

// Optional User Profile & Auth routes (untuk kompatibilitas)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
