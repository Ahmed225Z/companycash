<?php

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
| P7.1 — the shell: the sidebar, the topbar, and the grid between them.
|
| The point of the sidebar is that it is the only map of the system, and
| that it is written once. So the tests here are mostly about one list
| being one list: the sidebar draws it, ⌘K searches it, and a destination
| whose screen has not been built yet is in both or in neither — it is
| drawn, disabled, and it is not something the palette will take you to.
|
| The collapsed state is the other thing worth guarding. It is set on
| <html> before the first paint, like the theme beside it, because a
| sidebar that collapses one frame late moves the whole page sideways.
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * The application as it was the day before one of its screens was built.
 *
 * Everything that reads whether a destination exists reads the router, so
 * taking one route out of the router is the whole of "not built yet". It
 * is done this way because there is nothing left to point at: every
 * destination the sidebar names now has a screen behind it, and a test of
 * the disabled state cannot be left waiting for one that does not.
 */
function withoutRoute(string $name): void
{
    $router = new Router(app('events'), app());

    foreach (Route::getRoutes() as $route) {
        if ($route->getName() !== $name) {
            $router->getRoutes()->add($route);
        }
    }

    $router->getRoutes()->refreshNameLookups();

    app()->instance('router', $router);

    // The facade keeps the instance it resolved first, and the URL
    // generator is built from whichever router is in the container when
    // it is asked for. Both have to let go, or one of them answers about
    // a route the other one cannot find.
    Facade::clearResolvedInstance('router');
    Facade::clearResolvedInstance('url');

    app()->forgetInstance('routes');
    app()->forgetInstance('url');
}

/*
| Since P12.1 the map is read through the permission matrix: items() is
| what the person signed in may open, and with nobody signed in that is
| nothing at all. So these tests are read by somebody — a manager, who
| sees the whole map — and the claims about the map itself (that it has
| every destination, that each one has a screen) ask all() instead.
*/
beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the sidebar names every destination the specification lists', function () {
    $labels = array_column(Navigation::all(), 'key');

    expect($labels)->toBe([
        'dashboard',
        // The money coming in before the money going out (P12.10): row 1
        // of §4 records both, and the ledger reads in that order.
        'income',
        'expenses',
        'approvals',
        // Row 5 of §4, built in P12.6: the clients beside the expenses
        // because both are where the movements are recorded, and the base
        // data beside the tree because both are what they are recorded
        // against.
        'clients',
        // What the clients owe, what comes round by itself, the salaries
        // and the owners' money (P13 and P14).
        'receivables',
        'recurring',
        'payroll',
        'capital',
        'categories',
        'base_data',
        // The people the company pays (P12.7), after the lists the
        // income is recorded against and before the figures: a hiring
        // date and a salary are base data too, and the payroll that
        // reads them is P14.
        'employees',
        'limits',
        'indicators',
        'my_sales',
        'reports',
        // Closing a month comes after reading it (§4, P12.11).
        'periods',
        'data',
        'users',
        'audit',
        'settings',
        'trash',
        'account',
    ]);
});

test('every destination is drawn, built or not', function () {
    $page = $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk();

    foreach (Navigation::items() as $item) {
        $page->assertSee($item['label']);
    }
});

test('every destination the sidebar names has a screen behind it', function () {
    // Reports, import/export and settings were drawn disabled for most
    // of the project's life, and each woke up on the day its own route
    // was registered. Settings was the last of the three, so nothing is
    // pending now — which is why the two tests below hold the mechanism
    // against a router of their own rather than against whatever is
    // unbuilt.
    foreach (Navigation::all() as $item) {
        expect($item['available'])->toBeTrue()
            ->and($item['url'])->not->toBeNull();
    }

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(__('common.soon'));
});

test('a destination with no screen yet is disabled rather than hidden', function () {
    withoutRoute('reports.index');

    $pending = collect(Navigation::items())->firstWhere('key', 'reports');

    expect($pending['available'])->toBeFalse()
        // And it is nowhere somebody could be sent by pressing something.
        ->and($pending['url'])->toBeNull();

    $sidebar = view('partials.sidebar')->render();

    expect($sidebar)->toContain(__('common.soon'))
        ->and($sidebar)->toContain('aria-disabled="true"')
        // Drawn, though: what the system is going to be is part of what
        // the sidebar tells you.
        ->and($sidebar)->toContain(__('common.reports'));
});

test('what the palette offers is what the sidebar can reach', function () {
    $commands = array_column(Navigation::commands(), 'label');
    $reachable = array_column(
        array_filter(Navigation::items(), fn (array $item) => $item['available']),
        'label',
    );

    expect(array_values($commands))->toBe(array_values($reachable));
});

test('a destination joins the palette on the day its route exists', function () {
    withoutRoute('reports.index');

    expect(array_column(Navigation::commands(), 'label'))->not->toContain(__('common.reports'));

    Route::get('reports', fn () => '')->name('reports.index');
    Route::getRoutes()->refreshNameLookups();

    expect(array_column(Navigation::commands(), 'label'))->toContain(__('common.reports'));
});

test('the screen being read is the one marked current', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('categories.index'))
        ->assertOk()
        ->assertSee('aria-current="page"', false);
});

test('the sidebar knows its width before the page is painted', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        // Written by the inline script in the head, like the theme.
        ->assertSee('data-sidebar-toggle', false)
        ->assertSee('dataset.sidebar', false);
});

test('the shell is written in logical properties alone', function () {
    $shell = collect([
        'partials/sidebar.blade.php',
        'partials/topbar.blade.php',
        'layouts/app.blade.php',
    ])->map(fn (string $view) => File::get(resource_path('views/'.$view)))->implode("\n");

    // The guard in LocaleTest covers every view; this says the same thing
    // about the one piece of markup that mirrors most visibly.
    expect($shell)->not->toContain('translateX')
        ->and($shell)->toContain('border-s')
        ->and($shell)->toContain('text-start')
        ->and(File::get(resource_path('css/app.css')))->toContain('inset-inline-start: var(--shell-gap);');
});
