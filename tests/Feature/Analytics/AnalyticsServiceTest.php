<?php

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Actions\MoveCategory;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Models\User;
use App\Support\AnalyticsCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 09:30:00');
    $this->actingAs(User::factory()->create());
    $this->analytics = app(AnalyticsService::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('spending in a period is read with the period before it', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(4000)->on('2026-09-10')->create();
    Expense::factory()->for_($category)->of(1000)->on('2026-09-20')->create();
    Expense::factory()->for_($category)->of(6000)->on('2026-10-05')->create();

    $metric = $this->analytics->spending(DatePreset::ThisMonth->range());

    expect($metric->value)->toBe('6000.00')
        ->and($metric->previous)->toBe('5000.00')
        ->and($metric->change)->toBe('1000.00')
        ->and($metric->changePercent)->toBe(20.0)
        ->and($metric->direction)->toBe('up')
        ->and($metric->count)->toBe(1);
});

test('a metric can be narrowed to one branch', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();
    $other = ExpenseCategory::factory()->create();

    Expense::factory()->for_($advances)->of(1000)->on('2026-10-05')->create();
    Expense::factory()->for_($ahmed)->of(2500)->on('2026-10-06')->create();
    Expense::factory()->for_($other)->of(9000)->on('2026-10-07')->create();

    expect($this->analytics->sum(DatePreset::ThisMonth->range(), $advances))->toBe('3500.00')
        ->and($this->analytics->sum(DatePreset::ThisMonth->range()))->toBe('12500.00')
        ->and($this->analytics->count(DatePreset::ThisMonth->range(), $advances))->toBe(2);
});

test('an unbounded period covers everything ever recorded', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(500)->on('2024-01-15')->create();
    Expense::factory()->for_($category)->of(700)->on('2026-10-05')->create();

    expect($this->analytics->sum(DatePreset::AllTime->range()))->toBe('1200.00');
});

test('a daily series has a point for every day, including the quiet ones', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(300)->on('2026-10-01')->create();
    Expense::factory()->for_($category)->of(200)->on('2026-10-01')->create();
    Expense::factory()->for_($category)->of(900)->on('2026-10-03')->create();

    $series = $this->analytics->dailySeries(DateRange::custom('2026-10-01', '2026-10-04'));

    expect($series->points)->toHaveCount(4)
        ->and($series->values())->toBe(['500.00', '0.00', '900.00', '0.00'])
        ->and($series->total)->toBe('1400.00')
        ->and($series->max)->toBe('900.00');
});

test('a monthly series spans the whole period in order', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(1000)->on('2026-08-10')->create();
    Expense::factory()->for_($category)->of(2000)->on('2026-10-10')->create();

    $series = $this->analytics->monthlySeries(DatePreset::Last6Months->range());

    expect($series->points)->toHaveCount(6)
        ->and(collect($series->points)->pluck('key')->all())
        ->toBe(['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'])
        ->and($series->values())->toBe(['0.00', '0.00', '0.00', '1000.00', '0.00', '2000.00'])
        ->and($series->total)->toBe('3000.00');
});

test('asking the same question twice only asks the database once', function () {
    $category = ExpenseCategory::factory()->create();
    Expense::factory()->for_($category)->of(1500)->on('2026-10-05')->create();

    $range = DatePreset::ThisMonth->range();

    DB::enableQueryLog();
    $first = $this->analytics->spending($range);
    $afterFirst = count(DB::getQueryLog());

    $second = $this->analytics->spending($range);
    $afterSecond = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($first->value)->toBe($second->value)
        ->and($afterFirst)->toBeGreaterThan(0)
        ->and($afterSecond)->toBe($afterFirst);
});

test('different periods and branches are cached apart', function () {
    $first = ExpenseCategory::factory()->create();
    $second = ExpenseCategory::factory()->create();

    Expense::factory()->for_($first)->of(1000)->on('2026-10-05')->create();
    Expense::factory()->for_($second)->of(2000)->on('2026-09-05')->create();

    expect($this->analytics->sum(DatePreset::ThisMonth->range()))->toBe('1000.00')
        ->and($this->analytics->sum(DatePreset::LastMonth->range()))->toBe('2000.00')
        ->and($this->analytics->sum(DatePreset::ThisMonth->range(), $first))->toBe('1000.00')
        ->and($this->analytics->sum(DatePreset::ThisMonth->range(), $second))->toBe('0.00');
});

test('recording an expense retires the cached figures', function () {
    $category = ExpenseCategory::factory()->create();
    $range = DatePreset::ThisMonth->range();

    expect($this->analytics->sum($range))->toBe('0.00');

    app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 2500,
        'spent_at' => '2026-10-05',
    ]);

    expect($this->analytics->sum($range))->toBe('2500.00');
});

test('editing and deleting an expense retire them too', function () {
    $category = ExpenseCategory::factory()->create();
    $range = DatePreset::ThisMonth->range();

    $expense = Expense::factory()->for_($category)->of(1000)->on('2026-10-05')->create();

    expect($this->analytics->sum($range))->toBe('1000.00');

    $expense->update(['amount' => 4000]);
    expect($this->analytics->sum($range))->toBe('4000.00');

    app(DeleteExpense::class)->handle($expense);
    expect($this->analytics->sum($range))->toBe('0.00');

    $expense->restore();
    expect($this->analytics->sum($range))->toBe('4000.00');
});

test('moving a category retires the cached figures as well', function () {
    $parent = ExpenseCategory::factory()->create();
    $child = ExpenseCategory::factory()->create();

    Expense::factory()->for_($child)->of(3000)->on('2026-10-05')->create();

    $range = DatePreset::ThisMonth->range();

    expect($this->analytics->sum($range, $parent))->toBe('0.00');

    app(MoveCategory::class)->handle($child, $parent);

    expect($this->analytics->sum($range, $parent->fresh()))->toBe('3000.00');
});

test('a cached figure belongs to one generation only', function () {
    $category = ExpenseCategory::factory()->create();
    Expense::factory()->for_($category)->of(1000)->on('2026-10-05')->create();

    $range = DatePreset::ThisMonth->range();
    $generation = AnalyticsCache::version();

    $this->analytics->sum($range);

    AnalyticsCache::bump();

    expect(AnalyticsCache::version())->toBeGreaterThan($generation);

    DB::enableQueryLog();
    $this->analytics->sum($range);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // The earlier answer belonged to the generation before; this one is
    // worked out again.
    expect($queries)->toBeGreaterThan(0);
});
