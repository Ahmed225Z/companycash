<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CompanyLogoController;
use App\Http\Controllers\ExpenseAttachmentController;
use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\ImportErrorsController;
use App\Http\Controllers\ImportTemplateController;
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
     * One period, read along one dimension, shown before it is handed
     * over as a file. The sidebar has been pointing here all along; the
     * screen is the seventh destination to wake up (D-067).
     */
    Route::view('reports', 'reports.index')->name('reports.index');

    /*
     * Data in and out: the backup on one side, and the import with its
     * column mapping and preview on the other.
     */
    Route::view('data', 'data.index')->name('data.index');

    /*
     * The whole database in one JSON file, streamed as it is read. A link
     * and not a Livewire action, for the reason BackupController gives.
     */
    Route::get('data/backup', [BackupController::class, 'show'])->name('data.backup');

    /*
     * The blank file to fill in, and the reasons a file's rows were
     * refused. Links rather than Livewire actions: neither one carries
     * any state off a screen — see the two controllers.
     */
    Route::get('data/template/{format}', [ImportTemplateController::class, 'show'])
        ->where('format', '[a-z]+')
        ->name('data.template');

    Route::get('data/imports/{batch}/errors', [ImportErrorsController::class, 'show'])
        ->whereNumber('batch')
        ->name('data.import-errors');

    /*
     * A receipt or an invoice, served from the private disk rather than
     * from a public URL — see ExpenseAttachmentController.
     */
    Route::get('expenses/{expense}/attachment', [ExpenseAttachmentController::class, 'show'])
        ->whereNumber('expense')
        ->name('expenses.attachment');

    /*
     * An export a worker built, waiting in the tray. Private disk, one
     * directory per account — see ExportDownloadController. The pattern
     * keeps a name a name: no slashes, so nothing dressed up as a path
     * reaches another account's files.
     */
    Route::get('exports/{name}', [ExportDownloadController::class, 'show'])
        ->where('name', '[A-Za-z0-9._-]+')
        ->name('exports.download');

    /*
     * What the system runs on: the company's own name and mark, the
     * language and display, and the two figures the limits are read
     * against. The last destination in the sidebar to wake up (D-068).
     */
    Route::view('settings', 'settings.index')->name('settings.index');

    /*
     * The company's logo, off the private disk. A route rather than
     * public/storage, for the reason the controller gives.
     */
    Route::get('settings/logo', [CompanyLogoController::class, 'show'])->name('settings.logo');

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
