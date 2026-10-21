<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ThemeController;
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
 * The component gallery. Development only: it exists to be looked at while
 * the design system is being built, and has no place on a real server.
 * The test environment keeps it so one request can prove every component
 * still renders together.
 */
if (app()->environment('local', 'testing')) {
    Route::view('ui-kit', 'ui-kit')->name('ui-kit');
}
