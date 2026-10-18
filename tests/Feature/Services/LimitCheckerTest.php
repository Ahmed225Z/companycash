<?php

use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Exceptions\LimitException;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\LimitChecker;
use App\Support\Settings;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 10:00:00');
    $this->limits = app(LimitChecker::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

function limited(?float $min, ?float $max, LimitPeriod $period = LimitPeriod::Monthly): ExpenseCategory
{
    return ExpenseCategory::factory()
        ->named('الكهرباء', 'Electricity')
        ->withLimits($min, $max, $period)
        ->create();
}

test('spending inside the limit is normal', function () {
    $category = limited(null, 10000);
    Expense::factory()->for_($category)->of(4000)->on('2026-10-05')->create();

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::Normal)
        ->and($report->spent)->toBe('4000.00')
        ->and($report->remaining)->toBe('6000.00')
        ->and($report->overAmount)->toBe('0.00')
        ->and($report->percentUsed)->toBe(40.0)
        ->and($report->needsAttention())->toBeFalse();
});

test('crossing the threshold raises the early warning', function () {
    $category = limited(null, 10000);
    Expense::factory()->for_($category)->of(8500)->on('2026-10-05')->create();

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::NearMax)
        ->and($report->percentUsed)->toBe(85.0)
        ->and($report->remaining)->toBe('1500.00')
        ->and($report->overAmount)->toBe('0.00')
        ->and($report->tone())->toBe('warning');
});

test('passing the limit reports the overspend to the piastre', function () {
    $category = limited(null, 10000);
    Expense::factory()->for_($category)->of(12500.75)->on('2026-10-05')->create();

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::Exceeded)
        ->and($report->spent)->toBe('12500.75')
        ->and($report->max)->toBe('10000.00')
        ->and($report->overAmount)->toBe('2500.75')
        ->and($report->remaining)->toBe('0.00')
        ->and($report->percentUsed)->toBe(125.01)
        ->and($report->tone())->toBe('danger');
});

test('spending below the floor is reported as a shortfall', function () {
    $category = limited(5000, 20000);
    Expense::factory()->for_($category)->of(2000)->on('2026-10-05')->create();

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::UnderMin)
        ->and($report->shortfall)->toBe('3000.00')
        ->and($report->overAmount)->toBe('0.00')
        ->and($report->tone())->toBe('info');
});

test('a category with no limits is simply normal', function () {
    $category = limited(null, null);
    Expense::factory()->for_($category)->of(999999)->on('2026-10-05')->create();

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::Normal)
        ->and($report->hasLimits())->toBeFalse()
        ->and($report->remaining)->toBeNull()
        ->and($report->percentUsed)->toBe(0.0);
});

test('going over the limit never stops the expense being saved', function () {
    $category = limited(null, 1000);

    $first = Expense::factory()->for_($category)->of(1200)->on('2026-10-05')->create();

    expect($first->exists)->toBeTrue()
        ->and($this->limits->check($category)->overAmount)->toBe('200.00');

    // And the next one goes in just as easily, with the warning keeping up.
    $second = Expense::factory()->for_($category)->of(300)->on('2026-10-06')->create();

    expect($second->exists)->toBeTrue()
        ->and(Expense::query()->count())->toBe(2);

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::Exceeded)
        ->and($report->spent)->toBe('1500.00')
        ->and($report->overAmount)->toBe('500.00')
        ->and($report->percentUsed)->toBe(150.0);
});

test('a limit on a parent counts the whole branch', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->withLimits(null, 20000)->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $hossam = ExpenseCategory::factory()->named('حسام', 'Hossam')->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->of(14000)->on('2026-10-05')->create();
    Expense::factory()->for_($hossam)->of(9000)->on('2026-10-07')->create();

    $report = $this->limits->check($advances);

    expect($report->includesChildren)->toBeTrue()
        ->and($report->spent)->toBe('23000.00')
        ->and($report->status)->toBe(LimitStatus::Exceeded)
        ->and($report->overAmount)->toBe('3000.00');
});

test('a parent can be told to watch only its own spending', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')
        ->withLimits(null, 20000)
        ->create(['limit_includes_children' => false]);
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->of(50000)->on('2026-10-05')->create();
    Expense::factory()->for_($advances)->of(1000)->on('2026-10-06')->create();

    $report = $this->limits->check($advances);

    expect($report->includesChildren)->toBeFalse()
        ->and($report->spent)->toBe('1000.00')
        ->and($report->status)->toBe(LimitStatus::Normal);
});

test('only spending inside the period counts', function () {
    $category = limited(null, 10000);

    Expense::factory()->for_($category)->of(9000)->on('2026-09-30')->create();
    Expense::factory()->for_($category)->of(3000)->on('2026-10-02')->create();
    Expense::factory()->for_($category)->of(8000)->on('2026-11-01')->create();

    expect($this->limits->check($category)->spent)->toBe('3000.00');
});

test('a daily limit looks at one day', function () {
    $category = limited(null, 500, LimitPeriod::Daily);

    Expense::factory()->for_($category)->of(400)->on('2026-10-17')->create();
    Expense::factory()->for_($category)->of(650)->on('2026-10-18')->create();

    $report = $this->limits->check($category);

    expect($report->spent)->toBe('650.00')
        ->and($report->status)->toBe(LimitStatus::Exceeded)
        ->and($report->periodStart->toDateString())->toBe('2026-10-18')
        ->and($report->periodEnd->toDateString())->toBe('2026-10-18');
});

test('the week runs from Saturday to Friday', function () {
    $category = limited(null, 5000, LimitPeriod::Weekly);

    $report = $this->limits->check($category);

    expect($report->periodStart->dayOfWeek)->toBe(Carbon::SATURDAY)
        ->and($report->periodEnd->dayOfWeek)->toBe(Carbon::FRIDAY)
        ->and($report->periodStart->diffInDays($report->periodEnd))->toBe(6.0)
        ->and($report->periodStart->lte(today()))->toBeTrue()
        ->and($report->periodEnd->gte(today()))->toBeTrue();
});

test('a yearly limit follows the fiscal year, not January', function () {
    Settings::set('fiscal_year_start_month', 7);

    $category = limited(null, 100000, LimitPeriod::Yearly);

    $report = $this->limits->check($category, '2026-03-15');

    expect($report->periodStart->toDateString())->toBe('2025-07-01')
        ->and($report->periodEnd->toDateString())->toBe('2026-06-30');
});

test('the early warning threshold comes from the settings', function () {
    $category = limited(null, 10000);
    Expense::factory()->for_($category)->of(5500)->on('2026-10-05')->create();

    expect($this->limits->check($category)->status)->toBe(LimitStatus::Normal);

    Settings::set('warn_threshold_percent', 50);

    expect($this->limits->check($category)->status)->toBe(LimitStatus::NearMax);
});

test('an override in force replaces the ceiling', function () {
    $category = limited(null, 10000);
    Expense::factory()->for_($category)->of(14000)->on('2026-10-05')->create();

    expect($this->limits->check($category)->status)->toBe(LimitStatus::Exceeded);

    CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-10-01', '2026-10-31')
        ->withLimits(null, 18000)
        ->create(['reason' => 'حملة تسويقية']);

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::Normal)
        ->and($report->max)->toBe('18000.00')
        ->and($report->fromOverride)->toBeTrue()
        ->and($report->remaining)->toBe('4000.00');
});

test('an override outside the day being checked is ignored', function () {
    $category = limited(null, 10000);
    Expense::factory()->for_($category)->of(14000)->on('2026-10-05')->create();

    CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-07-01', '2026-09-30')
        ->withLimits(null, 18000)
        ->create();

    $report = $this->limits->check($category);

    expect($report->status)->toBe(LimitStatus::Exceeded)
        ->and($report->max)->toBe('10000.00')
        ->and($report->fromOverride)->toBeFalse();
});

test('an override only replaces the figures it carries', function () {
    $category = limited(5000, 10000);
    Expense::factory()->for_($category)->of(3000)->on('2026-10-05')->create();

    CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-10-01', '2026-10-31')
        ->withLimits(null, 40000)
        ->create();

    $report = $this->limits->check($category);

    expect($report->max)->toBe('40000.00')
        ->and($report->min)->toBe('5000.00')
        ->and($report->status)->toBe(LimitStatus::UnderMin);
});

test('an overlapping override is refused', function () {
    $category = limited(null, 10000);

    CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-07-01', '2026-09-30')
        ->create();

    $this->limits->ensureOverrideFits($category, '2026-09-15', '2026-11-30');
})->throws(LimitException::class);

test('a non-overlapping override is accepted, and an edit may ignore itself', function () {
    $category = limited(null, 10000);

    $existing = CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-07-01', '2026-09-30')
        ->create();

    $this->limits->ensureOverrideFits($category, '2026-10-01', '2026-12-31');
    $this->limits->ensureOverrideFits($category, '2026-07-01', '2026-09-30', ignoreId: $existing->id);

    expect(true)->toBeTrue();
});

test('a backwards period and an upside-down pair of limits are refused', function () {
    $category = limited(null, 10000);

    expect(fn () => $this->limits->ensureOverrideFits($category, '2026-10-31', '2026-10-01'))
        ->toThrow(LimitException::class);

    expect(fn () => $this->limits->ensureOverrideFits($category, '2026-10-01', '2026-10-31', min: 9000, max: 500))
        ->toThrow(LimitException::class);
});

test('every watched category is reported at once', function () {
    $over = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 1000)->create();
    $near = ExpenseCategory::factory()->named('المواصلات', 'Transport')->withLimits(null, 1000)->create();
    $short = ExpenseCategory::factory()->named('الصيانة', 'Maintenance')->withLimits(900, 5000)->create();
    $unwatched = ExpenseCategory::factory()->named('متنوع', 'Miscellaneous')->create();

    Expense::factory()->for_($over)->of(1500)->on('2026-10-05')->create();
    Expense::factory()->for_($near)->of(900)->on('2026-10-05')->create();
    Expense::factory()->for_($short)->of(100)->on('2026-10-05')->create();
    Expense::factory()->for_($unwatched)->of(80000)->on('2026-10-05')->create();

    $reports = $this->limits->checkAll();

    expect($reports)->toHaveCount(3)
        ->and($reports->has($unwatched->id))->toBeFalse()
        ->and($reports[$over->id]->status)->toBe(LimitStatus::Exceeded)
        ->and($reports[$over->id]->overAmount)->toBe('500.00')
        ->and($reports[$near->id]->status)->toBe(LimitStatus::NearMax)
        ->and($reports[$short->id]->status)->toBe(LimitStatus::UnderMin);
});

test('the batch report agrees with the single one, period by period', function () {
    $monthly = limited(null, 1000, LimitPeriod::Monthly);
    $daily = ExpenseCategory::factory()->named('المواصلات', 'Transport')
        ->withLimits(null, 300, LimitPeriod::Daily)->create();

    Expense::factory()->for_($monthly)->of(1200)->on('2026-10-02')->create();
    Expense::factory()->for_($daily)->of(250)->on('2026-10-18')->create();
    Expense::factory()->for_($daily)->of(900)->on('2026-10-02')->create();

    $reports = $this->limits->checkAll();

    foreach ([$monthly, $daily] as $category) {
        $single = $this->limits->check($category);

        expect($reports[$category->id]->toArray())->toBe($single->toArray());
    }

    // The daily category only sees today, not the earlier spike.
    expect($reports[$daily->id]->spent)->toBe('250.00');
});

test('a category with no limits of its own still reports while an override gives it some', function () {
    $category = ExpenseCategory::factory()->named('الضيافة', 'Hospitality')->create();

    Expense::factory()->for_($category)->of(4000)->on('2026-10-05')->create();

    CategoryLimitOverride::factory()
        ->for_($category)
        ->covering('2026-10-01', '2026-10-31')
        ->withLimits(null, 2500)
        ->create();

    $reports = $this->limits->checkAll();

    expect($reports)->toHaveCount(1)
        ->and($reports[$category->id]->status)->toBe(LimitStatus::Exceeded)
        ->and($reports[$category->id]->overAmount)->toBe('1500.00')
        ->and($reports[$category->id]->fromOverride)->toBeTrue();
});
