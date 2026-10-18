<?php

use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 09:30:00');

    $this->categories = app(AnalyticsService::class)->categories();
    $this->range = DatePreset::ThisMonth->range();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Advances split across two people, plus two flat categories.
 */
function spendingTree(): array
{
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create(['color' => '#EF4444']);
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $hossam = ExpenseCategory::factory()->named('حسام', 'Hossam')->childOf($advances)->create();
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $water = ExpenseCategory::factory()->named('المياه', 'Water')->create();

    Expense::factory()->for_($ahmed)->of(3000)->on('2026-10-05')->paidTo('أحمد أشرف')->create();
    Expense::factory()->for_($ahmed)->of(1000)->on('2026-10-12')->paidTo('أحمد أشرف')->create();
    Expense::factory()->for_($hossam)->of(2000)->on('2026-10-07')->paidTo('حسام')->create();
    Expense::factory()->for_($rent)->of(4000)->on('2026-10-01')->create();
    Expense::factory()->for_($water)->of(1000)->on('2026-10-03')->create();

    return compact('advances', 'ahmed', 'hossam', 'rent', 'water');
}

test('every category is listed with its total, share and payment count', function () {
    ['advances' => $advances, 'ahmed' => $ahmed, 'water' => $water] = spendingTree();

    $totals = $this->categories->totals($this->range)->keyBy('categoryId');

    // 11,000 spent in all; advances carries 6,000 of it through its children.
    expect($totals[$advances->id]->value)->toBe('6000.00')
        ->and($totals[$advances->id]->share)->toBe(54.55)
        ->and($totals[$advances->id]->count)->toBe(3)
        ->and($totals[$advances->id]->color)->toBe('#EF4444')
        ->and($totals[$ahmed->id]->value)->toBe('4000.00')
        ->and($totals[$ahmed->id]->count)->toBe(2)
        ->and($totals[$water->id]->value)->toBe('1000.00');
});

test('totals can be read without the children folded in', function () {
    ['advances' => $advances, 'ahmed' => $ahmed] = spendingTree();

    $own = $this->categories->totals($this->range, rollup: false)->keyBy('categoryId');

    expect($own[$advances->id]->value)->toBe('0.00')
        ->and($own[$advances->id]->count)->toBe(0)
        ->and($own[$ahmed->id]->value)->toBe('4000.00');
});

test('the top list stays at the top level so no money is counted twice', function () {
    spendingTree();

    $top = $this->categories->top($this->range, 5);

    expect($top->pluck('name')->all())->toBe(['السلف', 'الإيجار', 'المياه'])
        ->and($top->pluck('value')->all())->toBe(['6000.00', '4000.00', '1000.00'])
        ->and($top->every(fn (CategoryTotal $total) => $total->depth === 0))->toBeTrue();
});

test('the top list can be asked for a single level deeper', function () {
    spendingTree();

    $top = $this->categories->top($this->range, 3, depth: 1);

    expect($top->pluck('name')->all())->toBe(['أحمد أشرف', 'حسام']);
});

test('the bottom list leaves out what took nothing', function () {
    spendingTree();
    ExpenseCategory::factory()->named('بند خامل', 'Dormant')->create();

    $bottom = $this->categories->bottom($this->range, 5);

    expect($bottom->pluck('name')->all())->toBe(['المياه', 'الإيجار', 'السلف'])
        ->and($bottom->pluck('name')->all())->not->toContain('بند خامل');
});

test('the distribution adds up to the whole', function () {
    spendingTree();

    $distribution = $this->categories->distribution($this->range);

    expect($distribution)->toHaveCount(3)
        ->and(round($distribution->sum(fn (CategoryTotal $total) => $total->share), 2))->toBe(100.0);
});

test('the movers show what rose and what fell, biggest first', function () {
    ['rent' => $rent, 'water' => $water] = spendingTree();
    $marketing = ExpenseCategory::factory()->named('التسويق', 'Marketing')->create();

    // Last month, for contrast.
    Expense::factory()->for_($rent)->of(1000)->on('2026-09-01')->create();
    Expense::factory()->for_($water)->of(5000)->on('2026-09-03')->create();
    Expense::factory()->for_($marketing)->of(800)->on('2026-09-10')->create();

    $movers = $this->categories->movers($this->range, 5);

    // Advances went from nothing to 6,000, which is the biggest move of all.
    expect($movers->up->pluck('name')->all())->toBe(['السلف', 'الإيجار'])
        ->and($movers->up->first()->change)->toBe('6000.00')
        ->and($movers->up->first()->changePercent)->toBeNull()
        ->and($movers->up->last()->change)->toBe('3000.00')
        ->and($movers->up->last()->changePercent)->toBe(300.0)
        ->and($movers->down->first()->name)->toBe('المياه')
        ->and($movers->down->first()->change)->toBe('-4000.00')
        ->and($movers->down->pluck('name')->all())->toContain('التسويق');
});

test('a category that did not move is left out of the movers', function () {
    $steady = ExpenseCategory::factory()->named('ثابت', 'Steady')->create();

    Expense::factory()->for_($steady)->of(1000)->on('2026-09-10')->create();
    Expense::factory()->for_($steady)->of(1000)->on('2026-10-10')->create();

    $movers = $this->categories->movers($this->range);

    expect($movers->isEmpty())->toBeTrue();
});

test('a period with nothing before it has no movers', function () {
    spendingTree();

    expect($this->categories->movers(DatePreset::AllTime->range())->isEmpty())->toBeTrue();
});

test('the categories over their limit are listed with the total overspend', function () {
    $electricity = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 1000)->create();
    $water = ExpenseCategory::factory()->named('المياه', 'Water')->withLimits(null, 500)->create();
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->withLimits(null, 50000)->create();

    Expense::factory()->for_($electricity)->of(3000)->on('2026-10-05')->create();
    Expense::factory()->for_($water)->of(700)->on('2026-10-05')->create();
    Expense::factory()->for_($rent)->of(10000)->on('2026-10-05')->create();

    $digest = $this->categories->overLimit();

    expect($digest->count())->toBe(2)
        ->and($digest->total)->toBe('2200.00')
        // Worst overspend first.
        ->and($digest->rows->first()->name)->toBe('الكهرباء')
        ->and($digest->rows->first()->report->overAmount)->toBe('2000.00')
        ->and($digest->rows->last()->report->overAmount)->toBe('200.00');
});

test('the categories closing in on a limit and those under their floor are listed too', function () {
    $near = ExpenseCategory::factory()->named('المواصلات', 'Transport')->withLimits(null, 1000)->create();
    $short = ExpenseCategory::factory()->named('الصيانة', 'Maintenance')->withLimits(5000, 20000)->create();

    Expense::factory()->for_($near)->of(900)->on('2026-10-05')->create();
    Expense::factory()->for_($short)->of(1000)->on('2026-10-05')->create();

    expect($this->categories->nearLimit()->count())->toBe(1)
        ->and($this->categories->nearLimit()->rows->first()->name)->toBe('المواصلات')
        ->and($this->categories->underMinimum()->count())->toBe(1)
        ->and($this->categories->underMinimum()->total)->toBe('4000.00');
});

test('nothing over the limit is an empty digest, not a missing one', function () {
    ExpenseCategory::factory()->withLimits(null, 100000)->create();

    $digest = $this->categories->overLimit();

    expect($digest->isEmpty())->toBeTrue()
        ->and($digest->count())->toBe(0)
        ->and($digest->total)->toBe('0.00');
});

test('several categories can be compared across the same months', function () {
    ['rent' => $rent, 'water' => $water] = spendingTree();

    Expense::factory()->for_($rent)->of(4000)->on('2026-09-01')->create();

    $comparison = $this->categories->compare([$rent, $water], DatePreset::Last6Months->range());

    expect($comparison->keys()->all())->toBe([$rent->id, $water->id])
        ->and($comparison[$rent->id]->labels())->toBe($comparison[$water->id]->labels())
        ->and($comparison[$rent->id]->total)->toBe('8000.00')
        ->and($comparison[$water->id]->total)->toBe('1000.00');
});

test('a category breaks down into its children over time', function () {
    ['advances' => $advances, 'ahmed' => $ahmed, 'hossam' => $hossam] = spendingTree();

    $breakdown = $this->categories->breakdown($advances, $this->range);

    expect($breakdown->keys()->all())->toBe([$ahmed->id, $hossam->id])
        ->and($breakdown[$ahmed->id]->total)->toBe('4000.00')
        ->and($breakdown[$hossam->id]->total)->toBe('2000.00');
});

test('money filed on the parent itself keeps the breakdown adding up', function () {
    ['advances' => $advances, 'ahmed' => $ahmed] = spendingTree();

    Expense::factory()->for_($advances)->of(500)->on('2026-10-09')->create();

    $breakdown = $this->categories->breakdown($advances, $this->range);

    expect($breakdown->keys()->first())->toBe($advances->id)
        ->and($breakdown[$advances->id]->total)->toBe('500.00')
        ->and($breakdown->sum(fn ($series) => (float) $series->total))->toBe(6500.0);
});

test('the money is totalled per person it went to', function () {
    spendingTree();

    $beneficiaries = $this->categories->beneficiaries($this->range);

    expect($beneficiaries->pluck('name')->all())->toBe(['أحمد أشرف', 'حسام'])
        ->and($beneficiaries->first()->value)->toBe('4000.00')
        ->and($beneficiaries->first()->count)->toBe(2)
        ->and($beneficiaries->first()->lastSpentAt)->toBe('2026-10-12')
        ->and($beneficiaries->first()->share)->toBe(66.67)
        ->and($beneficiaries->last()->value)->toBe('2000.00');
});

test('the beneficiary list can be cut short', function () {
    spendingTree();

    expect($this->categories->beneficiaries($this->range, 1))->toHaveCount(1);
});
