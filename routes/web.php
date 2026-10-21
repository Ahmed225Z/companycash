<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\UiKitController;
use App\Http\Middleware\DevelopmentOnly;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

/*
 * Self-registration is intentionally unavailable: accounts are created by
 * seeding or by an administrator, never from the public side.
 */
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Remembers the appearance choice beyond this browser.
    Route::post('settings/theme', [ThemeController::class, 'update'])->name('theme.update');
});

/*
 * The component gallery. Registered everywhere so that the guard itself can
 * be tested, and hidden behind that guard: on a real server the page 404s.
 */
Route::get('ui-kit', UiKitController::class)
    ->middleware(DevelopmentOnly::class)
    ->name('ui-kit');
