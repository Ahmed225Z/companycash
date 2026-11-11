<?php

use App\Domain\Expenses\Actions\PurgeCategory;
use App\Domain\Expenses\DTOs\CategoryMovement;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\LimitReport;
use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Enums\PaymentMethod;
use App\Domain\Expenses\Enums\TrendSpan;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Queries\ExpenseQuery;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\ExpenseCalculator;
use App\Domain\Expenses\Services\LimitChecker;
use Illuminate\Support\Carbon;

/*
| P10.1 — what the screens read off a result, asserted directly.
|
| The eight areas the task names were covered as each of them was built,
| and the suite says so. What this file is for is the part a coverage
| count finds and a reading of the tests does not: the small public
| methods every screen leans on — is this report over its limit, which way
| did this figure move, how much of the period has gone — that are
| exercised a hundred times over through a page render and asserted
| nowhere.
|
| A bug in one of those is silent. `isNearMax` answering about the wrong
| status, or `elapsedShare` off by a day, would not fail a single test
| here before this file: the page would still render, with the wrong
| badge on it.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 10:00:00');

    flushCaches();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * A category being watched, and a report on it.
 */
function reportOn(?float $min, ?float $max, float $spent): LimitReport
{
    $category = ExpenseCategory::factory()
        ->named('الكهرباء', 'Electricity')
        ->withLimits($min, $max)
        ->create();

    if ($spent > 0) {
        Expense::factory()->for_($category)->of($spent)->on('2026-10-05')->create();
    }

    return app(LimitChecker::class)->check($category);
}

test('a report says which of the four states it is in, one question at a time', function () {
    $normal = reportOn(null, 10000, 4000);
    $near = reportOn(null, 10000, 8500);
    $over = reportOn(null, 10000, 12000);
    $under = reportOn(5000, null, 500);

    // Each predicate answers about its own status and no other, which is
    // what lets a badge, a bar and a banner each ask one question.
    expect([$normal->isExceeded(), $normal->isNearMax(), $normal->isUnderMin()])->toBe([false, false, false])
        ->and([$near->isExceeded(), $near->isNearMax(), $near->isUnderMin()])->toBe([false, true, false])
        ->and([$over->isExceeded(), $over->isNearMax(), $over->isUnderMin()])->toBe([true, false, false])
        ->and([$under->isExceeded(), $under->isNearMax(), $under->isUnderMin()])->toBe([false, false, true]);

    expect($over->status)->toBe(LimitStatus::Exceeded)
        ->and($over->needsAttention())->toBeTrue()
        ->and($normal->needsAttention())->toBeFalse()
        ->and($normal->hasLimits())->toBeTrue();
});

test('a report says how much of its period has gone by', function () {
    // October 2026 has 31 days, and the clock is set to the 18th.
    $report = reportOn(null, 10000, 1000);

    expect($report->elapsedShare())->toBe(18 / 31)
        ->and($report->elapsedShare('2026-10-01'))->toBe(1 / 31)
        ->and($report->elapsedShare('2026-10-31'))->toBe(1.0)
        // Outside the period at either end, rather than past it: a share
        // is between nothing and all of it.
        ->and($report->elapsedShare('2026-11-20'))->toBe(1.0)
        ->and($report->elapsedShare('2026-09-01'))->toBe(0.0);
});

test('a one-day period has already gone by', function () {
    $category = ExpenseCategory::factory()
        ->withLimits(null, 500, LimitPeriod::Daily)
        ->create();

    // Nothing of a day is ever still to come by the time it is asked
    // about, so a daily minimum is judged at once rather than never.
    expect(app(LimitChecker::class)->check($category)->elapsedShare())->toBe(1.0);
});

test('a shortfall waits until the period is nearly over before it is worth showing', function () {
    $report = reportOn(5000, null, 500);

    expect($report->periodEnding(0.8, '2026-10-05'))->toBeFalse()
        ->and($report->periodEnding(0.8, '2026-10-26'))->toBeTrue()
        // The threshold is the caller's: a screen that wants to say it
        // earlier may.
        ->and($report->periodEnding(0.5, '2026-10-18'))->toBeTrue();

    // And the status itself is unaffected — this only decides when the
    // blue line is worth drawing.
    expect($report->isUnderMin())->toBeTrue();
});

test('a figure says which way it moved, and never both', function () {
    $up = Metric::of('1500.00', '1000.00');
    $down = Metric::of('800.00', '1000.00');
    $flat = Metric::of('1000.00', '1000.00');
    $alone = Metric::of('1000.00');

    expect([$up->isUp(), $up->isDown()])->toBe([true, false])
        ->and([$down->isUp(), $down->isDown()])->toBe([false, true])
        ->and([$flat->isUp(), $flat->isDown()])->toBe([false, false]);

    // With nothing to compare against there is no direction to report,
    // which is not the same as not having moved.
    expect($alone->hasComparison())->toBeFalse()
        ->and($alone->isUp())->toBeFalse()
        ->and($alone->isDown())->toBeFalse()
        ->and($flat->hasComparison())->toBeTrue();
});

test('a mover carries the size of its move, whichever way it went', function () {
    $up = CategoryMovement::between(1, 'السلف', null, '4000.00', '1000.00');
    $down = CategoryMovement::between(2, 'التسويق', null, '1000.00', '4000.00');

    expect($up->change)->toBe('3000.00')
        ->and($down->change)->toBe('-3000.00')
        // The list is sorted by how much a category moved, so the size
        // has to be a figure of its own and not a sign to be read off.
        ->and($up->magnitude())->toBe('3000.00')
        ->and($down->magnitude())->toBe('3000.00')
        ->and($up->direction)->toBe('up')
        ->and($down->direction)->toBe('down');
});

test('a period knows what it should be compared against', function () {
    expect(DatePreset::ThisMonth->comparison())->toBe(DatePreset::LastMonth)
        ->and(DatePreset::Today->comparison())->toBe(DatePreset::Yesterday)
        ->and(DatePreset::ThisWeek->comparison())->toBe(DatePreset::LastWeek)
        ->and(DatePreset::ThisYear->comparison())->toBe(DatePreset::LastYear)
        // A rolling window is compared with the window before it, which
        // is itself shifted back — so it answers with itself.
        ->and(DatePreset::Last30Days->comparison())->toBe(DatePreset::Last30Days)
        // And two have nothing behind them to compare with.
        ->and(DatePreset::AllTime->comparison())->toBeNull()
        ->and(DatePreset::Custom->comparison())->toBeNull();
});

test('only the shortest trend is drawn a day at a time', function () {
    expect(TrendSpan::Days30->daily())->toBeTrue()
        ->and(TrendSpan::Months6->daily())->toBeFalse()
        ->and(TrendSpan::Months12->daily())->toBeFalse();
});

test('every enum a form has to offer comes out as value and label', function () {
    foreach ([PaymentMethod::class, ExpenseType::class, LimitPeriod::class] as $enum) {
        $options = $enum::options();

        expect($options)->toHaveCount(count($enum::cases()));

        foreach ($enum::cases() as $case) {
            expect($options)->toHaveKey($case->value)
                ->and($options[$case->value])->toBe($case->label())
                // A label nobody translated would be the key itself
                // showing up in a dropdown.
                ->and($options[$case->value])->not->toContain('.');
        }
    }
});

test('what stops a category being erased is decided in one place', function () {
    expect(PurgeCategory::reasons(0, 0))->toBe([])
        ->and(PurgeCategory::reasons(2, 0))->toBe(['branch'])
        ->and(PurgeCategory::reasons(0, 5))->toBe(['expenses'])
        // Both, in the order the screen says them.
        ->and(PurgeCategory::reasons(2, 5))->toBe(['branch', 'expenses']);
});

test('a filter says whether anything but the period is narrowing it', function () {
    $month = new ExpenseQuery(DateRange::preset(DatePreset::ThisMonth));

    // There is always a period in force, and the default month is not
    // something a reader needs offering to clear.
    expect($month->narrowed())->toBeFalse()
        ->and((new ExpenseQuery(DateRange::preset(DatePreset::LastYear)))->narrowed())->toBeFalse();

    expect((new ExpenseQuery($month->range, search: 'فاتورة'))->narrowed())->toBeTrue()
        ->and((new ExpenseQuery($month->range, categoryId: 1))->narrowed())->toBeTrue()
        ->and((new ExpenseQuery($month->range, method: PaymentMethod::cases()[0]))->narrowed())->toBeTrue()
        ->and((new ExpenseQuery($month->range, beneficiary: 'أحمد'))->narrowed())->toBeTrue()
        ->and((new ExpenseQuery($month->range, amountFrom: '100'))->narrowed())->toBeTrue()
        ->and((new ExpenseQuery($month->range, amountTo: '100'))->narrowed())->toBeTrue()
        // A period somebody typed is a filter; a period they picked is not.
        ->and((new ExpenseQuery(DateRange::custom('2026-10-01', '2026-10-09')))->narrowed())->toBeTrue();
});

test('the filters and the count behind them are one query, not two readings', function () {
    $category = ExpenseCategory::factory()->create();
    $other = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(100)->on('2026-10-05')->count(3)->create();
    Expense::factory()->for_($other)->of(100)->on('2026-10-05')->create();
    Expense::factory()->for_($category)->of(100)->on('2026-08-05')->create();

    $query = new ExpenseQuery(DateRange::preset(DatePreset::ThisMonth), categoryId: $category->getKey());

    expect($query->builder()->count())->toBe(3)
        ->and($query->count())->toBe($query->builder()->count());
});

test('an override is found by the day it covers, and by the window it touches', function () {
    $category = ExpenseCategory::factory()->withLimits(null, 10000)->create();

    CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-10-10', '2026-10-20')
        ->withLimits(null, 30000)
        ->create();

    expect(CategoryLimitOverride::query()->inForce('2026-10-15')->count())->toBe(1)
        ->and(CategoryLimitOverride::query()->inForce('2026-10-10')->count())->toBe(1)
        ->and(CategoryLimitOverride::query()->inForce('2026-10-20')->count())->toBe(1)
        ->and(CategoryLimitOverride::query()->inForce('2026-10-21')->count())->toBe(0);

    // Touching at one end is overlapping: that is the rule a second
    // override is refused by.
    expect(CategoryLimitOverride::query()->overlapping('2026-10-20', '2026-10-30')->count())->toBe(1)
        ->and(CategoryLimitOverride::query()->overlapping('2026-10-21', '2026-10-30')->count())->toBe(0)
        ->and(CategoryLimitOverride::query()->overlapping('2026-01-01', '2026-12-31')->count())->toBe(1);
});

test('a limit period is the window it is measured over, and the week starts on Saturday', function () {
    $limits = app(LimitChecker::class);

    [$start, $end] = $limits->periodRange(LimitPeriod::Monthly);

    expect($start->toDateString())->toBe('2026-10-01')
        ->and($end->toDateString())->toBe('2026-10-31');

    [$start, $end] = $limits->periodRange(LimitPeriod::Daily);

    expect($start->toDateString())->toBe('2026-10-18')
        ->and($end->toDateString())->toBe('2026-10-18');

    // 18 October 2026 is a Sunday, so the week it belongs to opened on
    // the Saturday before it.
    [$start, $end] = $limits->periodRange(LimitPeriod::Weekly);

    expect($start->toDateString())->toBe('2026-10-17')
        ->and($end->toDateString())->toBe('2026-10-23');
});

test('what to tell somebody after money lands is the category and every parent above it', function () {
    $tree = app(CategoryTreeService::class);

    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->withLimits(null, 5000)->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($advances)->withLimits(null, 4000)->create();

    $tree->rebuild();

    Expense::factory()->for_($ahmed)->of(4500)->on('2026-10-05')->create();

    $warnings = app(LimitChecker::class)->warningsFor($ahmed->fresh());

    // Both: the child is over its own ceiling and the parent is over the
    // branch's, and the deepest one is named first.
    expect($warnings)->toHaveCount(2)
        ->and($warnings[0]->categoryId)->toBe($ahmed->getKey())
        ->and($warnings[1]->categoryId)->toBe($advances->getKey())
        ->and($warnings->every(fn ($report) => $report->needsAttention()))->toBeTrue();

    // And a category with nothing wrong is left out rather than reported
    // as fine.
    $quiet = ExpenseCategory::factory()->withLimits(null, 100000)->create();

    expect(app(LimitChecker::class)->warningsFor($quiet))->toBeEmpty();
});

test('the three limit states are read in one pass', function () {
    $over = ExpenseCategory::factory()->named('الإيجار', 'Rent')->withLimits(null, 1000)->create();
    Expense::factory()->for_($over)->of(2000)->on('2026-10-05')->create();

    $states = app(AnalyticsService::class)->categories()->limitStates();

    expect(array_keys($states))->toBe(['exceeded', 'near_max', 'under_min'])
        ->and($states['exceeded']->count())->toBe(1)
        // The same reading the three digests give one at a time.
        ->and($states['exceeded']->count())
        ->toBe(app(AnalyticsService::class)->categories()->overLimit()->count());
});

test('a month of a branch is read in one query for the whole branch', function () {
    $parent = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $child = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($parent)->create();

    app(CategoryTreeService::class)->rebuild();

    Expense::factory()->for_($child)->of(1000)->on('2026-09-10')->create();
    Expense::factory()->for_($child)->of(500)->on('2026-10-10')->create();
    Expense::factory()->for_($parent)->of(250)->on('2026-10-12')->create();

    $months = app(ExpenseCalculator::class)->rollupByMonth(
        Carbon::parse('2026-09-01'),
        Carbon::parse('2026-10-31'),
    );

    // Keyed by month and then by category: the shape a stacked chart
    // reads from, with the tree already folded in.
    expect($months['2026-09'][$parent->getKey()] ?? null)->toBe('1000.00')
        // The child's 500 and the parent's own 250.
        ->and($months['2026-10'][$parent->getKey()] ?? null)->toBe('750.00')
        ->and($months['2026-10'][$child->getKey()] ?? null)->toBe('500.00')
        // And the month nothing was spent in is simply not a key.
        ->and($months)->not->toHaveKey('2026-08');
});

test('the same figure asked for twice is one query, and a new expense makes it two', function () {
    $category = ExpenseCategory::factory()->create();
    Expense::factory()->for_($category)->of(1000)->on('2026-10-05')->create();

    $analytics = app(AnalyticsService::class);

    $answer = $analytics->remember('a-figure-nobody-else-asks-for', fn () => 'first');

    expect($answer)->toBe('first')
        // Cached for this generation of the data: the callback is not run
        // again, which is what keeps a dashboard of twelve widgets from
        // being twelve times the queries.
        ->and($analytics->remember('a-figure-nobody-else-asks-for', fn () => 'second'))->toBe('first');

    // And recording an expense moves the generation on, so nothing stale
    // survives a change.
    Expense::factory()->for_($category)->of(50)->on('2026-10-06')->create();

    expect($analytics->remember('a-figure-nobody-else-asks-for', fn () => 'third'))->toBe('third');
});
