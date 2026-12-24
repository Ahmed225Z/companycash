<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\HeatmapDay;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Treasury\Models\Account;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 09:30:00');

    $this->patterns = app(AnalyticsService::class)->patterns();
    $this->category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
    $this->month = DatePreset::ThisMonth->range();
});

afterEach(function () {
    Carbon::setTestNow();
});

function paid(float $amount, string $on, ?string $account = null): Expense
{
    return Expense::factory()
        ->for_(test()->category)
        ->of($amount)
        ->on($on)
        ->create($account === null ? [] : [
            'account_id' => Account::query()->where('slug', $account)->value('id'),
        ]);
}

test('the heaviest day of the period is named', function () {
    paid(400, '2026-10-02');
    paid(1500, '2026-10-09');
    paid(600, '2026-10-09');
    paid(900, '2026-10-15');

    $peak = $this->patterns->peakDay($this->month);

    expect($peak->exists())->toBeTrue()
        ->and($peak->date)->toBe('2026-10-09')
        ->and($peak->value)->toBe('2100.00')
        ->and($peak->count)->toBe(2);
});

test('a period with no spending has no peak day', function () {
    $peak = $this->patterns->peakDay($this->month);

    expect($peak->exists())->toBeFalse()
        ->and($peak->value)->toBe('0.00')
        ->and($peak->date)->toBeNull();
});

test('spending is split across the days of the week, Saturday first', function () {
    // 2026-10-17 is a Saturday; the week runs from there.
    $saturday = Carbon::parse('2026-10-17');

    paid(1000, $saturday->toDateString());
    paid(250, $saturday->copy()->addDay()->toDateString());
    paid(750, $saturday->copy()->addDay()->toDateString());

    $weekdays = $this->patterns->weekdays($this->month);

    expect($weekdays->slices)->toHaveCount(7)
        ->and($weekdays->total)->toBe('2000.00');

    $saturdaySlice = $weekdays->slices->firstWhere('key', '0');
    $sundaySlice = $weekdays->slices->firstWhere('key', '1');

    expect($saturdaySlice->value)->toBe('1000.00')
        ->and($saturdaySlice->count)->toBe(1)
        ->and($saturdaySlice->share)->toBe(50.0)
        ->and($sundaySlice->value)->toBe('1000.00')
        ->and($sundaySlice->count)->toBe(2);
});

test('the heatmap has a square for every day, shaded against the busiest', function () {
    paid(1000, '2026-10-05');
    paid(250, '2026-10-06');

    $squares = $this->patterns->heatmap(DateRange::custom('2026-10-01', '2026-10-07'));

    expect($squares)->toHaveCount(7);

    $busiest = $squares->firstWhere('date', '2026-10-05');
    $quarter = $squares->firstWhere('date', '2026-10-06');
    $empty = $squares->firstWhere('date', '2026-10-07');

    expect($busiest->intensity)->toBe(1.0)
        ->and($busiest->value)->toBe('1000.00')
        ->and($quarter->intensity)->toBe(0.25)
        ->and($empty->intensity)->toBe(0.0)
        ->and($empty->count)->toBe(0);
});

test('each heatmap square knows which row of the week it sits on', function () {
    $squares = $this->patterns->heatmap(DateRange::custom('2026-10-17', '2026-10-23'));

    // 2026-10-17 is a Saturday, so the week starts at row zero.
    expect($squares->first()->weekday)->toBe(0)
        ->and($squares->map(fn (HeatmapDay $day) => $day->weekday)->all())->toBe([0, 1, 2, 3, 4, 5, 6]);
});

test('the month builds up day by day', function () {
    paid(300, '2026-10-01');
    paid(200, '2026-10-03');
    paid(500, '2026-10-05');

    $series = $this->patterns->cumulative(DateRange::custom('2026-10-01', '2026-10-05'));

    expect($series->values())->toBe(['300.00', '300.00', '500.00', '500.00', '1000.00']);
});

test('this month can be laid over last month', function () {
    paid(600, '2026-10-02');
    paid(400, '2026-09-02');

    $comparison = $this->patterns->cumulativeComparison();

    expect($comparison['current']->points)->toHaveCount(31)
        ->and($comparison['previous']->points)->toHaveCount(30)
        ->and($comparison['current']->lastPoint()->value)->toBe('600.00')
        ->and($comparison['previous']->lastPoint()->value)->toBe('400.00');
});

test('every category gets a short run of months for its sparkline', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->of(1000)->on('2026-08-10')->create();
    Expense::factory()->for_($ahmed)->of(2000)->on('2026-10-10')->create();

    $trends = $this->patterns->trends(6);

    expect($trends[$ahmed->id]->points)->toHaveCount(6)
        ->and($trends[$ahmed->id]->values())->toBe(['0.00', '0.00', '0.00', '1000.00', '0.00', '2000.00'])
        // The parent's sparkline carries what its children spent.
        ->and($trends[$advances->id]->values())->toBe($trends[$ahmed->id]->values())
        ->and($trends[$this->category->id]->total)->toBe('0.00');
});

test('sparklines can be limited to the top level', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();

    $trends = $this->patterns->trends(3, depth: 0);

    expect($trends->keys()->all())->toContain($advances->id)
        ->and($trends->keys()->all())->not->toContain($ahmed->id)
        ->and($trends->first()->points)->toHaveCount(3);
});

test('spending is split by the account it left from', function () {
    $bank = Account::query()->where('slug', 'bank')->firstOrFail();
    $card = Account::query()->where('slug', 'card')->firstOrFail();

    paid(4000, '2026-10-02', 'bank');
    paid(3500, '2026-10-03', 'card');
    paid(2500, '2026-10-04', 'card');

    $breakdown = $this->patterns->accounts($this->month);

    expect($breakdown->total)->toBe('10000.00')
        ->and($breakdown->slices->first()->key)->toBe((string) $card->getKey())
        ->and($breakdown->slices->first()->label)->toBe($card->name)
        ->and($breakdown->slices->first()->value)->toBe('6000.00')
        ->and($breakdown->slices->first()->count)->toBe(2)
        ->and($breakdown->slices->first()->share)->toBe(60.0)
        ->and($breakdown->slices->last()->key)->toBe((string) $bank->getKey());
});

test('an expense that named no account is read against the default one', function () {
    /*
    | There is no "unrecorded" row any more, and that is the point of
    | P12.5: the column is NOT NULL and CreateExpense fills in the default
    | account, so every figure in this breakdown belongs to a place the
    | money actually was (D-077).
    */
    $cash = Account::query()->where('is_default', true)->firstOrFail();

    paid(1000, '2026-10-02', 'cash');
    paid(4000, '2026-10-03', null);

    $breakdown = $this->patterns->accounts($this->month);

    expect($breakdown->total)->toBe('5000.00')
        ->and($breakdown->slices)->toHaveCount(1)
        ->and($breakdown->slices->first()->key)->toBe((string) $cash->getKey())
        ->and($breakdown->slices->first()->value)->toBe('5000.00');
});

test('spending is split by the kind of category it came from', function () {
    $fixed = ExpenseCategory::factory()->named('الإيجار', 'Rent')->ofType(ExpenseType::Fixed)->create();
    $advance = ExpenseCategory::factory()->named('السلف', 'Advances')->ofType(ExpenseType::Advance)->create();

    Expense::factory()->for_($fixed)->of(45000)->on('2026-10-01')->create();
    Expense::factory()->for_($advance)->of(5000)->on('2026-10-02')->create();

    $breakdown = $this->patterns->categoryTypes($this->month);

    expect($breakdown->slices->pluck('key')->all())->toBe(['fixed', 'advance'])
        ->and($breakdown->slices->first()->value)->toBe('45000.00')
        ->and($breakdown->slices->first()->share)->toBe(90.0);
});

test('the recurring bill for a year is worked out from what has been paid', function () {
    $subscriptions = ExpenseCategory::factory()->named('الاشتراكات', 'Subscriptions')
        ->ofType(ExpenseType::Subscription)->create();
    $claude = ExpenseCategory::factory()->named('اشتراك Claude', 'Claude')
        ->ofType(ExpenseType::Subscription)->childOf($subscriptions)->create();
    $figma = ExpenseCategory::factory()->named('اشتراك Figma', 'Figma')
        ->ofType(ExpenseType::Subscription)->childOf($subscriptions)->create();

    // Six months of payments, so the monthly average is the payment itself.
    foreach (range(5, 0) as $monthsAgo) {
        $month = Carbon::parse('2026-10-01')->subMonthsNoOverflow($monthsAgo);

        Expense::factory()->for_($claude)->of(3400)->on($month->copy()->setDay(5))->create();
        Expense::factory()->for_($figma)->of(1800)->on($month->copy()->setDay(5))->create();
    }

    $digest = $this->patterns->subscriptions(6);

    expect($digest->count())->toBe(2)
        ->and($digest->rows->first()->name)->toBe('اشتراك Claude')
        ->and($digest->rows->first()->monthlyAverage)->toBe('3400.00')
        ->and($digest->rows->first()->projectedAnnual)->toBe('40800.00')
        ->and($digest->rows->first()->payments)->toBe(6)
        ->and($digest->rows->first()->lastPaidAt)->toBe('2026-10-05')
        ->and($digest->monthlyTotal)->toBe('5200.00')
        ->and($digest->projectedAnnual)->toBe('62400.00');

    // The parent is left out: its children already account for the money.
    expect($digest->rows->pluck('categoryId')->all())->not->toContain($subscriptions->id);
});

test('a subscription that has not been paid is left out', function () {
    ExpenseCategory::factory()->named('اشتراك قديم', 'Retired tool')
        ->ofType(ExpenseType::Subscription)->create();

    expect($this->patterns->subscriptions()->isEmpty())->toBeTrue();
});
