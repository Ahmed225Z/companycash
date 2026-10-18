<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Support\Settings;
use Illuminate\Support\Carbon;

beforeEach(function () {
    // The tenth of a thirty-day month: ten days gone, twenty to come.
    Carbon::setTestNow('2026-11-10 12:00:00');

    $this->analytics = app(AnalyticsService::class);
    $this->category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
});

afterEach(function () {
    Carbon::setTestNow();
});

function spendOn(string $date, float $amount): Expense
{
    return Expense::factory()->for_(test()->category)->of($amount)->on($date)->create();
}

test('the daily average is taken over the days that have passed', function () {
    // 1,000 over the first ten days of a thirty-day month.
    foreach (range(1, 10) as $day) {
        spendOn('2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 100);
    }

    $pace = $this->analytics->pace();

    expect($pace->spentThisMonth)->toBe('1000.00')
        ->and($pace->daysElapsed)->toBe(10)
        ->and($pace->daysInMonth)->toBe(30)
        ->and($pace->daysRemaining)->toBe(20)
        ->and($pace->dailyAverage)->toBe('100.00');
});

test('the projection carries that average across the whole month', function () {
    foreach (range(1, 10) as $day) {
        spendOn('2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 100);
    }

    expect($this->analytics->burnRate())->toBe('100.00')
        ->and($this->analytics->projectedMonthTotal())->toBe('3000.00')
        ->and($this->analytics->pace()->projectedMonthTotal)->toBe('3000.00');
});

test('a month that has finished is measured over all of its days', function () {
    spendOn('2026-10-05', 3100);

    $average = $this->analytics->dailyAverage(DatePreset::LastMonth->range());

    expect($average)->toBe('100.00');
});

test('the average payment is the total over the number of payments', function () {
    spendOn('2026-11-02', 1000);
    spendOn('2026-11-03', 250.50);
    spendOn('2026-11-04', 749.50);

    $pace = $this->analytics->pace();

    expect($pace->operationsThisMonth)->toBe(3)
        ->and($pace->averageTransaction)->toBe('666.66')
        ->and($this->analytics->operations(DatePreset::ThisMonth->range()))->toBe(3);
});

test('the monthly average is taken over the months that have started', function () {
    spendOn('2026-01-15', 5000);
    spendOn('2026-06-15', 5000);
    spendOn('2026-11-05', 1000);

    // January to November is eleven months, 11,000 spent.
    expect($this->analytics->monthlyAverage(DatePreset::ThisYear->range()))->toBe('1000.00');
});

test('what is left of the monthly ceiling is counted down', function () {
    Settings::set('global_monthly_max', 10000);

    spendOn('2026-11-02', 2500);
    spendOn('2026-11-03', 1500);

    $pace = $this->analytics->pace();

    expect($pace->monthlyCeiling)->toBe('10000.00')
        ->and($pace->remainingAllowance)->toBe('6000.00')
        ->and($pace->hasCeiling())->toBeTrue();
});

test('the ceiling cannot be overdrawn into a negative allowance', function () {
    Settings::set('global_monthly_max', 1000);

    spendOn('2026-11-02', 2500);

    expect($this->analytics->pace()->remainingAllowance)->toBe('0.00');
});

test('a month heading past the ceiling says so before it gets there', function () {
    Settings::set('global_monthly_max', 2000);

    // 100 a day for ten days projects to 3,000 over the month.
    foreach (range(1, 10) as $day) {
        spendOn('2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 100);
    }

    $pace = $this->analytics->pace();

    expect($pace->projectedMonthTotal)->toBe('3000.00')
        ->and($pace->projectedOverspend)->toBe('1000.00')
        ->and($pace->onTrack())->toBeFalse()
        // The ceiling has not actually been reached yet.
        ->and($pace->remainingAllowance)->toBe('1000.00');
});

test('a month inside the ceiling is on track', function () {
    Settings::set('global_monthly_max', 100000);

    spendOn('2026-11-02', 500);

    $pace = $this->analytics->pace();

    expect($pace->projectedOverspend)->toBe('0.00')
        ->and($pace->onTrack())->toBeTrue();
});

test('with no ceiling set there is nothing to be off course from', function () {
    Settings::forget('global_monthly_max');

    spendOn('2026-11-02', 999999);

    $pace = $this->analytics->pace();

    expect($pace->hasCeiling())->toBeFalse()
        ->and($pace->monthlyCeiling)->toBeNull()
        ->and($pace->remainingAllowance)->toBeNull()
        ->and($pace->projectedOverspend)->toBeNull()
        ->and($pace->onTrack())->toBeTrue();
});

test('the pace of one branch leaves the company ceiling out of it', function () {
    Settings::set('global_monthly_max', 10000);

    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->of(2000)->on('2026-11-05')->create();
    spendOn('2026-11-05', 8000);

    $pace = $this->analytics->pace($advances);

    expect($pace->spentThisMonth)->toBe('2000.00')
        ->and($pace->monthlyCeiling)->toBeNull()
        ->and($pace->dailyAverage)->toBe('200.00');
});

test('a month with nothing in it reports zeros rather than failing', function () {
    $pace = $this->analytics->pace();

    expect($pace->spentThisMonth)->toBe('0.00')
        ->and($pace->operationsThisMonth)->toBe(0)
        ->and($pace->dailyAverage)->toBe('0.00')
        ->and($pace->averageTransaction)->toBe('0.00')
        ->and($pace->projectedMonthTotal)->toBe('0.00')
        ->and($this->analytics->averageTransaction(DateRange::custom('2026-01-01', '2026-01-31')))->toBe('0.00');
});

test('how far through the month we are is reported for the progress bar', function () {
    $pace = $this->analytics->pace();

    expect($pace->monthProgress())->toBe(33.33)
        ->and($pace->daysElapsed)->toBe(10)
        ->and($pace->daysRemaining)->toBe(20);
});
