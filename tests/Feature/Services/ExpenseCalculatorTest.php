<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\ExpenseCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->calculator = app(ExpenseCalculator::class);
});

/**
 * السلف > أحمد أشرف > سلفة سفر, with money filed at all three levels.
 */
function advancesWithSpending(): array
{
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $travel = ExpenseCategory::factory()->named('سلفة سفر', 'Travel advance')->childOf($ahmed)->create();

    Expense::factory()->for_($advances)->of(1000)->on('2026-10-05')->create();
    Expense::factory()->for_($ahmed)->of(2500)->on('2026-10-10')->create();
    Expense::factory()->for_($travel)->of(700.25)->on('2026-10-15')->create();

    return [$advances, $ahmed, $travel];
}

test('own counts only what the category itself carries', function () {
    [$advances, $ahmed, $travel] = advancesWithSpending();

    expect($this->calculator->own($advances))->toBe('1000.00')
        ->and($this->calculator->own($ahmed))->toBe('2500.00')
        ->and($this->calculator->own($travel))->toBe('700.25');
});

test('a rollup reaches every level below', function () {
    [$advances, $ahmed, $travel] = advancesWithSpending();

    expect($this->calculator->rollup($advances))->toBe('4200.25')
        ->and($this->calculator->rollup($ahmed))->toBe('3200.25')
        ->and($this->calculator->rollup($travel))->toBe('700.25');
});

test('a parent total is exactly its own plus its children', function () {
    [$advances, $ahmed] = advancesWithSpending();

    $expected = Money::add(
        $this->calculator->own($advances),
        $this->calculator->rollup($ahmed),
    );

    expect($this->calculator->rollup($advances))->toBe($expected);
});

test('a category with no spending reads zero, not nothing', function () {
    $empty = ExpenseCategory::factory()->create();

    expect($this->calculator->own($empty))->toBe('0.00')
        ->and($this->calculator->rollup($empty))->toBe('0.00')
        ->and($this->calculator->total())->toBe('0.00');
});

test('fractions add up to the cent', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(0.1)->create();
    Expense::factory()->for_($category)->of(0.2)->create();

    // 0.1 + 0.2 is 0.30000000000000004 in binary floating point.
    expect($this->calculator->own($category))->toBe('0.30')
        ->and($this->calculator->own($category))->not->toBe('0.3000000000000000');
});

test('a thousand small amounts do not drift', function () {
    $category = ExpenseCategory::factory()->create();

    $rows = collect(range(1, 1000))->map(fn () => [
        'expense_category_id' => $category->id,
        'department_id' => sharedDepartmentFor($category->id),
        'account_id' => defaultAccountId(),
        'amount' => 0.07,
        'currency' => 'EGP',
        'spent_at' => '2026-10-01',
        'created_at' => now(),
        'updated_at' => now(),
    ])->all();

    DB::table('expenses')->insert($rows);

    expect($this->calculator->own($category))->toBe('70.00');
});

test('large totals keep their cents', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(9999999.99)->create();
    Expense::factory()->for_($category)->of(0.01)->create();

    expect($this->calculator->own($category))->toBe('10000000.00');
});

test('a period includes both of its end days', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(100)->on('2026-09-30')->create();
    Expense::factory()->for_($category)->of(200)->on('2026-10-01')->create();
    Expense::factory()->for_($category)->of(300)->on('2026-10-31')->create();
    Expense::factory()->for_($category)->of(400)->on('2026-11-01')->create();

    expect($this->calculator->own($category, '2026-10-01', '2026-10-31'))->toBe('500.00')
        ->and($this->calculator->own($category))->toBe('1000.00');
});

test('a period narrows a rollup the same way', function () {
    [$advances] = advancesWithSpending();

    expect($this->calculator->rollup($advances, '2026-10-01', '2026-10-12'))->toBe('3500.00')
        ->and($this->calculator->rollup($advances, '2026-11-01', '2026-11-30'))->toBe('0.00');
});

test('deleted expenses leave the totals', function () {
    $category = ExpenseCategory::factory()->create();

    $kept = Expense::factory()->for_($category)->of(500)->create();
    $removed = Expense::factory()->for_($category)->of(200)->create();

    $removed->delete();

    expect($this->calculator->own($category))->toBe('500.00')
        ->and($this->calculator->total())->toBe('500.00')
        ->and($kept->exists)->toBeTrue();
});

test('the company total and count cover the period', function () {
    $first = ExpenseCategory::factory()->create();
    $second = ExpenseCategory::factory()->create();

    Expense::factory()->for_($first)->of(1200)->on('2026-10-03')->create();
    Expense::factory()->for_($second)->of(800.50)->on('2026-10-20')->create();
    Expense::factory()->for_($second)->of(999)->on('2026-09-20')->create();

    expect($this->calculator->total('2026-10-01', '2026-10-31'))->toBe('2000.50')
        ->and($this->calculator->count('2026-10-01', '2026-10-31'))->toBe(2)
        ->and($this->calculator->count())->toBe(3);
});

test('every category gets its own total in one grouped query', function () {
    [$advances, $ahmed, $travel] = advancesWithSpending();
    $empty = ExpenseCategory::factory()->create();

    DB::enableQueryLog();
    $totals = $this->calculator->ownMany();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($totals[$advances->id])->toBe('1000.00')
        ->and($totals[$ahmed->id])->toBe('2500.00')
        ->and($totals[$travel->id])->toBe('700.25')
        ->and($totals[$empty->id])->toBe('0.00')
        ->and($queries)->toBe(2);
});

test('every rollup is built without a query per branch', function () {
    [$advances, $ahmed, $travel] = advancesWithSpending();
    $unrelated = ExpenseCategory::factory()->create();
    Expense::factory()->for_($unrelated)->of(50)->create();

    DB::enableQueryLog();
    $rollups = $this->calculator->rollupMany();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($rollups[$advances->id])->toBe('4200.25')
        ->and($rollups[$ahmed->id])->toBe('3200.25')
        ->and($rollups[$travel->id])->toBe('700.25')
        ->and($rollups[$unrelated->id])->toBe('50.00')
        ->and($queries)->toBe(2);
});

test('the batch rollups agree with the single ones', function () {
    [$advances, $ahmed, $travel] = advancesWithSpending();

    $rollups = $this->calculator->rollupMany();

    foreach ([$advances, $ahmed, $travel] as $category) {
        expect($rollups[$category->id])->toBe($this->calculator->rollup($category));
    }
});

test('daily totals come back one row per day', function () {
    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->of(100)->on('2026-10-01')->create();
    Expense::factory()->for_($category)->of(50.5)->on('2026-10-01')->create();
    Expense::factory()->for_($category)->of(300)->on('2026-10-03')->create();

    $daily = $this->calculator->dailyTotals('2026-10-01', '2026-10-31');

    expect($daily)->toBe([
        '2026-10-01' => '150.50',
        '2026-10-03' => '300.00',
    ]);
});

test('daily totals can be narrowed to one branch', function () {
    [$advances, $ahmed] = advancesWithSpending();
    $other = ExpenseCategory::factory()->create();
    Expense::factory()->for_($other)->of(5000)->on('2026-10-05')->create();

    $daily = $this->calculator->dailyTotals('2026-10-01', '2026-10-31', $advances);

    expect($daily)->toBe([
        '2026-10-05' => '1000.00',
        '2026-10-10' => '2500.00',
        '2026-10-15' => '700.25',
    ]);
});
