<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\Enums\DatePreset;
use App\Support\Settings;
use Illuminate\Support\Carbon;

beforeEach(function () {
    // A Sunday, mid-month, mid-year.
    Carbon::setTestNow('2026-10-18 09:30:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

test('each preset resolves to the period it names', function (DatePreset $preset, string $start, string $end) {
    $range = $preset->range();

    expect($range->start->toDateString())->toBe($start)
        ->and($range->end->toDateString())->toBe($end)
        ->and($range->preset)->toBe($preset);
})->with([
    [DatePreset::Today, '2026-10-18', '2026-10-18'],
    [DatePreset::Yesterday, '2026-10-17', '2026-10-17'],
    [DatePreset::ThisMonth, '2026-10-01', '2026-10-31'],
    [DatePreset::LastMonth, '2026-09-01', '2026-09-30'],
    [DatePreset::Last30Days, '2026-09-19', '2026-10-18'],
    [DatePreset::Last6Months, '2026-05-01', '2026-10-31'],
    [DatePreset::Last12Months, '2025-11-01', '2026-10-31'],
    [DatePreset::ThisYear, '2026-01-01', '2026-12-31'],
    [DatePreset::LastYear, '2025-01-01', '2025-12-31'],
]);

test('the week runs Saturday to Friday', function () {
    $week = DatePreset::ThisWeek->range();
    $previous = DatePreset::LastWeek->range();

    expect($week->start->dayOfWeek)->toBe(Carbon::SATURDAY)
        ->and($week->end->dayOfWeek)->toBe(Carbon::FRIDAY)
        ->and($week->contains(today()))->toBeTrue()
        ->and($week->days())->toBe(7)
        ->and($previous->end->toDateString())->toBe($week->start->copy()->subDay()->toDateString());
});

test('the year follows the fiscal year from the settings', function () {
    Settings::set('fiscal_year_start_month', 7);

    expect(DatePreset::ThisYear->range()->start->toDateString())->toBe('2026-07-01')
        ->and(DatePreset::ThisYear->range()->end->toDateString())->toBe('2027-06-30');

    // Before the fiscal year opens, "this year" is still the one in progress.
    expect(DatePreset::ThisYear->range('2026-03-15')->start->toDateString())->toBe('2025-07-01')
        ->and(DatePreset::LastYear->range('2026-03-15')->start->toDateString())->toBe('2024-07-01');
});

test('all time is unbounded and compares with nothing', function () {
    $range = DatePreset::AllTime->range();

    expect($range->isUnbounded())->toBeTrue()
        ->and($range->start)->toBeNull()
        ->and($range->days())->toBeNull()
        ->and($range->previous())->toBeNull()
        ->and($range->contains('1999-01-01'))->toBeTrue()
        ->and($range->key())->toBe('all');
});

test('a month is compared with the month before, not the previous thirty days', function () {
    $previous = DatePreset::ThisMonth->range()->previous();

    expect($previous->start->toDateString())->toBe('2026-09-01')
        ->and($previous->end->toDateString())->toBe('2026-09-30');
});

test('a custom range is compared with the same length before it', function () {
    $range = DateRange::custom('2026-10-10', '2026-10-19');

    $previous = $range->previous();

    expect($range->days())->toBe(10)
        ->and($previous->start->toDateString())->toBe('2026-09-30')
        ->and($previous->end->toDateString())->toBe('2026-10-09')
        ->and($previous->days())->toBe(10);
});

test('a range handed over backwards is straightened out', function () {
    $range = DateRange::custom('2026-10-31', '2026-10-01');

    expect($range->start->toDateString())->toBe('2026-10-01')
        ->and($range->end->toDateString())->toBe('2026-10-31');
});

test('a range knows what falls inside it', function () {
    $range = DatePreset::ThisMonth->range();

    expect($range->contains('2026-10-01'))->toBeTrue()
        ->and($range->contains('2026-10-31'))->toBeTrue()
        ->and($range->contains('2026-09-30'))->toBeFalse()
        ->and($range->contains('2026-11-01'))->toBeFalse()
        ->and($range->days())->toBe(31)
        ->and($range->key())->toBe('2026-10-01_2026-10-31');
});

test('a metric states the direction without judging it', function () {
    $up = Metric::of('1200.00', '1000.00');
    $down = Metric::of('800.00', '1000.00');
    $flat = Metric::of('1000.00', '1000.00');

    expect($up->direction)->toBe('up')
        ->and($up->change)->toBe('200.00')
        ->and($up->changePercent)->toBe(20.0)
        ->and($down->direction)->toBe('down')
        ->and($down->change)->toBe('-200.00')
        ->and($down->changePercent)->toBe(-20.0)
        ->and($flat->direction)->toBe('flat')
        ->and($flat->change)->toBe('0.00');
});

test('a metric with nothing to compare against says so', function () {
    $alone = Metric::of('1200.00');
    $fromZero = Metric::of('1200.00', '0.00');

    expect($alone->hasComparison())->toBeFalse()
        ->and($alone->changePercent)->toBeNull()
        // A jump from nothing has no meaningful percentage.
        ->and($fromZero->hasComparison())->toBeTrue()
        ->and($fromZero->change)->toBe('1200.00')
        ->and($fromZero->changePercent)->toBeNull();
});

test('a series carries its own total and peak', function () {
    $series = Series::of([
        new SeriesPoint('2026-08', 'Aug', '1000.50'),
        new SeriesPoint('2026-09', 'Sep', '2500.00'),
        new SeriesPoint('2026-10', 'Oct', '700.25'),
    ]);

    expect($series->total)->toBe('4200.75')
        ->and($series->max)->toBe('2500.00')
        ->and($series->labels())->toBe(['Aug', 'Sep', 'Oct'])
        ->and($series->values())->toBe(['1000.50', '2500.00', '700.25'])
        ->and($series->isEmpty())->toBeFalse();

    expect(Series::of([])->total)->toBe('0.00');
});
