<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Snapshot;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/*
| P9.3 — the figures that count, and the charts that draw.
|
| The phase asks for three things: a big figure counting up to itself over
| 900ms with its separators and its currency, a chart drawing itself over
| 800ms when it comes into view, and the counter starting again when the
| filter changes. The acceptance criterion is the fourth, and it is the
| only one of the four that could fail silently: **the counter ends on
| exactly the right figure.**
|
| Which is why the design puts that criterion out of reach of a bug rather
| than under a test. The figure on screen is the string the server wrote;
| the counter reads a number out of it, plays the frames in between, and
| puts that same string back. Nothing in the browser decides what the
| final figure says — so most of what follows checks that the chain is
| still built that way, and the Livewire tests at the end check the half
| the browser cannot: that a changed period really does hand the counter
| a different figure to count to.
*/

/** Enough spending for every widget on the dashboard to have a figure. */
function countedSpending(): void
{
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    Expense::factory()->for_($power)->of(500)->on(today())->create();
    Expense::factory()->for_($rent)->of(12500)->on(today()->subDays(3))->create();

    foreach (range(1, 6) as $month) {
        $when = today()->subMonthsNoOverflow($month)->startOfMonth()->addDays(4);

        Expense::factory()->for_($power)->of(1200 + $month * 10)->on($when)->create();
        Expense::factory()->for_($rent)->of(9000)->on($when)->create();
    }
}

/** The dashboard as the browser gets it. */
function countingDashboard(): DOMXPath
{
    countedSpending();

    $html = test()->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

    $document = new DOMDocument;

    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();

    return new DOMXPath($document);
}

/** Every JavaScript file, keyed by the path a failure should name. */
function countingScripts(): array
{
    $files = [];

    foreach (File::allFiles(resource_path('js')) as $file) {
        $files['resources/js/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
    }

    return $files;
}

test('the figure a card is about counts, and nothing else does', function () {
    $tree = countingDashboard();

    // The six headline figures — four KPI cards and the two in the
    // snapshot — plus the totals the widgets below carry.
    expect($tree->query('//*[@data-count]')->length)->toBeGreaterThanOrEqual(6);

    expect($tree->query('//p[@data-count and contains(@class, "text-h1")]')->length)->toBe(6);

    expect($tree->query('//p[@data-count and contains(@class, "text-h3")]')->length)
        ->toBeGreaterThanOrEqual(1, 'no widget total on the dashboard counts');

    // A counted figure is a figure: it wears the tabular numerals every
    // other figure on the screen wears, so counting through the digits
    // cannot make the text wobble.
    expect($tree->query('//*[@data-count and not(@data-numeric)]')->length)->toBe(0);

    // And it is text, nothing else. A counter writes frames into the
    // element it is given; markup inside one would be thrown away.
    expect($tree->query('//*[@data-count]/*')->length)->toBe(0);
});

test('a card with nothing to count does not ask to be counted', function () {
    $this->blade('<x-ui.stat-card label="Spending" :value="12500" :money="true" />')
        ->assertSee('data-count', false);

    // A word, or the dash a widget writes when it has no figure at all.
    $this->blade('<x-ui.stat-card label="Latest" value="—" />')
        ->assertDontSee('data-count', false);
});

test('the counter is timed by the token the phase names, and keeps no number of its own', function () {
    // Nine hundred milliseconds, written once, where every other reading
    // of a duration on this site comes from.
    expect(File::get(resource_path('css/app.css')))->toMatch('/--duration-count: 900ms;/');

    $count = File::get(resource_path('js/motion/count.js'));

    expect($count)
        ->toContain("import { clock, progress } from './animate';")
        ->toContain("const timer = clock('count');")
        // Not a duration, not a curve, and not an animation of its own:
        // the clock comes from the one file that starts things.
        ->and($count)->not->toMatch('/\d+\s*ms\b|cubic-bezier\(|\.animate\(/');
});

test('the clock moves nothing, and the browser does the easing', function () {
    $animate = File::get(resource_path('js/motion/animate.js'));

    expect($animate)
        // An effect with no target: a real animation, on the document's
        // own timeline, with nothing attached to it to leave behind.
        ->toContain('new KeyframeEffect(null, null, { duration: length, easing: curve(ease) })')
        // The curve is the stylesheet's, handed over as the stylesheet
        // wrote it rather than implemented again here.
        ->toContain("export function clock(name, ease = 'standard') {")
        ->toContain('export function progress(timer) {')
        ->toContain('getComputedTiming()');
});

test('the counter ends on the figure the server wrote, character for character', function () {
    $count = File::get(resource_path('js/motion/count.js'));

    // `state.text` is what arrived in the markup. Whatever the frames
    // did, this is what is left on screen — the acceptance criterion,
    // and it is one assignment.
    expect($count)
        ->toContain('element.textContent = state.text;')
        ->toContain('state.wrote = state.text;')
        // The clock has the last word, not a frame: a count that was
        // interrupted leaves the settling to the one that replaced it.
        ->toContain('timer.finished.then(() => state.timer === timer && settle(element, state), () => {});');
});

test('counting cannot move the page under the figure', function () {
    $count = File::get(resource_path('js/motion/count.js'));

    // The same criterion as the entrance (D-063), kept the same way: one
    // property, set when the motion starts and taken off when it ends,
    // so a figure is counted inside the box of its final self.
    preg_match_all('/style\.(setProperty|removeProperty)\(\s*.([a-z-]+)./', $count, $touched);

    expect(array_values(array_unique($touched[2])))->toBe(['min-inline-size']);
});

test('a new figure starts the counter again, and the same figure does not', function () {
    // The dashboard's filter reaches the figures through the one scan the
    // layer already runs on every morph.
    expect(File::get(resource_path('js/motion/directives.js')))
        ->toContain("import { counters } from './count';")
        ->toContain('counters(root);');

    // And the comparison is against the figure the server sent, not
    // against whatever frame was on screen when the morph landed: a
    // count interrupted by an unrelated round trip carries on.
    expect(File::get(resource_path('js/motion/count.js')))
        ->toContain('if (state && (text === state.text || text === state.wrote)) {')
        ->toContain('state?.timer?.cancel();');
});

test('a figure waits to be looked at, and one nobody looks at is already right', function () {
    $count = File::get(resource_path('js/motion/count.js'));

    expect($count)
        ->toContain("import { whenReached } from './arrival';")
        ->toContain('whenReached(element, () => {');

    $arrival = File::get(resource_path('js/motion/arrival.js'));

    expect($arrival)
        ->toContain("'IntersectionObserver' in window")
        // The same three ways of asking as the entrance: the observer,
        // a sweep on every report, and a settled gesture — an observer
        // cannot report an element that never crossed anything (D-063).
        ->toContain('function sweep()')
        ->toContain("window.addEventListener('scrollend', sweep")
        // Anything the reader has already scrolled past counts as
        // reached, and anything with no box has nowhere to be scrolled to.
        ->toContain('return box.height === 0 || box.top < window.innerHeight;')
        // Markup that has been morphed away in the meantime is dropped
        // rather than acted on.
        ->toContain('if (element.isConnected) {');
});

test('a chart is drawn when it is reached, over the time the phase names', function () {
    // Eight hundred milliseconds for the drawing, and the shorter one a
    // state change gets for a chart following a new filter.
    expect(File::get(resource_path('css/app.css')))->toMatch('/--duration-draw: 800ms;/');

    $charts = File::get(resource_path('js/ui/charts.js'));

    expect($charts)
        ->toContain("import { duration, reduced, stagger } from '../motion/tokens';")
        ->toContain("speed: duration('draw')")
        ->toContain("animateGradually: { enabled: true, delay: stagger('card') }")
        ->toContain("dynamicAnimation: { enabled: true, speed: duration('base') }")
        // Drawn when somebody is looking at it — and the library fetched
        // then too, which is the heaviest thing in the build.
        ->toContain("import { whenReached } from '../motion/arrival';")
        ->toContain('whenReached(node, () => draw(node));')
        ->toContain("await import('apexcharts')")
        // New figures redraw the paths from the beginning rather than
        // morphing the shape that was there.
        ->toContain('entry.chart.updateOptions(build(node, config), true, true);')
        // And not one timing of its own, here or anywhere near it.
        ->and($charts)->not->toMatch('/\d+\s*ms\b|cubic-bezier\(|\.animate\(/');
});

test('the browser writes the frames in between and nothing else, in one place', function () {
    expect(File::get(resource_path('js/format.js')))
        ->toContain('export function number(value, decimals = 0) {')
        ->toContain("document.documentElement.dataset.numerals === 'arabic'");

    // The digits gate is P5.3's rule, and a second copy of it in the
    // browser is a second answer to what a figure looks like. `count.js`
    // names the Arabic digits as a range — it has to read them to find
    // the number — but only this file writes them.
    $writers = [];

    foreach (countingScripts() as $path => $contents) {
        if (str_contains($contents, "'١'")) {
            $writers[] = $path;
        }
    }

    expect($writers)->toBe(['resources/js/format.js']);

    expect(File::get(resource_path('js/motion/count.js')))
        ->toContain("import { latin, number } from '../format';");
});

test('asking for less movement leaves every figure and every chart where it is', function () {
    // There is no slower counter and no slower drawing: there is the
    // figure the server wrote, and the chart as it ends up.
    expect(File::get(resource_path('js/motion/animate.js')))
        ->toContain('if (reduced() || length <= 0 ||');

    expect(File::get(resource_path('js/motion/count.js')))
        ->toContain('if (timer === null) {');

    expect(File::get(resource_path('js/ui/charts.js')))
        ->toContain('enabled: !reduced(),');
});

test('changing the period hands the counter a different figure to count to', function () {
    app()->setLocale('ar');

    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    Expense::factory()->for_($category)->of(500)->on(today())->create();
    Expense::factory()->for_($category)->of(1200)->on(today()->subMonthNoOverflow()->startOfMonth())->create();

    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Snapshot::class)
        ->assertSee('data-count', false)
        ->assertSee(Format::moneyCompact('500.00'));

    // The same element, the same attribute, a different figure: that
    // difference is the whole of "the counter starts again".
    Livewire::actingAs($user)
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Snapshot::class)
        ->assertSee('data-count', false)
        ->assertSee(Format::moneyCompact('1200.00'))
        ->assertDontSee(Format::moneyCompact('500.00'));
});
