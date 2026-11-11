<?php

use App\Domain\Expenses\DTOs\CategoryBand;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Enums\TrendSpan;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Period;
use App\Livewire\Dashboard\Ranking;
use App\Livewire\Dashboard\Stack;
use App\Models\User;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| P7.5 — the two charts that compare the categories with each other.
|
| The task's own test is a click: Advances, and then Ahmed Ashraf and
| Hossam with their figures. So the drill-down is most of this file — one
| level, two levels, and the three ways a focus can be nonsense — because
| that click is the only thing on the dashboard that changes what two
| widgets are about at once.
|
| The acceptance criterion is "the drill-down works for two levels", which
| the tree here is built three deep to prove.
|
| The rest holds the stack to the one property that makes a stacked chart
| worth drawing: a column has to be the month. Every band total and every
| column total asserted here is compared with a direct query on the
| expenses table rather than with the service the screen reads.
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * Spending between two dates, summed by the database and nothing else.
 */
function analysisTotal(mixed $from, mixed $to, ?ExpenseCategory $category = null): string
{
    $query = DB::table('expenses')
        ->whereNull('deleted_at')
        ->whereBetween('spent_at', [
            Carbon::parse($from)->toDateString(),
            Carbon::parse($to)->toDateString(),
        ]);

    if ($category !== null) {
        $branch = $category->branch_path;

        $query->whereIn('expense_category_id', ExpenseCategory::query()
            ->where(fn ($inner) => $inner
                ->whereKey($category->getKey())
                ->orWhere('path', $branch)
                ->orWhere('path', 'like', $branch.'/%'))
            ->pluck('id'));
    }

    return Money::of($query->sum('amount'));
}

/**
 * Advances with two people under it and a third level under one of them,
 * plus a second root big enough to come first in the ranking.
 *
 * @return array{loans: ExpenseCategory, ahmed: ExpenseCategory, hossam: ExpenseCategory, ramadan: ExpenseCategory, power: ExpenseCategory}
 */
function analysisTree(): array
{
    $loans = ExpenseCategory::factory()->named('السلف', 'Loans')->withLimits(null, 2000)->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($loans)->create();
    $hossam = ExpenseCategory::factory()->named('حسام', 'Hossam')->childOf($loans)->create();
    $ramadan = ExpenseCategory::factory()->named('سلفة رمضان', 'Ramadan advance')->childOf($ahmed)->create();
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    $on = fn (ExpenseCategory $category, mixed $date, float $amount) => Expense::factory()
        ->for_($category)
        ->of($amount)
        ->on($date)
        ->create();

    // This month: Advances is 1,000 in all — 400 on Ahmed, 200 under him,
    // 300 on Hossam and 100 filed on Advances itself.
    $on($ahmed, today(), 400);
    $on($ramadan, today(), 200);
    $on($hossam, today(), 300);
    $on($loans, today(), 100);
    $on($power, today(), 1500);

    // And a month behind it, so a stack has more than one column with
    // anything in it.
    $on($hossam, today()->subMonthNoOverflow()->startOfMonth(), 250);
    $on($power, today()->subMonthNoOverflow()->startOfMonth(), 700);

    return compact('loans', 'ahmed', 'hossam', 'ramadan', 'power');
}

/**
 * The ranking, as somebody arriving by link would see it.
 */
function analysisRanking(array $query = []): Testable
{
    return Livewire::actingAs(User::factory()->create())
        ->withQueryParams($query)
        ->test(Ranking::class);
}

/*
| The ranking: the level, the order, and the two bars on every row.
*/

test('the ranking is the top level, biggest first, each bar read against the biggest', function () {
    $tree = analysisTree();

    $rows = analysisRanking()->viewData('rows');

    expect(array_column($rows, 'name'))->toBe(['الكهرباء', 'السلف'])
        ->and($rows[0]['value'])->toBe(Format::money(analysisTotal(today()->startOfMonth(), today()->endOfMonth(), $tree['power'])))
        ->and($rows[1]['value'])->toBe(Format::money(analysisTotal(today()->startOfMonth(), today()->endOfMonth(), $tree['loans'])))
        // The biggest row fills its bar; the rest are shares of it, not of
        // the company's total.
        ->and($rows[0]['width'])->toBe(100.0)
        ->and($rows[1]['width'])->toEqualWithDelta(66.67, 0.01);
});

test('a category with a ceiling carries the limit the domain decided, and one without says so', function () {
    $tree = analysisTree();

    $view = analysisRanking();
    $rows = collect($view->viewData('rows'))->keyBy('name');

    // Half of two thousand, and the status is the checker's own.
    expect($rows['السلف']['report']->status)->toBe(LimitStatus::Normal)
        ->and($rows['السلف']['report']->percentUsed)->toEqualWithDelta(50.0, 0.01)
        ->and($rows['الكهرباء']['report'])->toBeNull();

    $view->assertSee(Format::percent(50.0))
        ->assertSee(__('limits.no_limit'))
        ->assertSee('data-progress-tone="success"', false);

    // The ceiling moves under what has already been spent: the same row,
    // the same expenses, a red bar.
    $tree['loans']->update(['max_limit' => 800]);

    analysisRanking()->assertSee('data-progress-tone="danger"', false);
});

/*
| The acceptance criterion: the drill-down, and how far it goes.
*/

test('clicking a category shows the people under it with their figures', function () {
    $tree = analysisTree();

    $view = analysisRanking()->call('drill', (string) $tree['loans']->getKey());

    $rows = $view->viewData('rows');

    expect(array_column($rows, 'name'))->toBe(['أحمد أشرف', 'حسام'])
        ->and($rows[0]['value'])->toBe(Format::money(600))
        ->and($rows[1]['value'])->toBe(Format::money(300));

    $view->assertSee('أحمد أشرف')
        ->assertSee('حسام')
        ->assertSee(Format::money(600))
        // Where the list is now, and the way back out of it.
        ->assertSee(__('common.categories'))
        ->assertDontSee('الكهرباء');
});

test('the drill-down goes two levels down and back out again', function () {
    $tree = analysisTree();

    $view = analysisRanking()
        ->call('drill', (string) $tree['loans']->getKey())
        ->call('drill', (string) $tree['ahmed']->getKey());

    expect(array_column($view->viewData('rows'), 'name'))->toBe(['سلفة رمضان'])
        ->and($view->viewData('rows')[0]['value'])->toBe(Format::money(200))
        // The trail is the whole way back: all categories, Advances, here.
        ->and(array_column($view->viewData('trail'), 'label'))
        ->toBe([__('common.categories'), 'السلف', 'أحمد أشرف']);

    // And the trail is the way out, one step at a time.
    $view->call('drill', (string) $tree['loans']->getKey());

    expect(array_column($view->viewData('rows'), 'name'))->toBe(['أحمد أشرف', 'حسام']);

    $view->call('drill', '');

    expect(array_column($view->viewData('rows'), 'name'))->toBe(['الكهرباء', 'السلف']);
});

test('a leaf is not a level, and neither is a focus nobody can read', function () {
    $tree = analysisTree();

    foreach (['', 'nonsense', '999999', (string) $tree['ramadan']->getKey()] as $focus) {
        expect(array_column(analysisRanking(['focus' => $focus])->viewData('rows'), 'name'))
            ->toBe(['الكهرباء', 'السلف']);
    }
});

test('the drilled list is a link somebody can send', function () {
    $tree = analysisTree();

    // Arriving at ?focus=<advances> opens on the level the sender saw,
    // trail and all, without a click.
    $view = analysisRanking(['focus' => (string) $tree['loans']->getKey()]);

    expect(array_column($view->viewData('rows'), 'name'))->toBe(['أحمد أشرف', 'حسام'])
        ->and($view->viewData('focused')->name)->toBe('السلف');
});

/*
| The stack: the bands, the columns, and the drill-down it follows.
*/

test('the stack is the top level, a band per category and a column per month', function () {
    analysisTree();

    $window = TrendSpan::Months6->window(DatePreset::ThisMonth->range());

    $chart = Livewire::actingAs(User::factory()->create())->test(Stack::class);

    expect($chart->viewData('categories'))->toHaveCount(6)
        ->and(array_column($chart->viewData('series'), 'name'))->toBe(['الكهرباء', 'السلف'])
        ->and($chart->viewData('total'))->toBe(Format::money(analysisTotal($window->start, $window->end)));
});

test('a column is the month: the bands of one add up to what was spent in it', function () {
    analysisTree();

    $window = TrendSpan::Months6->window(DatePreset::ThisMonth->range());

    $stack = Livewire::actingAs(User::factory()->create())->test(Stack::class)->viewData('stack');

    $month = $window->start->copy()->startOfMonth();

    foreach (array_keys($stack->labels) as $column) {
        $spent = analysisTotal($month->copy()->startOfMonth(), $month->copy()->endOfMonth());

        $drawn = Money::sum(array_map(
            fn (CategoryBand $band) => $band->series->points[$column]->value,
            $stack->bands,
        ));

        expect($drawn)->toBe($spent);

        $month->addMonthNoOverflow();
    }
});

test('the tail of a level is gathered into one band rather than drawn as slivers', function () {
    foreach (range(1, 9) as $index) {
        $category = ExpenseCategory::factory()->named('بند '.$index, 'Category '.$index)->create();

        Expense::factory()->for_($category)->of(100 * $index)->on(today())->create();
    }

    $window = TrendSpan::Months6->window(DatePreset::ThisMonth->range());

    $chart = Livewire::actingAs(User::factory()->create())->test(Stack::class);

    $bands = array_column($chart->viewData('series'), 'name');

    // Five categories and everything else — and the chart still adds up to
    // what the window holds.
    expect($bands)->toHaveCount(6)
        ->and($bands[5])->toBe(__('dashboard.charts.other'))
        ->and($chart->viewData('total'))->toBe(Format::money(analysisTotal($window->start, $window->end)));

    $chart->assertSee(__('dashboard.charts.other'));
});

test('the stack follows the ranking into a category, and still adds up to it', function () {
    $tree = analysisTree();

    $window = TrendSpan::Months6->window(DatePreset::ThisMonth->range());

    $chart = Livewire::actingAs(User::factory()->create())
        ->test(Stack::class)
        ->dispatch(Ranking::EVENT, category: (string) $tree['loans']->getKey());

    expect($chart->viewData('parent')->getKey())->toBe($tree['loans']->getKey())
        // The people under Advances, and the money filed on Advances
        // itself as a band of its own — so the columns are the parent's
        // total rather than its children's.
        ->and(array_column($chart->viewData('series'), 'name'))
        ->toBe(['أحمد أشرف', 'حسام', __('dashboard.charts.direct')])
        ->and($chart->viewData('total'))
        ->toBe(Format::money(analysisTotal($window->start, $window->end, $tree['loans'])));

    $chart->assertSee(__('dashboard.charts.breakdown'))->assertSee('السلف');
});

test('the drill-down is announced once and read by both widgets', function () {
    $tree = analysisTree();

    analysisRanking()
        ->call('drill', (string) $tree['loans']->getKey())
        ->assertDispatched(Ranking::EVENT, category: (string) $tree['loans']->getKey());

    // And the chart reads it off the address bar on the first paint, the
    // same two ways a widget follows the period.
    $chart = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['focus' => (string) $tree['loans']->getKey()])
        ->test(Stack::class);

    expect($chart->viewData('parent')->getKey())->toBe($tree['loans']->getKey());
});

/*
| Both of them follow the global filter, in the way each of them can.
*/

test('the stack ends where the chosen period ends and the ranking reads it as it is', function () {
    analysisTree();

    $end = today()->subMonthNoOverflow()->endOfMonth();

    $chart = Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Stack::class);

    expect($chart->viewData('window')->end->toDateString())->toBe($end->toDateString())
        ->and($chart->viewData('window')->start->toDateString())
        ->toBe($end->copy()->subMonthsNoOverflow(5)->startOfMonth()->toDateString());

    // The ranking has no span of its own, so the chosen period is the only
    // thing it could mean (D-039).
    $month = today()->subMonthNoOverflow();

    analysisRanking(['period' => DatePreset::LastMonth->value])
        ->assertViewHas('total', Format::money(
            analysisTotal($month->copy()->startOfMonth(), $month->copy()->endOfMonth())
        ));
});

test('both widgets follow the announcement instead of a reload', function () {
    analysisTree();

    $end = today()->subMonthNoOverflow()->endOfMonth();

    Livewire::actingAs(User::factory()->create())
        ->test(Stack::class)
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('window', fn ($window) => $window->end->toDateString() === $end->toDateString());

    $month = today()->subMonthNoOverflow();

    analysisRanking()
        ->dispatch(Period::EVENT, preset: DatePreset::LastMonth->value, start: '', end: '')
        ->assertViewHas('total', Format::money(
            analysisTotal($month->copy()->startOfMonth(), $month->copy()->endOfMonth())
        ));
});

/*
| Reading them, and paying for them.
*/

test('the figures both widgets print are written by the server, in the language being read', function () {
    analysisTree();

    $user = User::factory()->create();

    Livewire::actingAs($user)->test(Stack::class)
        ->assertSee('السلف')
        ->assertSee(__('dashboard.charts.top_categories'));

    app()->setLocale('en');

    Livewire::actingAs($user)->test(Stack::class)
        ->assertSee('Loans')
        ->assertSee(__('dashboard.charts.top_categories'));

    Livewire::actingAs($user)->test(Ranking::class)
        ->assertSee('Electricity')
        ->assertSee(__('dashboard.charts.categories_ranked'));
});

test('a period with nothing in it says so instead of drawing an empty stack', function () {
    analysisTree();

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams([
            'period' => DatePreset::Custom->value,
            'from' => today()->subYears(3)->toDateString(),
            'to' => today()->subYears(3)->addDay()->toDateString(),
        ])
        ->test(Stack::class)
        ->assertSee(__('dashboard.empty.no_data'))
        ->assertDontSee('data-chart', false);
});

test('both widgets cost the same number of queries however much has been spent', function () {
    $measure = function (): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Stack::class);
        Livewire::test(Ranking::class);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $this->actingAs(User::factory()->create());

    $tree = analysisTree();

    $small = $measure();

    for ($i = 0; $i < 400; $i++) {
        Expense::factory()
            ->for_($i % 2 === 0 ? $tree['ahmed'] : $tree['power'])
            ->of(10 + $i)
            ->on(today()->subDays($i % 150))
            ->create();
    }

    expect($measure())->toBe($small);
});
