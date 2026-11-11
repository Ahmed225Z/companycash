<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Dashboard\Kpis;
use App\Models\User;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P7.2 — the four figures the dashboard opens with.
|
| The task's own test is the whole point of this file: every figure on a
| card is compared with a direct query on the expenses table, run here in
| the test rather than through the service the screen reads. If a card ever
| prints a number of its own invention — a placeholder left behind, a total
| summed in PHP over a page of rows — these comparisons are what notices.
|
| The periods are the other half. A card called "spent today" means today,
| whatever the dashboard's filter happens to say, so there is a test that
| opens the row behind a ?period=last_month link and finds today's figure
| still on it (D-039).
*/

beforeEach(function () {
    app()->setLocale('ar');
});

/**
 * Spending in one period, summed by the database and nothing else.
 */
function spentBetween(string $from, string $to): string
{
    return Money::of(
        DB::table('expenses')
            ->whereNull('deleted_at')
            ->whereBetween('spent_at', [$from, $to])
            ->sum('amount')
    );
}

/**
 * One expense in each period the cards read, each a different amount so
 * no card can pass by printing another card's figure.
 */
function kpiSpending(): void
{
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    $on = fn (mixed $date, float $amount) => Expense::factory()
        ->for_($category)
        ->of($amount)
        ->on($date)
        ->create();

    $on(today(), 500);
    $on(today()->subDay(), 300);
    $on(today()->startOfMonth(), 700);
    $on(today()->subMonthNoOverflow()->startOfMonth(), 1200);
    $on(today()->startOfYear(), 900);
    $on(today()->subYear()->startOfYear(), 2000);
}

function thisMonthSpending(): string
{
    return spentBetween(
        today()->startOfMonth()->toDateString(),
        today()->endOfMonth()->toDateString(),
    );
}

/*
| The figures.
*/

test('every card prints what the database holds for its own period', function () {
    kpiSpending();

    // The fiscal year starts in January unless somebody changes the
    // setting, so this year is the calendar year here.
    Livewire::actingAs(User::factory()->create())
        ->test(Kpis::class)
        ->assertSee(Format::moneyCompact(spentBetween(today()->toDateString(), today()->toDateString())))
        ->assertSee(Format::moneyCompact(thisMonthSpending()))
        ->assertSee(Format::moneyCompact(spentBetween(
            today()->startOfYear()->toDateString(),
            today()->endOfYear()->toDateString(),
        )));
});

test('the month and the year carry the period before them', function () {
    kpiSpending();

    $month = thisMonthSpending();

    $lastMonth = spentBetween(
        today()->subMonthNoOverflow()->startOfMonth()->toDateString(),
        today()->subMonthNoOverflow()->endOfMonth()->toDateString(),
    );

    $change = Money::percentOf(Money::subtract($month, $lastMonth), $lastMonth);

    Livewire::actingAs(User::factory()->create())
        ->test(Kpis::class)
        ->assertSee(Format::percent(abs($change)))
        ->assertSee(__('dashboard.kpi.vs_yesterday'))
        ->assertSee(__('dashboard.kpi.vs_last_month'))
        ->assertSee(__('dashboard.kpi.vs_last_year'));
});

test('the projection is this month\'s pace carried across the whole month', function () {
    kpiSpending();

    // Spending so far over the days so far, across every day of the
    // month — the days gone, not the days the month will eventually have.
    $pace = Money::divide(thisMonthSpending(), today()->day);
    $projection = Money::multiply($pace, today()->daysInMonth);

    Livewire::actingAs(User::factory()->create())
        ->test(Kpis::class)
        ->assertSee(__('dashboard.kpi.projection'))
        ->assertSee(Format::moneyCompact($projection));
});

test('an empty table reads as zero rather than as a placeholder', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(Kpis::class)
        ->assertSee(Format::moneyCompact(Money::ZERO))
        ->assertSee(__('dashboard.kpi.today'))
        ->assertSee(__('dashboard.kpi.month'))
        ->assertSee(__('dashboard.kpi.year'))
        ->assertSee(__('dashboard.kpi.projection'));
});

/*
| The periods, and the way out of the row.
*/

test('the four cards keep their own periods whatever the filter says', function () {
    kpiSpending();

    Livewire::actingAs(User::factory()->create())
        ->withQueryParams(['period' => DatePreset::LastMonth->value])
        ->test(Kpis::class)
        // Today is still today: 500, not last month's 1,200.
        ->assertSee(Format::moneyCompact(spentBetween(today()->toDateString(), today()->toDateString())))
        ->assertSee(Format::moneyCompact(thisMonthSpending()));
});

test('each card is the way into the rows it counts', function (DatePreset $preset) {
    Livewire::actingAs(User::factory()->create())
        ->test(Kpis::class)
        ->assertSee(route('expenses.index', ['period' => $preset->value]), false);
})->with([
    DatePreset::Today,
    DatePreset::ThisMonth,
    DatePreset::ThisYear,
]);

test('a saved expense is read again rather than patched', function () {
    kpiSpending();

    $page = Livewire::actingAs(User::factory()->create())->test(Kpis::class);

    Expense::factory()
        ->for_(ExpenseCategory::first())
        ->of(2500)
        ->on(today())
        ->create();

    $page->dispatch('expenses-changed')
        ->assertSee(Format::moneyCompact(spentBetween(today()->toDateString(), today()->toDateString())));
});

/*
| And the guard every list on this project carries: the row costs the same
| whatever the data behind it. These figures are summed and grouped by the
| database, so a thousand expenses are the same number of queries as four.
*/

test('the row costs the same number of queries however much has been spent', function () {
    $measure = function (): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Kpis::class);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $this->actingAs(User::factory()->create());

    kpiSpending();

    $small = $measure();

    $category = ExpenseCategory::first();

    for ($i = 0; $i < 1_000; $i++) {
        Expense::factory()
            ->for_($category)
            ->of(10 + $i)
            ->on(today()->subDays($i % 90))
            ->create();
    }

    expect(Expense::count())->toBe(1_006)
        ->and($measure())->toBe($small);
});
