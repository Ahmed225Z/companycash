<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CompanyLogoController;
use App\Http\Controllers\ExpenseAttachmentController;
use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportErrorsController;
use App\Http\Controllers\ImportReconciliationController;
use App\Http\Controllers\ImportTemplateController;
use App\Http\Controllers\IncomeAttachmentController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ThemeController;
use App\Http\Middleware\DevelopmentOnly;
use Illuminate\Support\Facades\Route;

/*
 * Every screen below names the permission that opens it, and the name is
 * the one in App\Domain\Access\Enums\Ability — the same name the sidebar
 * filters on and the same name the matrix in Role answers. Reading this
 * file is how you see §4 of the specification applied to the system: who
 * reaches the figures, who reaches the tree and the settings, who may
 * bring a file in, and who may take the database out (D-073).
 */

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
    /*
     * Wherever this person's work starts. Not a redirect to the
     * dashboard any more: that screen is the financial reports, and one
     * of the three roles may not read them — see HomeController.
     */
    Route::get('/', HomeController::class)->name('home');

    Route::view('dashboard', 'dashboard')
        ->middleware('can:reports.financial')
        ->name('dashboard');

    /*
     * The tree is row 8 of the matrix — "the settings, the taxes and the
     * categories" — so it opens for the manager and for nobody else. It
     * decides what every figure in the system is filed under, which is
     * why it sits with the settings rather than with the expenses.
     */
    Route::view('categories', 'categories.index')
        ->middleware('can:settings.manage')
        ->name('categories.index');

    Route::view('expenses', 'expenses.index')
        ->middleware('can:entries.record')
        ->name('expenses.index');

    /*
     * The money coming in (§6, P12.10). Row 1 of the matrix says "record
     * income and expenses" in one breath, so it opens behind the same
     * ability as the expenses and for the same two roles.
     */
    Route::view('income', 'income.index')
        ->middleware('can:entries.record')
        ->name('income.index');

    /*
     * What the clients owe (§7), and what comes round by itself (§3-8).
     * Recording either is recording an entry, so both are row 1; writing
     * a debt off is the general manager's, and the component asks (D-088).
     */
    Route::view('receivables', 'receivables.index')
        ->middleware('can:entries.record')
        ->name('receivables.index');

    Route::view('recurring', 'recurring.index')
        ->middleware('can:entries.record')
        ->name('recurring.index');

    /*
     * The month's payroll sheet (§9), behind an ability of its own: §9
     * gives the approval to the office manager, who does not reach the
     * employees' screen (D-089).
     */
    Route::view('payroll', 'payroll.index')
        ->middleware('can:payroll.manage')
        ->name('payroll.index');

    /*
     * The monthly indicators (§10-أ), for whoever reads the reports, and
     * a salesperson's own month (§15-9).
     */
    Route::view('indicators', 'indicators.index')
        ->middleware('can:reports.financial')
        ->name('indicators.index');

    Route::view('my-sales', 'my-sales.index')
        ->middleware('can:reports.sales-own')
        ->name('my-sales.index');

    /*
     * The owners' money and the assets (§8). Row 8's (D-087).
     */
    Route::view('capital', 'capital.index')
        ->middleware('can:settings.manage')
        ->name('capital.index');

    /*
     * Who the money comes from — row 5 of the matrix, and the screen
     * that row splits in two. It opens behind the *narrow* ability on
     * purpose: all three roles reach it, and what differs is the list
     * they are shown and the rows they may change, which the component
     * scopes and ClientPolicy answers per row (P12.6).
     */
    Route::view('clients', 'clients.index')
        ->middleware('can:clients.manage-own')
        ->name('clients.index');

    /*
     * The lists the income screen chooses from: the services, the kinds
     * of direct cost, the client sources, the exchange rates (§5). Behind
     * the wide half of the same row — the office manager maintains them, the
     * salesperson does not see the screen — and the tax rate inside it is
     * row 8's, so it is the manager's alone (D-078).
     */
    Route::view('base-data', 'base-data.index')
        ->middleware('can:clients.manage')
        ->name('base-data.index');

    /*
     * The people the company pays, and the team each of them was on in
     * each month (§3-2, P12.7). The matrix has no row for the payroll, so
     * the screen opens behind row 9 — the same permission as the accounts
     * and the trail, and for the same reason the trail took it: a salary
     * and a hiring date belong to whoever decides who the people are. The
     * month's payroll sheet is P14.1 and gets its own row of §4 (D-079).
     */
    Route::view('employees', 'employees.index')
        ->middleware('can:users.manage')
        ->name('employees.index');

    /*
     * Every category that is over its limit, close to it, or short of its
     * minimum. The long form of the banner the other screens carry.
     */
    Route::view('limits', 'limits.index')
        ->middleware('can:reports.financial')
        ->name('limits.index');

    /*
     * What was deleted, and the way back. Nothing on this screen counts
     * towards anything until it is restored from it.
     */
    Route::view('trash', 'trash.index')
        ->middleware('can:entries.modify')
        ->name('trash.index');

    /*
     * One period, read along one dimension, shown before it is handed
     * over as a file. The sidebar has been pointing here all along; the
     * screen is the seventh destination to wake up (D-067).
     */
    Route::view('reports', 'reports.index')
        ->middleware('can:reports.financial')
        ->name('reports.index');

    /*
     * What is waiting for approval, income and expenses together. Row 3:
     * the component lists only what this person may approve (D-085).
     */
    Route::view('approvals', 'approvals.index')
        ->middleware('can:entries.approve')
        ->name('approvals.index');

    /*
     * The months, and which of them are closed (§4, P12.11). Row 4 is the
     * general manager's alone, closing and opening both (D-085).
     */
    Route::view('periods', 'periods.index')
        ->middleware('can:period.lock')
        ->name('periods.index');

    /*
     * Data in and out: the backup on one side, and the import with its
     * column mapping and preview on the other.
     */
    /*
     * Row 10 is two abilities, and this is where the difference shows:
     * the screen opens for whoever may bring a file in, and the backup
     * card on it is drawn only for whoever may take the whole database
     * out — the office manager imports, the manager does both.
     */
    Route::view('data', 'data.index')
        ->middleware('can:data.import')
        ->name('data.index');

    /*
     * The whole database in one JSON file, streamed as it is read. A link
     * and not a Livewire action, for the reason BackupController gives.
     */
    Route::get('data/backup', [BackupController::class, 'show'])
        ->middleware('can:data.backup')
        ->name('data.backup');

    // One of the daily backups. The pattern keeps a name a name.
    Route::get('data/backups/{name}', [BackupController::class, 'kept'])
        ->where('name', '[A-Za-z0-9._-]+')
        ->middleware('can:data.backup')
        ->name('data.backups.show');

    /*
     * The blank file to fill in, and the reasons a file's rows were
     * refused. Links rather than Livewire actions: neither one carries
     * any state off a screen — see the two controllers.
     */
    Route::get('data/template/{format}/{kind?}', [ImportTemplateController::class, 'show'])
        ->where('format', '[a-z]+')
        ->middleware('can:data.import')
        ->name('data.template');

    Route::get('data/imports/{batch}/errors', [ImportErrorsController::class, 'show'])
        ->whereNumber('batch')
        ->middleware('can:data.import')
        ->name('data.import-errors');

    // What the file said and what the system says, side by side (§11).
    Route::get('data/imports/{batch}/reconciliation/{format}', [ImportReconciliationController::class, 'show'])
        ->whereNumber('batch')
        ->where('format', '[a-z]+')
        ->middleware('can:data.import')
        ->name('data.reconciliation');

    /*
     * A receipt or an invoice, served from the private disk rather than
     * from a public URL — see ExpenseAttachmentController.
     */
    Route::get('expenses/{expense}/attachment', [ExpenseAttachmentController::class, 'show'])
        ->whereNumber('expense')
        ->middleware('can:entries.record')
        ->name('expenses.attachment');

    /*
     * A collection's invoice or transfer receipt, off the same private
     * disk and for the same reason — see IncomeAttachmentController.
     */
    Route::get('income/{entry}/attachment', [IncomeAttachmentController::class, 'show'])
        ->whereNumber('entry')
        ->middleware('can:entries.record')
        ->name('income.attachment');

    /*
     * An export a worker built, waiting in the tray. Private disk, one
     * directory per account — see ExportDownloadController. The pattern
     * keeps a name a name: no slashes, so nothing dressed up as a path
     * reaches another account's files.
     */
    Route::get('exports/{name}', [ExportDownloadController::class, 'show'])
        ->where('name', '[A-Za-z0-9._-]+')
        ->middleware('can:reports.financial')
        ->name('exports.download');

    /*
     * What the system runs on: the company's own name and mark, the
     * language and display, and the two figures the limits are read
     * against. The last destination in the sidebar to wake up (D-068).
     */
    Route::view('settings', 'settings.index')
        ->middleware('can:settings.manage')
        ->name('settings.index');

    /*
     * Row 9 — the accounts and what each one may do. The one screen that
     * can change who reaches everything else, so it is the manager's
     * alone, and the two mistakes it could make (taking your own access
     * away, switching off the last manager) are refused by the actions
     * behind it rather than warned about.
     */
    Route::view('users', 'users.index')
        ->middleware('can:users.manage')
        ->name('users.index');

    /*
     * The trail: who changed what, from which value to which, and why
     * where a why was asked for. Behind the same permission as the
     * accounts screen and for the same reason — it is a record of what
     * people did, so it belongs to whoever decides who the people are
     * (§3-1, P12.2).
     */
    Route::view('audit', 'audit.index')
        ->middleware('can:users.manage')
        ->name('audit.index');

    /*
     * What belongs to the person rather than to the system: their own
     * details, and the language this browser reads in. No permission —
     * every account has one of these, including the salesperson whose
     * work screens are still to be built, which is why it is also where
     * they land when they sign in (D-073).
     */
    Route::view('account', 'account.index')->name('account.index');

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
