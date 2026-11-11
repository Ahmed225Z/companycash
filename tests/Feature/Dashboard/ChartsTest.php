<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\TrendSpan;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Distribution;
use App\Livewire\Dashboard\Period;
use App\Livewire\Dashboard\Trend;
use App\Models\User;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/*
| P7.4 — the two charts the dashboard's picture is made of.
|
| The task's own test is about reading: switch the theme and the language
| and the charts still draw, and still read correctly. Half of that is in
| the markup and is tested here — the figures a chart prints are written on
| the server, so they are in the right language, the right numerals and the
| right currency by construction, and they are in the page as text beside
| the canvas. The other half is in charts.js, which takes its colours and
| its direction from the tokens rather than from anything written down
| twice; the last group of tests is what holds it to that.
|
| The acceptance criterion — the charts follow the global period filter —
| is the group before it. The trend follows it in the one way a trend can:
| the window ends where the period ends, and the chips on the card say how
| much history runs back from there (D-041).
|
| Every figure asserted here is compared with a direct query on the
| expenses table rather than with the service the screen reads.
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * Spending between two dates, summed by the database and nothing else.
 */
function chartTotal(mixed $from, mixed $to): string
{
    return Money::of(
        DB::table('expenses')
            ->whereNull('deleted_at')
            ->whereBetween('spent_at', [
                Carbon::parse($from)->toDateString(),
                Carbon::parse($to)->toDateString(),
            ])
            ->sum('amount')
    );
}

/**
 * A root category with a child under it, and spending spread far enough
 * back that the three spans see three different totals.
 */
function chartSpending(): ExpenseCategory
{
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
    $meters = ExpenseCategory::factory()->named('العدادات', 'Meters')->childOf($power)->create();
    $loans = ExpenseCategory::factory()->named('السلف', 'Loans')->create();

    $on = fn (ExpenseCategory $category, mixed $date, float $amount) => Expense::factory()
        ->for_($category)
        ->of($amount)
        ->on($date)
        ->create();

    $on($power, today(), 500);
    $on($meters, today(), 250);
    $on($loans, today()->startOfMonth(), 400);

    // Inside six months, and inside the thirty-day span only if the month
    // is young — so it is placed by months, never by days.
    $on($power, today()->subMonthsNoOverflow(2)->startOfMonth(), 1200);

    // Outside six months, inside twelve.
    $on($loans, today()->subMonthsNoOverflow(7)->startOfMonth(), 900);

    // Outside both, and inside the span *before* the six-month one.
    $on($power, today()->subMonthsNoOverflow(8)->startOfMonth(), 1500);

    return $power;
}

/**
 * The window a span covers, read the way the component reads it.
 */
function chartWindow(TrendSpan $span, ?DatePreset $preset = null): array
{
    $window = $span->window(($preset ?? DatePreset::ThisMonth)->range());

    return [$window->start, $window->end];
}

/*
| The trend: what it draws, and over how much.
*/

test('the trend opens on six months and draws a point per month', function () {
    chartSpending();

    [$start, $end] = chartWindow(TrendSpan::Months6);

    $chart = Livewire::actingAs(User::factory()->create())->test(Trend::class);

    expect($chart->viewData('series')[0]['data'])->toHaveCount(6)
        ->and(Money::of(array_sum($chart->viewData('series')[0]['data'])))
        ->toBe(chartTotal($start, $end));

    // The months outside the window are outside the figure, which is the
    // whole of what a span means.
    expect(chartTotal($start, $end))->not->toBe(chartTotal(today()->subYear(), today()));
});

test('the three spans are the three windows the specification names', function (TrendSpan $span, int $points) {
    chartSpending();

    [$start, $end] = chartWindow($span);

    $chart = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['trend' => $span->value])
        ->test(Trend::class);

    expect($chart->viewData('current'))->toBe($span)
        ->and($chart->viewData('series')[0]['data'])->toHaveCount($points)
        ->and(Money::of(array_sum($chart->viewData('series')[0]['data'])))->toBe(chartTotal($start, $end));
})->with([
    [TrendSpan::Days30, 30],
    [TrendSpan::Months6, 6],
    [TrendSpan::Months12, 12],
]);

test('the faint line is the same span again, immediately before it', function () {
    chartSpending();

    $window = TrendSpan::Months6->window(DatePreset::ThisMonth->range());
    $before = TrendSpan::Months6->previous($window);

    $chart = Livewire::actingAs(User::factory()->create())->test(Trend::class);

    expect($before->start->toDateString())
        ->toBe($window->start->copy()->subMonthsNoOverflow(6)->toDateString())
        ->and($chart->viewData('series')[1]['data'])->toHaveCount(6)
        ->and(Money::of(array_sum($chart->viewData('series')[1]['data'])))
        ->toBe(chartTotal($before->start, $before->end));
});

test('a span nobody offers falls back to six months', function (string $span) {
    Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['trend' => $span])
        ->test(Trend::class)
        ->assertSet('span', TrendSpan::Months6->value);
})->with(['all_time', 'last_3_months', '', 'TRUE']);

test('changing the span redraws without touching the period', function () {
    chartSpending();

    [$start, $end] = chartWindow(TrendSpan::Days30);

    Livewire::actingAs(User::factory()->create())
        ->test(Trend::class)
        ->call('choose', TrendSpan::Days30->value)
        ->assertSet('span', TrendSpan::Days30->value)
        ->assertSet('preset', '')
        ->assertSee(Format::money(chartTotal($start, $end)));
});

/*
| The acceptance criterion: both charts follow the global filter.
*/

test('the trend ends where the chosen period ends', function () {
    chartSpending();

    $end = today()->subMonthNoOverflow()->endOfMonth();

    $chart = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Trend::class);

    expect($chart->viewData('window')->end->toDateString())->toBe($end->toDateString())
        // Six months ending last month, not six months ending today.
        ->and($chart->viewData('window')->start->toDateString())
        ->toBe($end->copy()->subMonthsNoOverflow(5)->startOfMonth()->toDateString())
        ->and(Money::of(array_sum($chart->viewData('series')[0]['data'])))
        ->toBe(chartTotal($chart->viewData('window')->start, $end));
});

test('a period still running ends the trend today rather than at the end of the month', function () {
    chartSpending();

    $chart = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::ThisMonth->value])
        ->test(Trend::class);

    expect($chart->viewData('window')->end->toDateString())
        ->toBe(today()->endOfMonth()->toDateString());

    $days = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::ThisMonth->value, 'trend' => TrendSpan::Days30->value])
        ->test(Trend::class);

    expect($days->viewData('window')->end->toDateString())->toBe(today()->toDateString());
});

test('both charts follow the announcement instead of a reload', function () {
    chartSpending();

    $user = User::factory()->create();

    $end = today()->subMonthNoOverflow()->endOfMonth();

    Livewire::actingAs($user)
        ->test(Trend::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('window', fn ($window) => $window->end->toDateString() === $end->toDateString());

    $month = today()->subMonthNoOverflow();

    Livewire::actingAs($user)
        ->test(Distribution::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('total', Format::money(chartTotal($month->copy()->startOfMonth(), $month->copy()->endOfMonth())));
});

/*
| The donut: the split, the shares, and the figure in the middle.
*/

test('the ring is the top-level categories, each carrying what is under it', function () {
    chartSpending();

    $chart = Livewire::actingAs(User::factory()->create())->test(Distribution::class);

    $slices = $chart->viewData('slices');

    // Two roots, and the child's spending is inside its parent's slice
    // rather than beside it.
    expect($slices)->toHaveCount(2)
        ->and($slices->pluck('name')->all())->toContain('الكهرباء', 'السلف')
        ->and($slices->firstWhere('name', 'الكهرباء')->value)->toBe(Money::of(750));
});

test('the figure in the middle is what the slices add up to', function () {
    chartSpending();

    $chart = Livewire::actingAs(User::factory()->create())->test(Distribution::class);

    $total = chartTotal(today()->startOfMonth(), today()->endOfMonth());

    expect($chart->viewData('total'))->toBe(Format::money($total))
        ->and(Money::of(array_sum($chart->viewData('series'))))->toBe($total);

    $chart->assertSee(Format::money($total));
});

test('every slice carries its share of the whole', function () {
    chartSpending();

    $chart = Livewire::actingAs(User::factory()->create())->test(Distribution::class);

    $total = chartTotal(today()->startOfMonth(), today()->endOfMonth());

    foreach ($chart->viewData('slices') as $slice) {
        expect($slice->share)->toEqualWithDelta(Money::percentOf($slice->value, $total), 0.01);

        $chart->assertSee(Format::percent($slice->share));
    }
});

test('a long tail of categories is gathered into one arc rather than drawn as slivers', function () {
    foreach (range(1, 12) as $index) {
        $category = ExpenseCategory::factory()->named('بند '.$index, 'Category '.$index)->create();

        Expense::factory()->for_($category)->of(100 * $index)->on(today())->create();
    }

    $chart = Livewire::actingAs(User::factory()->create())->test(Distribution::class);

    $rows = $chart->viewData('rows');
    $total = chartTotal(today()->startOfMonth(), today()->endOfMonth());

    // Eight arcs, the gathered one last — and the ring still adds up to
    // the figure in its middle.
    expect($rows)->toHaveCount(8)
        ->and($rows[7]['label'])->toBe(__('dashboard.charts.other'))
        ->and(Money::of(array_sum($chart->viewData('series'))))->toBe($total)
        ->and($chart->viewData('total'))->toBe(Format::money($total));

    $chart->assertSee(__('dashboard.charts.other'));
});

test('a period with nothing in it says so instead of drawing an empty ring', function () {
    chartSpending();

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams([
            'period' => DatePreset::Custom->value,
            'from' => today()->subYears(3)->toDateString(),
            'to' => today()->subYears(3)->addDay()->toDateString(),
        ])
        ->test(Distribution::class)
        ->assertSee(__('dashboard.empty.no_data'))
        ->assertDontSee('data-chart', false);
});

/*
| Reading it: the same figures in both languages, and in both themes.
*/

test('the amounts a chart prints are written by the server, in the language being read', function () {
    chartSpending();

    $user = User::factory()->create();

    $total = chartTotal(today()->startOfMonth(), today()->endOfMonth());

    // Arabic: the amount first, then the currency.
    Livewire::actingAs($user)->test(Distribution::class)
        ->assertSee(Format::money($total))
        ->assertSee('الكهرباء');

    app()->setLocale('en');

    Livewire::actingAs($user)->test(Distribution::class)
        ->assertSee(Format::money($total))
        ->assertSee('Electricity')
        ->assertSee(__('dashboard.charts.distribution'));
});

test('a chart hands its figures over as text as well as as numbers', function () {
    chartSpending();

    $chart = Livewire::actingAs(User::factory()->create())->test(Trend::class);

    // The table behind the canvas: what a screen reader gets, and what
    // survives a browser that never ran the script.
    foreach ($chart->viewData('rows') as $row) {
        $chart->assertSee($row['label'])->assertSee($row['value']);
    }

    $chart->assertSee(__('dashboard.charts.series_current'))
        ->assertSee(__('dashboard.charts.series_previous'));
});

test('the numerals setting reaches the one script that writes figures of its own', function () {
    $this->actingAs(User::factory()->create());

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toContain('data-numerals="latin"');

    // The gate itself moved out of this file in P9.3, when a second
    // caller turned up — the counters, which write the frames of a figure
    // on its way up. A chart reads the setting through that one file now
    // rather than through a copy of it (D-064).
    expect(File::get(resource_path('js/ui/charts.js')))
        ->toContain("import { number } from '../format';")
        ->and(File::get(resource_path('js/format.js')))
        ->toContain("document.documentElement.dataset.numerals === 'arabic'");
});

test('a chart takes its colours and its direction from the tokens, never from a copy', function () {
    $module = File::get(resource_path('js/ui/charts.js'));

    expect($module)
        ->toContain("document.addEventListener('theme:changed', repaint)")
        ->toContain("document.addEventListener('direction:changed', repaint)")
        ->toContain("token('--color-brand-500')")
        // The axis belongs on the side the reading starts from.
        ->toContain('opposite: isRtl()');

    // No hex anywhere: a colour written here is a colour that can drift
    // from the palette.
    expect(preg_match('/#[0-9a-fA-F]{3,8}\b/', $module))->toBe(0);
});

test('a widget re-rendering cannot put the loading skeleton back over a drawn chart', function () {
    $blade = File::get(resource_path('views/components/ui/chart.blade.php'));

    // Two elements, and they are ignored differently on purpose (D-044).
    // The one carrying the figures is morphed like anything else, so a
    // widget that re-renders hands the chart its new data; the one the
    // chart is drawn into is ignored outright, so the drawing survives the
    // update that brings them. `wire:ignore.self` did neither: it kept the
    // stale figures and threw the drawing away.
    expect($blade)
        ->toContain('data-chart=')
        ->toContain('wire:ignore data-chart-canvas')
        ->not->toContain('wire:ignore.self');

    expect(File::get(resource_path('js/ui/charts.js')))
        ->toContain("attributeFilter: ['data-chart']")
        ->toContain("querySelector('[data-chart-canvas]')");
});

/*
| And the guard every widget on this project carries: the row costs the
| same whatever the data behind it.
*/

test('the charts cost the same number of queries however much has been spent', function () {
    $measure = function (): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Trend::class);
        Livewire::test(Distribution::class);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $this->actingAs(User::factory()->create());

    $category = chartSpending();

    $small = $measure();

    for ($i = 0; $i < 400; $i++) {
        Expense::factory()
            ->for_($category)
            ->of(10 + $i)
            ->on(today()->subDays($i % 150))
            ->create();
    }

    expect($measure())->toBe($small);
});
