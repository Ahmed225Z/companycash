<?php

use App\Models\User;
use App\Support\Navigation;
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

test('the sidebar names every destination the specification lists', function () {
    $labels = array_column(Navigation::items(), 'key');

    expect($labels)->toBe([
        'dashboard',
        'expenses',
        'categories',
        'limits',
        'reports',
        'data',
        'settings',
        'trash',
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

test('a destination with no screen yet is disabled rather than hidden', function () {
    $pending = array_values(array_filter(Navigation::items(), fn (array $item) => ! $item['available']));

    // Reports, import/export and settings are P8 and P11.
    expect($pending)->not->toBeEmpty();

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(__('common.soon'))
        ->assertSee('aria-disabled="true"', false);

    // And it is nowhere somebody could be sent by pressing something.
    foreach ($pending as $item) {
        expect($item['url'])->toBeNull();
    }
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
        ->and($shell)->toContain('border-e')
        ->and($shell)->toContain('start-0');
});
