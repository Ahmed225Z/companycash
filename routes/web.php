<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\ExpenseAttachmentController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ThemeController;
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

/*
 * The language this browser reads in. Outside the auth group on purpose:
 * someone who cannot read the sign-in screen has to be able to switch it.
 */
Route::post('settings/language', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware('auth')->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::view('categories', 'categories.index')->name('categories.index');

    Route::view('expenses', 'expenses.index')->name('expenses.index');

    /*
     * Every category that is over its limit, close to it, or short of its
     * minimum. The long form of the banner the other screens carry.
     */
    Route::view('limits', 'limits.index')->name('limits.index');

    /*
     * What was deleted, and the way back. Nothing on this screen counts
     * towards anything until it is restored from it.
     */
    Route::view('trash', 'trash.index')->name('trash.index');

    /*
     * A receipt or an invoice, served from the private disk rather than
     * from a public URL — see ExpenseAttachmentController.
     */
    Route::get('expenses/{expense}/attachment', [ExpenseAttachmentController::class, 'show'])
        ->whereNumber('expense')
        ->name('expenses.attachment');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Remembers the appearance choice beyond this browser.
    Route::post('settings/theme', [ThemeController::class, 'update'])->name('theme.update');
});

/*
 * The component gallery. Registered everywhere so that the guard itself can
 * be tested, and hidden behind that guard: on a real server the page 404s.
 */
Route::view('ui-kit', 'ui-kit')
    ->middleware(DevelopmentOnly::class)
    ->name('ui-kit');
