<?php

use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 09:30:00');

    $this->analytics = app(AnalyticsService::class);
    $this->category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
});

afterEach(function () {
    Carbon::setTestNow();
});

function spend(float $amount, string $on): Expense
{
    return Expense::factory()
        ->for_(test()->category)
        ->of($amount)
        ->on($on)
        ->create();
}

test('today is read against yesterday', function () {
    spend(1200, '2026-10-18');
    spend(300.50, '2026-10-18');
    spend(1000, '2026-10-17');

    $metric = $this->analytics->today();

    expect($metric->value)->toBe('1500.50')
        ->and($metric->previous)->toBe('1000.00')
        ->and($metric->change)->toBe('500.50')
        ->and($metric->changePercent)->toBe(50.05)
        ->and($metric->direction)->toBe('up')
        ->and($metric->count)->toBe(2);
});

test('yesterday is read against the day before it', function () {
    spend(400, '2026-10-18');
    spend(1000, '2026-10-17');
    spend(2000, '2026-10-16');

    $metric = $this->analytics->yesterday();

    expect($metric->value)->toBe('1000.00')
        ->and($metric->previous)->toBe('2000.00')
        ->and($metric->changePercent)->toBe(-50.0)
        ->and($metric->direction)->toBe('down');
});

test('the week is read Saturday to Friday, against the week before', function () {
    $week = DatePreset::ThisWeek->range();

    // Both ends of this week, and both ends of the one before.
    spend(100, $week->start->toDateString());
    spend(250, $week->end->toDateString());
    spend(1000, $week->start->copy()->subDay()->toDateString());
    spend(500, $week->start->copy()->subDays(7)->toDateString());

    $metric = $this->analytics->thisWeek();

    expect($metric->value)->toBe('350.00')
        ->and($metric->previous)->toBe('1500.00')
        ->and($metric->direction)->toBe('down');
});

test('the month is read against last month', function () {
    spend(6000, '2026-10-01');
    spend(4000, '2026-10-31');
    spend(1, '2026-11-01');
    spend(8000, '2026-09-15');

    $metric = $this->analytics->thisMonth();

    expect($metric->value)->toBe('10000.00')
        ->and($metric->previous)->toBe('8000.00')
        ->and($metric->change)->toBe('2000.00')
        ->and($metric->changePercent)->toBe(25.0);
});

test('the year is read against the year before', function () {
    spend(5000, '2026-01-01');
    spend(7000, '2026-12-31');
    spend(4000, '2025-06-15');
    spend(1000, '2024-06-15');

    $metric = $this->analytics->thisYear();

    expect($metric->value)->toBe('12000.00')
        ->and($metric->previous)->toBe('4000.00')
        ->and($metric->changePercent)->toBe(200.0)
        ->and($metric->direction)->toBe('up');
});

test('all time counts everything and compares with nothing', function () {
    spend(5000, '2023-02-11');
    spend(2500.25, '2026-10-18');

    $metric = $this->analytics->allTime();

    expect($metric->value)->toBe('7500.25')
        ->and($metric->count)->toBe(2)
        ->and($metric->hasComparison())->toBeFalse();
});

test('the last thirty days end today and include the quiet ones', function () {
    spend(900, '2026-10-18');
    spend(100, '2026-09-19');
    spend(50, '2026-09-18');

    $series = $this->analytics->lastThirtyDays();

    expect($series->points)->toHaveCount(30)
        ->and($series->points[0]->key)->toBe('2026-09-19')
        ->and($series->points[29]->key)->toBe('2026-10-18')
        ->and($series->total)->toBe('1000.00')
        ->and($series->max)->toBe('900.00');
});

test('the last six months run month by month up to this one', function () {
    spend(1000, '2026-05-10');
    spend(2000, '2026-10-10');
    spend(9999, '2026-04-30');

    $series = $this->analytics->lastSixMonths();

    expect(collect($series->points)->pluck('key')->all())
        ->toBe(['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'])
        ->and($series->values())->toBe(['1000.00', '0.00', '0.00', '0.00', '0.00', '2000.00'])
        ->and($series->total)->toBe('3000.00');
});

test('the last twelve months stretch back a year', function () {
    spend(500, '2025-11-05');
    spend(700, '2026-10-05');

    $series = $this->analytics->lastTwelveMonths();

    expect($series->points)->toHaveCount(12)
        ->and($series->points[0]->key)->toBe('2025-11')
        ->and($series->points[11]->key)->toBe('2026-10')
        ->and($series->total)->toBe('1200.00');
});

test('a custom range is read against the same length before it', function () {
    spend(300, '2026-10-10');
    spend(700, '2026-10-12');
    spend(400, '2026-10-05');

    $metric = $this->analytics->custom('2026-10-08', '2026-10-14');

    expect($metric->value)->toBe('1000.00')
        ->and($metric->previous)->toBe('400.00')
        ->and($metric->count)->toBe(2);
});

test('the whole picture comes back in one object', function () {
    spend(100, '2026-10-18');
    spend(200, '2026-10-17');
    spend(300, '2026-09-10');
    spend(400, '2025-05-10');

    $totals = $this->analytics->timeTotals();

    expect($totals->today->value)->toBe('100.00')
        ->and($totals->yesterday->value)->toBe('200.00')
        ->and($totals->thisMonth->value)->toBe('300.00')
        ->and($totals->thisYear->value)->toBe('600.00')
        ->and($totals->allTime->value)->toBe('1000.00')
        ->and($totals->lastSixMonths->points)->toHaveCount(6)
        ->and($totals->lastTwelveMonths->points)->toHaveCount(12)
        ->and($totals->lastThirtyDays->points)->toHaveCount(30);

    expect(array_keys($totals->toArray()))->toBe([
        'today', 'yesterday', 'this_week', 'this_month', 'this_year',
        'all_time', 'last_30_days', 'last_6_months', 'last_12_months',
    ]);
});

test('every figure can be read for one branch alone', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->of(2500)->on('2026-10-18')->create();
    spend(9000, '2026-10-18');

    $totals = $this->analytics->timeTotals($advances);

    expect($totals->today->value)->toBe('2500.00')
        ->and($totals->thisMonth->value)->toBe('2500.00')
        ->and($totals->allTime->value)->toBe('2500.00')
        ->and($this->analytics->today()->value)->toBe('11500.00');
});

test('deleted spending is left out of every figure', function () {
    spend(1000, '2026-10-18');
    $removed = spend(400, '2026-10-18');

    $removed->delete();

    $totals = $this->analytics->timeTotals();

    expect($totals->today->value)->toBe('1000.00')
        ->and($totals->today->count)->toBe(1)
        ->and($totals->allTime->value)->toBe('1000.00')
        ->and($totals->lastThirtyDays->total)->toBe('1000.00');
});
