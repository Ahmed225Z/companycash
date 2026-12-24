<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Dashboard\Accounts as AccountsPanel;
use App\Livewire\Dashboard\Heatmap;
use App\Livewire\Dashboard\Movers;
use App\Livewire\Dashboard\Period;
use App\Models\User;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| P7.6 — when the money goes out, how it leaves, and what changed.
|
| The task's own test is the one at the top of this file: the heaviest
| square on the calendar has to be the same day the "heaviest day"
| indicator names, with the same figure on it. Two widgets reading the same
| window through the same service is exactly how that can quietly stop
| being true, so it is asserted against a direct query on the expenses
| table rather than against either of them.
|
| The acceptance criterion is the other half: the grid starts on a Saturday
| and reads from the side the language reads from. The first is a property
| of the data and is asserted as one — the first square of the first column
| is a Saturday, and so is the first row of the weekday totals underneath.
| The second is the document's direction doing its job: the columns are in
| date order in the markup and nothing in the widget names a side, which is
| what LocaleTest holds the whole interface to.
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * Spending between two dates, summed by the database and nothing else.
 */
function patternsTotal(mixed $from, mixed $to): string
{
    return Money::of(DB::table('expenses')
        ->whereNull('deleted_at')
        ->whereBetween('spent_at', [
            Carbon::parse($from)->toDateString(),
            Carbon::parse($to)->toDateString(),
        ])
        ->sum('amount'));
}

/**
 * A year of spending with one day deliberately heavier than the rest.
 *
 * @return array{peak: Carbon, quiet: Carbon, power: ExpenseCategory, loans: ExpenseCategory}
 */
function patternsYear(): array
{
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
    $loans = ExpenseCategory::factory()->named('السلف', 'Loans')->create();

    // The heaviest day of the year, and a day nothing happened on.
    $peak = today()->copy()->subDays(40);
    $quiet = today()->copy()->subDays(41);

    Expense::factory()->for_($power)->of(9000)->on($peak)->create();

    // Half of it on another day, so there is a middle of the scale too.
    Expense::factory()->for_($loans)->of(4500)->on($peak->copy()->subDays(7))->create();

    // And a run of small days through the window.
    foreach ([2, 9, 16, 70, 200] as $back) {
        Expense::factory()->for_($power)->of(300)->on(today()->copy()->subDays($back))->create();
    }

    return compact('peak', 'quiet', 'power', 'loans');
}

/**
 * The calendar, as somebody arriving by link would see it.
 */
function patternsHeatmap(array $query = []): Testable
{
    return Livewire::actingAs(User::factory()->create())
        ->withQueryParams($query)
        ->test(Heatmap::class);
}

/**
 * Every square on the grid, in date order, flattened out of its column.
 *
 * @return list<array<string, mixed>>
 */
function patternsSquares(Testable $view): array
{
    return collect($view->viewData('columns'))
        ->flatMap(fn (array $column) => $column['days'])
        ->all();
}

/*
| The task's test: the grid and the indicator are the same day.
*/

test('the heaviest square on the grid is the day the peak indicator names', function () {
    $year = patternsYear();

    $view = patternsHeatmap();
    $window = $view->viewData('window');

    $peak = app(AnalyticsService::class)->patterns()->peakDay($window);

    $marked = collect(patternsSquares($view))->filter(fn (array $day) => $day['peak'])->values();

    // One square is the peak, it is the day the indicator names, and both
    // of them are the day the database says was heaviest.
    expect($marked)->toHaveCount(1)
        ->and($marked[0]['date'])->toBe($year['peak']->toDateString())
        ->and($peak->date)->toBe($year['peak']->toDateString())
        ->and($peak->value)->toBe(patternsTotal($year['peak'], $year['peak']))
        // And it is the top of the colour scale, by definition: every
        // other square is a share of this one.
        ->and($marked[0]['level'])->toBe(4);

    // The figure is written once, on the server, and the card prints it.
    $view->assertSee(__('dashboard.heatmap.peak', [
        'date' => Format::date($peak->date),
        'value' => Format::money($peak->value),
    ]));
});

/*
| The acceptance criterion: where the grid starts, and which way it reads.
*/

test('the grid starts on a saturday and ends on the day the period ends', function () {
    patternsYear();

    $view = patternsHeatmap();
    $window = $view->viewData('window');
    $columns = $view->viewData('columns');

    expect($window->start->dayOfWeek)->toBe(Carbon::SATURDAY)
        // A period still running ends today: the rest of the month has not
        // happened, and drawing it as quiet days would say it was.
        ->and($window->end->toDateString())->toBe(today()->toDateString())
        ->and($columns[0]['days'][0]['date'])->toBe($window->start->toDateString())
        ->and(Carbon::parse($columns[0]['days'][0]['date'])->dayOfWeek)->toBe(Carbon::SATURDAY);

    // Every column is a full week except the one still being lived in.
    foreach (array_slice($columns, 0, -1) as $column) {
        expect($column['days'])->toHaveCount(7);
    }

    expect(count($columns[count($columns) - 1]['days']))->toBeGreaterThan(0)
        ->and(count($columns[count($columns) - 1]['days']))->toBeLessThanOrEqual(7);
});

test('the rows are the week in order, saturday first, in the language being read', function () {
    patternsYear();

    $saturday = today()->copy()->startOfWeek(Carbon::SATURDAY);

    $rows = array_column(patternsHeatmap()->viewData('rows'), 'label');

    expect($rows)->toBe(collect(range(0, 6))
        ->map(fn (int $day) => $saturday->copy()->addDays($day)->translatedFormat('l'))
        ->all());

    app()->setLocale('en');

    expect(patternsHeatmap()->viewData('rows')[0]['label'])
        ->toBe($saturday->copy()->translatedFormat('l'));
});

test('the grid names no side of its own: the direction is the document’s', function () {
    patternsYear();

    $view = patternsHeatmap();
    $squares = patternsSquares($view);

    // Oldest first in the markup, whichever way the page reads.
    expect($squares[0]['date'])->toBeLessThan($squares[count($squares) - 1]['date']);

    $markup = File::get(resource_path('views/livewire/dashboard/heatmap.blade.php'));

    expect($markup)->not->toMatch('/\b(?:ml|mr|pl|pr|left|right)-/')
        ->and($markup)->not->toContain('text-right')
        // What it does carry is the logical pair, which flips itself.
        ->and($markup)->toContain('me-1')
        ->and($markup)->toContain('start-0');
});

/*
| The colours, and what hovering a square says.
*/

test('a quiet day is its own step and a busy one climbs the scale', function () {
    $year = patternsYear();

    $squares = collect(patternsSquares(patternsHeatmap()))->keyBy('date');

    expect($squares[$year['quiet']->toDateString()]['level'])->toBe(0)
        ->and($squares[$year['peak']->toDateString()]['level'])->toBe(4)
        // Half the peak sits halfway up the scale rather than at the top.
        ->and($squares[$year['peak']->copy()->subDays(7)->toDateString()]['level'])->toBe(2)
        ->and($squares[today()->copy()->subDays(2)->toDateString()]['level'])->toBe(1);
});

test('a tooltip says which day it was and what went out, written by the server', function () {
    $year = patternsYear();

    $view = patternsHeatmap();
    $squares = collect(patternsSquares($view))->keyBy('date');

    $peak = $year['peak']->toDateString();
    $quiet = $year['quiet']->toDateString();

    expect($squares[$peak]['tooltip'])->toBe(__('dashboard.heatmap.day', [
        'weekday' => $year['peak']->copy()->translatedFormat('l'),
        'date' => Format::date($peak),
        'value' => Format::money(patternsTotal($peak, $peak)),
    ]))
        ->and($squares[$quiet]['tooltip'])->toBe(__('dashboard.heatmap.quiet', [
            'weekday' => $year['quiet']->copy()->translatedFormat('l'),
            'date' => Format::date($quiet),
        ]));

    $view->assertSee($squares[$peak]['tooltip'], false);
});

/*
| The same grid read along its rows.
*/

test('the weekday totals are the grid’s other axis, over the same window', function () {
    $year = patternsYear();

    $view = patternsHeatmap();
    $window = $view->viewData('window');
    $rows = $view->viewData('rows');

    // The card's figure is the window's, and the rows are a split of it.
    expect($view->viewData('total'))->toBe(Format::money(patternsTotal($window->start, $window->end)));

    // The heaviest day of the year is a Thursday, or whatever it happens
    // to be — either way its weekday is the one that fills its bar.
    $heaviest = collect($rows)->firstWhere('width', 100.0);

    expect($heaviest['label'])->toBe($year['peak']->copy()->translatedFormat('l'))
        ->and($rows)->toHaveCount(7);

    $view->assertSee(__('dashboard.charts.weekdays'))
        ->assertSee($heaviest['label']);
});

/*
| How the money left.
*/

test('the rings are the accounts money left from, biggest first, and nothing else', function () {
    $category = ExpenseCategory::factory()->create();

    $bank = Account::query()->where('slug', 'bank')->firstOrFail();
    $cash = Account::query()->where('slug', 'cash')->firstOrFail();
    $wallet = Account::query()->where('slug', 'wallet')->firstOrFail();

    $spend = fn (float $amount, ?Account $account) => Expense::factory()
        ->for_($category)
        ->of($amount)
        ->on(today())
        ->create($account === null ? [] : ['account_id' => $account->getKey()]);

    $spend(600, $bank);
    $spend(300, $cash);
    // Named no account at all, so it is the default one's — which is the
    // cash box, so this adds to the ring above rather than making a third.
    $spend(100, null);

    $view = Livewire::actingAs(User::factory()->create())->test(AccountsPanel::class);

    expect($view->viewData('labels'))->toBe([$bank->name, $cash->name])
        // A radial bar is drawn as a percentage, and the shares add up.
        ->and($view->viewData('series'))->toBe([60.0, 40.0])
        // The amounts behind them are written, not counted again.
        ->and($view->viewData('formatted'))->toBe([
            Format::money(600),
            Format::money(400),
        ])
        ->and($view->viewData('total'))->toBe(Format::money(1000));

    $view->assertSee($bank->name)
        ->assertSee(Format::money(600))
        ->assertSee(Format::percent(60.0))
        // An account nothing was paid out of is not an empty ring.
        ->assertDontSee($wallet->name);
});

test('a period with nothing in it says so instead of drawing empty rings', function () {
    Expense::factory()->for_(ExpenseCategory::factory()->create())->of(500)->on(today())->create();

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::Yesterday->value])
        ->test(AccountsPanel::class)
        ->assertSee(__('dashboard.empty.no_data'))
        ->assertDontSee('data-chart', false);
});

/*
| What changed.
*/

test('the movers are the five biggest rises and the five biggest falls', function () {
    $lastMonth = today()->copy()->subMonthNoOverflow()->startOfMonth();

    // Seven categories moving up and two moving down, so the five-a-side
    // limit has something to leave out.
    foreach (range(1, 7) as $index) {
        $category = ExpenseCategory::factory()->named('صاعد '.$index, 'Up '.$index)->create();

        Expense::factory()->for_($category)->of(100)->on($lastMonth)->create();
        Expense::factory()->for_($category)->of(100 + 100 * $index)->on(today())->create();
    }

    foreach (range(1, 2) as $index) {
        $category = ExpenseCategory::factory()->named('هابط '.$index, 'Down '.$index)->create();

        Expense::factory()->for_($category)->of(1000 * $index)->on($lastMonth)->create();
        Expense::factory()->for_($category)->of(100)->on(today())->create();
    }

    $view = Livewire::actingAs(User::factory()->create())->test(Movers::class);

    $up = $view->viewData('up');
    $down = $view->viewData('down');

    expect($up)->toHaveCount(5)
        ->and($down)->toHaveCount(2)
        // Biggest move first, and the size of it is printed without the
        // sign — the arrow and the colour already say which way it went.
        ->and($up[0]['name'])->toBe('صاعد 7')
        ->and($up[0]['change'])->toBe(Format::money(700))
        ->and($up[0]['percent'])->toBe(Format::percent(700.0))
        ->and($down[0]['name'])->toBe('هابط 2')
        ->and($down[0]['change'])->toBe(Format::money(1900))
        ->and($down[0]['percent'])->toBe(Format::percent(95.0));

    $view->assertSee(__('dashboard.sections.movers_up'))
        ->assertSee(__('dashboard.sections.movers_down'))
        ->assertSee('صاعد 7')
        ->assertSee(Format::money(700))
        // The baseline is named rather than assumed.
        ->assertSee(__('dashboard.range.against', [
            'from' => Format::date($lastMonth),
            'to' => Format::date($lastMonth->copy()->endOfMonth()),
        ]));
});

test('a category that spent nothing last month is new, not up by infinity', function () {
    $category = ExpenseCategory::factory()->named('بند جديد', 'New category')->create();

    Expense::factory()->for_($category)->of(500)->on(today())->create();

    $view = Livewire::actingAs(User::factory()->create())->test(Movers::class);

    expect($view->viewData('up')[0]['percent'])->toBeNull()
        ->and($view->viewData('up')[0]['change'])->toBe(Format::money(500));

    $view->assertSee(__('dashboard.movers.new'));
});

test('a period with nothing before it has no baseline, and says that too', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(500)->on(today())->create();

    // "Since March", with no other end: a period open at one end has
    // nothing the same size behind it to compare with.
    $view = Livewire::actingAs(User::factory()->create())
        ->withQueryParams([
            'period' => DatePreset::Custom->value,
            'from' => today()->copy()->subMonthsNoOverflow(6)->toDateString(),
        ])
        ->test(Movers::class);

    expect($view->viewData('against'))->toBeNull()
        ->and($view->viewData('up'))->toBe([])
        ->and($view->viewData('down'))->toBe([]);

    $view->assertSee(__('dashboard.change.no_baseline'))
        ->assertSee(__('dashboard.empty.no_movers'));
});

test('the row is the way into the expenses behind it, over the period being read', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    Expense::factory()->for_($category)->of(100)->on(today()->copy()->subMonthsNoOverflow(2))->create();
    Expense::factory()->for_($category)->of(900)->on(today()->copy()->subMonthNoOverflow())->create();

    $view = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Movers::class);

    expect($view->viewData('up')[0]['query'])->toBe([
        'category' => (string) $category->getKey(),
        'period' => DatePreset::LastMonth->value,
    ]);

    $view->assertSee(route('expenses.index', [
        'category' => (string) $category->getKey(),
        'period' => DatePreset::LastMonth->value,
    ]));
});

/*
| All three follow the one filter.
*/

test('the three widgets follow the announcement instead of a reload', function () {
    patternsYear();

    $user = User::factory()->create();
    $end = today()->copy()->subMonthNoOverflow()->endOfMonth();

    // Twelve months, ending where the chosen period ends (D-041).
    Livewire::actingAs($user)
        ->test(Heatmap::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('window', fn ($window) => $window->end->toDateString() === $end->toDateString()
            && $window->start->toDateString() === $end->copy()
                ->subMonthsNoOverflow(11)
                ->startOfMonth()
                ->startOfWeek(Carbon::SATURDAY)
                ->toDateString());

    $month = today()->copy()->subMonthNoOverflow();

    Livewire::actingAs($user)
        ->test(AccountsPanel::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('total', Format::money(
            patternsTotal($month->copy()->startOfMonth(), $month->copy()->endOfMonth())
        ));

    // And the movers name the baseline the domain decided for the period
    // they were given — for a preset with no named predecessor that is the
    // same number of days immediately before it, not a calendar month.
    $before = DatePreset::LastMonth->range()->previous();

    Livewire::actingAs($user)
        ->test(Movers::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('against', __('dashboard.range.against', [
            'from' => Format::date($before->start),
            'to' => Format::date($before->end),
        ]));
});

test('a link opens the three of them on the period it was sent with', function () {
    patternsYear();

    $end = today()->copy()->subMonthNoOverflow()->endOfMonth();
    $query = ['period' => DatePreset::LastMonth->value];

    expect(patternsHeatmap($query)->viewData('window')->end->toDateString())
        ->toBe($end->toDateString());

    $month = today()->copy()->subMonthNoOverflow();

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams($query)
        ->test(AccountsPanel::class)
        ->assertViewHas('total', Format::money(
            patternsTotal($month->copy()->startOfMonth(), $month->copy()->endOfMonth())
        ));
});

/*
| What they cost.
*/

test('the three widgets cost the same number of queries however much has been spent', function () {
    $measure = function (): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Heatmap::class);
        Livewire::test(AccountsPanel::class);
        Livewire::test(Movers::class);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $this->actingAs(User::factory()->create());

    $year = patternsYear();

    $small = $measure();

    for ($index = 0; $index < 400; $index++) {
        Expense::factory()
            ->for_($index % 2 === 0 ? $year['power'] : $year['loans'])
            ->of(10 + $index)
            ->on(today()->copy()->subDays($index % 330))
            ->create();
    }

    expect($measure())->toBe($small);
});
