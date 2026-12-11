<?php

use App\Http\Controllers\AccountSyncController;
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

// Account state hydration & cloud library sync (always uncached, session-aware)
Route::get('/account/me', [AccountSyncController::class, 'me'])->name('account.me');
Route::post('/account/sync', [AccountSyncController::class, 'sync'])
    ->middleware(['auth', 'throttle:60,1'])
    ->name('account.sync');

// Optional User Profile & Auth routes (untuk kompatibilitas)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
