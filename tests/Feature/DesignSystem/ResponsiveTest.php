<?php

use Illuminate\Support\Facades\File;

/*
| P10.3 — the same system on a phone, a tablet and a desktop.
|
| The criterion the phase is judged by is one sentence — no screen scrolls
| sideways — and no test file can measure it: a page's width is settled by
| a browser laying it out, not by its markup. It was measured there, at
| 375px, 768px and 1440px, in Arabic and in English, and every screen came
| back exactly as wide as the window.
|
| What is written here are the rules those measurements rest on, so the
| next change to a column, a table or the shell cannot quietly undo them:
|
| · a widget is a whole column before it is half of one;
| · a table is a list of cards until there is room for a table;
| · a width belongs to a table and waits for one;
| · the sidebar has three states, and 768px and 1280px are where they meet;
| · nothing in the markup is pinned wider than the narrowest screen.
*/

/** The stylesheet with its comments taken out, which is what the rules are. */
function responsiveCss(): string
{
    return preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('css/app.css')));
}

/** Every Blade file, keyed by the path a failure should name. */
function responsiveBlades(): array
{
    $files = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $files['resources/views/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
    }

    return $files;
}

test('every widget on the dashboard is a whole column before it is half of one', function () {
    $dashboard = File::get(resource_path('views/dashboard.blade.php'));

    preg_match_all('/class="(col-span-[^"]*)"/', $dashboard, $matches);

    expect($matches[1])->not->toBeEmpty();

    foreach ($matches[1] as $classes) {
        // The phone's layout is the one written without a breakpoint, and
        // on a phone there is one column.
        expect($classes)->toStartWith('col-span-12');
    }
});

test('the tablet gets two columns and the five full-width widgets stay whole', function () {
    $dashboard = File::get(resource_path('views/dashboard.blade.php'));

    // Five widgets are the width of the screen at every size: the cards and
    // the short figures,
    // the warning that needs an answer, the year of days, and the ledger.
    $whole = ['kpis', 'warnings', 'figures', 'heatmap', 'latest'];

    preg_match_all('/class="(col-span-[^"]*)">\s*<livewire:([a-z.\-]+)/', $dashboard, $matches, PREG_SET_ORDER);

    expect($matches)->toHaveCount(17);

    foreach ($matches as [, $classes, $widget]) {
        $name = last(explode('.', $widget));

        if (in_array($name, $whole, true)) {
            expect($classes)->not->toContain('md:col-span-');

            continue;
        }

        expect($classes)->toContain('md:col-span-6');
    }
});

test('a widget that can be half a column asks its own width and not the window its', function () {
    /*
    | A viewport breakpoint is the wrong question inside a widget whose own
    | width changes with the breakpoint: at 768px the movers are half a
    | column — 328px — and `md:grid-cols-2` would read the 768 and split
    | that 328 in two. These three ask the container instead.
    */
    $widgets = [
        'livewire/dashboard/snapshot.blade.php',
        'livewire/dashboard/movers.blade.php',
        'livewire/dashboard/ranking.blade.php',
    ];

    foreach ($widgets as $widget) {
        $contents = File::get(resource_path('views/'.$widget));

        expect($contents)->toContain('@container')
            ->and($contents)->toMatch('/@(sm|md|lg|xl):grid-cols/');
    }
});

test('a table is a list of cards until there is room for a table', function () {
    $table = File::get(resource_path('views/components/ui/table.blade.php'));
    $row = File::get(resource_path('views/components/ui/table/row.blade.php'));
    $cell = File::get(resource_path('views/components/ui/table/cell.blade.php'));

    // Written mobile-first: the markup is the card, and `md:` puts the
    // table back. The other way round cannot work — Tailwind orders the
    // display utilities by name, so `table-cell` would outrank `flex` at
    // every width.
    expect($table)->toContain('block md:table')
        ->and($table)->toContain('hidden md:table-header-group')
        ->and($table)->toContain('md:table-row-group')
        ->and($row)->toContain('block rounded-card')
        ->and($row)->toContain('md:table-row')
        ->and($cell)->toContain('md:table-cell');

    // The column's name beside the figure, printed from what ui/table.js
    // copied out of the header it belongs under.
    expect($cell)->toContain('before:content-[attr(data-label)]')
        ->and($cell)->toContain('md:before:content-none');

    // And the box is positioned, or in Arabic the overflow it is there to
    // contain is added to the page's own width instead.
    expect($table)->toContain('relative overflow-x-auto');
});

test('the names on the cards are copied from the headers rather than written twice', function () {
    $script = File::get(resource_path('js/ui/table.js'));
    $index = File::get(resource_path('js/ui/index.js'));

    expect($index)->toContain("import './table'")
        ->and($script)->toContain('thead')
        ->and($script)->toContain('data-label')
        // A morph is every filter, every sort and every page of a table.
        ->and($script)->toContain('morphed')
        ->and($script)->toContain('livewire:navigated');
});

test('a width belongs to a table, so every one of them waits for a table', function () {
    /*
    | Below 768px there is no table: the rows are cards and the cells are
    | lines in them, and a line is as wide as the card. A `w-32` with no
    | breakpoint in front of it would make one 128px.
    */
    $offenders = [];

    foreach (responsiveBlades() as $path => $contents) {
        if (! preg_match('/\$columns\s*=\s*\[(.*?)\];/s', $contents, $block)) {
            continue;
        }

        // The tree keeps its table on a phone — a row of it is not an
        // independent record, and the indentation is half the information
        // — so there its widths are a table's widths at every size.
        if (str_contains($contents, ':cards="false"')) {
            continue;
        }

        foreach (explode("\n", $block[1]) as $line) {
            if (! preg_match('/(?<![-:\w])w-\d+/', $line, $width)) {
                continue;
            }

            // A column the row leaves empty is dropped outright rather
            // than carried into the card as a blank line, and a hidden
            // cell is not laid out at any width.
            if (preg_match('/(?<![-:\w])hidden\b/', $line)) {
                continue;
            }

            $offenders[] = $path.' pins '.$width[0].' outside a table';
        }
    }

    expect($offenders)->toBe([]);
});

test('the sidebar is furniture, then icons, then a drawer', function () {
    $css = responsiveCss();
    $sidebar = File::get(resource_path('views/partials/sidebar.blade.php'));

    // Under 768px it is off-canvas, and comes back over the page.
    expect($css)->toContain('@media (width < 48rem)')
        ->and($css)->toContain("[data-sidebar-drawer='open'] .shell-sidebar");

    // Between 768px and 1280px it is as wide as its icons, whatever the
    // preference says: 272px of sidebar leaves a tablet 204px a column.
    expect($css)->toContain('@media (48rem <= width < 80rem)');

    $tablet = substr($css, strpos($css, '@media (48rem <= width < 80rem)'));

    expect($tablet)->toContain('--spacing-sidebar-collapsed');

    // And the button that sets the preference is there only where the
    // preference means something.
    expect($sidebar)->toContain('xl:block')
        ->and($sidebar)->not->toContain('md:block');
});

test('the two switches leave the bar on a phone and keep one copy each', function () {
    $topbar = File::get(resource_path('views/partials/topbar.blade.php'));

    // `max-md:hidden`, because both components draw themselves
    // `inline-flex` and a plain `hidden` would be outranked by it.
    expect($topbar)->toContain('<x-language-switcher class="max-md:hidden" />')
        ->and($topbar)->toContain('<x-theme-switcher class="max-md:hidden" />')
        ->and($topbar)->toContain('md:hidden');

    expect(substr_count($topbar, '<x-language-switcher'))->toBe(2)
        ->and(substr_count($topbar, '<x-theme-switcher'))->toBe(2);
});

test('the rhythm steps down on a phone, and does it in the tokens', function () {
    $css = responsiveCss();

    // Unlayered: `@theme` writes the tokens inside `@layer theme`, and a
    // rule in no layer outranks every rule in one.
    expect($css)->toMatch('/@media \(width < 48rem\) \{\s*:root \{\s*--spacing-gutter: 1rem;/');
});

test('nothing in the markup is pinned wider than the narrowest screen', function () {
    $offenders = [];

    foreach (responsiveBlades() as $path => $contents) {
        // The report is printed on a page of paper, and knows its width.
        if (str_contains($path, 'views/reports/')) {
            continue;
        }

        if (str_contains($contents, 'w-screen')) {
            $offenders[] = $path.' is as wide as the screen';
        }

        preg_match_all('/(?:min-)?w-\[(\d+)px\]/', $contents, $matches, PREG_SET_ORDER);

        foreach ($matches as [$class, $pixels]) {
            if ((int) $pixels > 360) {
                $offenders[] = $path.' pins '.$class;
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('a table that is only there to be read aloud is not laid out at all', function () {
    /*
    | `sr-only` can hide a table but it cannot make one small: a table is
    | never laid out narrower than its own content. The three behind the
    | charts stood 800px wide on a phone and took the page's scrollbar
    | with them, so each one is now inside a box the rule can shrink.
    */
    $offenders = [];

    foreach (responsiveBlades() as $path => $contents) {
        if (preg_match('/<table[^>]*class="[^"]*sr-only/', $contents)) {
            $offenders[] = $path.' makes a table sr-only';
        }
    }

    expect($offenders)->toBe([]);
});
