<?php

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Actions\RestoreExpense;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\ExpenseCalculator;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-10-18 10:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('an expense is recorded against its category and its author', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 1250.50,
        'spent_at' => '2026-10-05',
        'beneficiary' => 'شركة الكهرباء',
    ]);

    expect($result->expense->exists)->toBeTrue()
        ->and($result->expense->amount)->toBe('1250.50')
        ->and($result->expense->created_by)->toBe($this->user->id)
        ->and($result->expense->currency)->toBe('EGP')
        ->and($result->hasWarnings())->toBeFalse();
});

test('spending inside the limit comes back without a warning', function () {
    $category = ExpenseCategory::factory()->withLimits(null, 10000)->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 2000,
        'spent_at' => '2026-10-05',
    ]);

    expect($result->hasWarnings())->toBeFalse();
});

test('an expense that passes the limit is saved anyway, with the overspend worked out', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')
        ->withLimits(null, 10000)
        ->create();

    app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 9000,
        'spent_at' => '2026-10-02',
    ]);

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 3500,
        'spent_at' => '2026-10-05',
    ]);

    // Saved, every time.
    expect($result->expense->exists)->toBeTrue()
        ->and(Expense::query()->count())->toBe(2);

    $warning = $result->warnings->first();

    expect($result->hasWarnings())->toBeTrue()
        ->and($warning->status)->toBe(LimitStatus::Exceeded)
        ->and($warning->spent)->toBe('12500.00')
        ->and($warning->max)->toBe('10000.00')
        ->and($warning->overAmount)->toBe('2500.00')
        ->and($warning->percentUsed)->toBe(125.0);
});

test('the early warning arrives before the limit does', function () {
    $category = ExpenseCategory::factory()->withLimits(null, 10000)->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 8200,
        'spent_at' => '2026-10-05',
    ]);

    expect($result->warnings)->toHaveCount(1)
        ->and($result->warnings->first()->status)->toBe(LimitStatus::NearMax)
        ->and($result->exceeded())->toBeEmpty();
});

test('an advance to one person can put the whole advances budget over', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')
        ->withLimits(null, 20000)
        ->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')
        ->childOf($advances)
        ->withLimits(null, 15000)
        ->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $ahmed->id,
        'amount' => 22000,
        'spent_at' => '2026-10-05',
    ]);

    // The child and the parent both report, deepest first.
    expect($result->warnings)->toHaveCount(2)
        ->and($result->warnings->pluck('categoryId')->all())->toBe([$ahmed->id, $advances->id])
        ->and($result->warnings->firstWhere('categoryId', $ahmed->id)->overAmount)->toBe('7000.00')
        ->and($result->warnings->firstWhere('categoryId', $advances->id)->overAmount)->toBe('2000.00');
});

test('an amount of nothing is refused, and nothing is saved', function () {
    $category = ExpenseCategory::factory()->create();

    foreach ([0, -50, '0.00'] as $amount) {
        expect(fn () => app(CreateExpense::class)->handle([
            'expense_category_id' => $category->id,
            'amount' => $amount,
            'spent_at' => '2026-10-05',
        ]))->toThrow(ExpenseException::class);
    }

    expect(Expense::query()->count())->toBe(0);
});

test('an expense must be filed under a category that exists', function () {
    expect(fn () => app(CreateExpense::class)->handle([
        'expense_category_id' => 9999,
        'amount' => 100,
        'spent_at' => '2026-10-05',
    ]))->toThrow(ExpenseException::class);

    expect(fn () => app(CreateExpense::class)->handle([
        'amount' => 100,
        'spent_at' => '2026-10-05',
    ]))->toThrow(ExpenseException::class);

    expect(Expense::query()->count())->toBe(0);
});

test('an edit re-reads the limits for where the money now sits', function () {
    $category = ExpenseCategory::factory()->withLimits(null, 10000)->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 2000,
        'spent_at' => '2026-10-05',
    ]);

    expect($result->hasWarnings())->toBeFalse();

    $updated = app(UpdateExpense::class)->handle($result->expense, ['amount' => 14000]);

    expect($updated->expense->amount)->toBe('14000.00')
        ->and($updated->warnings->first()->overAmount)->toBe('4000.00')
        ->and($updated->expense->updated_by)->toBe($this->user->id);
});

test('moving an expense to another category clears the warning it left behind', function () {
    $tight = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 1000)->create();
    $roomy = ExpenseCategory::factory()->named('متنوع', 'Miscellaneous')->withLimits(null, 500000)->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $tight->id,
        'amount' => 5000,
        'spent_at' => '2026-10-05',
    ]);

    expect($result->warnings->first()->status)->toBe(LimitStatus::Exceeded);

    $moved = app(UpdateExpense::class)->handle($result->expense, ['expense_category_id' => $roomy->id]);

    expect($moved->hasWarnings())->toBeFalse()
        ->and(app(ExpenseCalculator::class)->own($tight))->toBe('0.00')
        ->and(app(ExpenseCalculator::class)->own($roomy))->toBe('5000.00');
});

test('an edit that lowers the amount is refused when it would reach zero', function () {
    $category = ExpenseCategory::factory()->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 500,
        'spent_at' => '2026-10-05',
    ]);

    expect(fn () => app(UpdateExpense::class)->handle($result->expense, ['amount' => 0]))
        ->toThrow(ExpenseException::class);

    expect($result->expense->fresh()->amount)->toBe('500.00');
});

test('deleting an expense drops it from the totals but keeps the row', function () {
    $category = ExpenseCategory::factory()->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 700,
        'spent_at' => '2026-10-05',
    ]);

    app(DeleteExpense::class)->handle($result->expense);

    expect(app(ExpenseCalculator::class)->own($category))->toBe('0.00')
        ->and(Expense::query()->count())->toBe(0)
        ->and(Expense::withTrashed()->count())->toBe(1);
});

test('restoring an expense can put a category back over its limit', function () {
    $category = ExpenseCategory::factory()->withLimits(null, 1000)->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 1800,
        'spent_at' => '2026-10-05',
    ]);

    app(DeleteExpense::class)->handle($result->expense);

    $restored = app(RestoreExpense::class)->handle($result->expense);

    expect(app(ExpenseCalculator::class)->own($category))->toBe('1800.00')
        ->and($restored->warnings->first()->status)->toBe(LimitStatus::Exceeded)
        ->and($restored->warnings->first()->overAmount)->toBe('800.00');
});

test('the trail records each step against the expense', function () {
    $category = ExpenseCategory::factory()->create();

    $result = app(CreateExpense::class)->handle([
        'expense_category_id' => $category->id,
        'amount' => 300,
        'spent_at' => '2026-10-05',
    ]);

    app(UpdateExpense::class)->handle($result->expense, ['amount' => 450]);
    app(DeleteExpense::class)->handle($result->expense);
    app(RestoreExpense::class)->handle($result->expense);

    $entries = DB::table('activity_logs')->where('subject_type', 'expense')->orderBy('id')->get();

    expect($entries->pluck('action')->all())->toBe(['created', 'updated', 'deleted', 'restored'])
        ->and(json_decode($entries[1]->old_values, true)['amount'])->toBe('300.00')
        ->and(json_decode($entries[1]->new_values, true)['amount'])->toBe('450.00')
        // The line a row arrives on carries the whole record, not the two
        // fields the screen that wrote it happened to care about (P12.2).
        ->and(json_decode($entries[0]->new_values, true))
        ->toHaveKeys(['expense_category_id', 'amount', 'currency', 'spent_at']);
});
