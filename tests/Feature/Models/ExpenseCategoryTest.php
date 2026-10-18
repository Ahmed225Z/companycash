<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;

/**
 * Builds السلف > أحمد أشرف > سلفة سفر, the three-level case the system
 * was designed around.
 */
function advancesTree(): array
{
    $advances = ExpenseCategory::factory()
        ->named('السلف', 'Advances')
        ->ofType(ExpenseType::Advance)
        ->create();

    $ahmed = ExpenseCategory::factory()
        ->named('أحمد أشرف', 'Ahmed Ashraf')
        ->childOf($advances)
        ->create();

    $travel = ExpenseCategory::factory()
        ->named('سلفة سفر', 'Travel advance')
        ->childOf($ahmed)
        ->create();

    return [$advances, $ahmed, $travel];
}

test('a category knows its parent, its children and its spending', function () {
    [$advances, $ahmed] = advancesTree();

    Expense::factory()->for_($ahmed)->count(2)->create();

    expect($ahmed->parent->is($advances))->toBeTrue()
        ->and($advances->children->pluck('id')->all())->toBe([$ahmed->id])
        ->and($ahmed->expenses)->toHaveCount(2)
        ->and($advances->expenses)->toHaveCount(0);
});

test('the name follows the language being read', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    app()->setLocale('ar');
    expect($category->name)->toBe('الكهرباء');

    app()->setLocale('en');
    expect($category->name)->toBe('Electricity');
});

test('a half-translated category still renders a name', function () {
    $category = ExpenseCategory::factory()->create(['name_ar' => 'بند جديد', 'name_en' => '']);

    app()->setLocale('en');

    expect($category->name)->toBe('بند جديد');
});

test('values come back in the type they were saved as', function () {
    $category = ExpenseCategory::factory()
        ->withLimits(500, 10000, LimitPeriod::Weekly)
        ->ofType(ExpenseType::Subscription)
        ->create(['is_active' => false, 'limit_includes_children' => false]);

    $category->refresh();

    expect($category->type)->toBe(ExpenseType::Subscription)
        ->and($category->limit_period)->toBe(LimitPeriod::Weekly)
        ->and($category->min_limit)->toBe('500.00')
        ->and($category->max_limit)->toBe('10000.00')
        ->and($category->is_active)->toBeFalse()
        ->and($category->limit_includes_children)->toBeFalse()
        ->and($category->depth)->toBeInt();
});

test('the tree columns describe where a category sits', function () {
    [$advances, $ahmed, $travel] = advancesTree();

    expect($advances->depth)->toBe(0)
        ->and($advances->path)->toBe('')
        ->and($advances->branch_path)->toBe((string) $advances->id)
        ->and($advances->ancestorIds())->toBe([]);

    expect($ahmed->depth)->toBe(1)
        ->and($ahmed->path)->toBe((string) $advances->id)
        ->and($ahmed->ancestorIds())->toBe([$advances->id]);

    expect($travel->depth)->toBe(2)
        ->and($travel->path)->toBe($advances->id.'/'.$ahmed->id)
        ->and($travel->ancestorIds())->toBe([$advances->id, $ahmed->id])
        ->and($travel->depth)->toBeLessThanOrEqual(ExpenseCategory::MAX_DEPTH);
});

test('descendants reach every level below, and nothing beside', function () {
    [$advances, $ahmed, $travel] = advancesTree();

    $unrelated = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();
    ExpenseCategory::factory()->childOf($unrelated)->create();

    expect($advances->descendants()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$ahmed->id, $travel->id])->sort()->values()->all());

    expect($ahmed->descendants()->pluck('id')->all())->toBe([$travel->id])
        ->and($travel->descendants()->count())->toBe(0);
});

test('a branch query covers the category itself as well', function () {
    [$advances, $ahmed, $travel] = advancesTree();
    ExpenseCategory::factory()->create();

    expect(ExpenseCategory::query()->inBranchOf($advances)->count())->toBe(3)
        ->and(ExpenseCategory::query()->inBranchOf($ahmed)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$ahmed->id, $travel->id])->sort()->values()->all());
});

test('scopes narrow to active, root and shallow categories', function () {
    [$advances, $ahmed] = advancesTree();
    $retired = ExpenseCategory::factory()->inactive()->create();

    expect(ExpenseCategory::query()->active()->pluck('id')->all())->not->toContain($retired->id)
        ->and(ExpenseCategory::query()->roots()->pluck('id')->all())->toContain($advances->id)
        ->and(ExpenseCategory::query()->roots()->pluck('id')->all())->not->toContain($ahmed->id)
        ->and(ExpenseCategory::query()->withinDepth(0)->pluck('id')->all())->not->toContain($ahmed->id);
});

test('categories list in their configured order', function () {
    ExpenseCategory::factory()->named('ب', 'B')->create(['sort_order' => 2]);
    ExpenseCategory::factory()->named('ج', 'C')->create(['sort_order' => 1]);
    ExpenseCategory::factory()->named('أ', 'A')->create(['sort_order' => 1]);

    expect(ExpenseCategory::query()->ordered()->pluck('name_ar')->all())->toBe(['أ', 'ج', 'ب']);
});

test('a deleted category is hidden but recoverable', function () {
    $category = ExpenseCategory::factory()->create();

    $category->delete();

    expect(ExpenseCategory::query()->count())->toBe(0)
        ->and(ExpenseCategory::withTrashed()->count())->toBe(1);

    $category->restore();

    expect(ExpenseCategory::query()->count())->toBe(1);
});
