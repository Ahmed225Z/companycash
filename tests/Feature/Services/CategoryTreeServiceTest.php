<?php

use App\Domain\Expenses\Exceptions\TreeException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;

/**
 * The tree lives in the database, so these exercise the service against it
 * rather than against a stand-in.
 */
beforeEach(function () {
    $this->tree = app(CategoryTreeService::class);
});

function category(string $nameAr, string $nameEn, ?ExpenseCategory $parent = null, int $order = 0): ExpenseCategory
{
    $factory = ExpenseCategory::factory()->named($nameAr, $nameEn);

    if ($parent !== null) {
        $factory = $factory->childOf($parent);
    }

    return $factory->create(['sort_order' => $order]);
}

test('the tree comes back as roots carrying their children', function () {
    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    category('سلفة سفر', 'Travel advance', $ahmed);
    $electricity = category('الكهرباء', 'Electricity', null, 1);

    $tree = $this->tree->tree();

    expect($tree->pluck('id')->all())->toBe([$advances->id, $electricity->id])
        ->and($tree->first()->children->pluck('id')->all())->toBe([$ahmed->id])
        ->and($tree->first()->children->first()->children)->toHaveCount(1)
        ->and($tree->last()->children)->toBeEmpty();
});

test('siblings follow their configured order, then their name', function () {
    category('ب', 'B', null, 2);
    category('ج', 'C', null, 1);
    category('أ', 'A', null, 1);

    expect($this->tree->tree()->pluck('name_ar')->all())->toBe(['أ', 'ج', 'ب']);
});

test('the flat list reads parent then children', function () {
    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    $travel = category('سلفة سفر', 'Travel advance', $ahmed);
    $electricity = category('الكهرباء', 'Electricity', null, 1);

    expect($this->tree->flat()->pluck('id')->all())
        ->toBe([$advances->id, $ahmed->id, $travel->id, $electricity->id]);
});

test('an inactive branch can be left out', function () {
    $advances = category('السلف', 'Advances');
    category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    ExpenseCategory::factory()->inactive()->create();

    expect($this->tree->tree(onlyActive: true))->toHaveCount(1);
});

test('placing a category fills in its depth and path', function () {
    $advances = category('السلف', 'Advances');

    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->make();
    $this->tree->place($ahmed, $advances);

    expect($ahmed->parent_id)->toBe($advances->id)
        ->and($ahmed->depth)->toBe(1)
        ->and($ahmed->path)->toBe((string) $advances->id)
        ->and($ahmed->exists)->toBeTrue();
});

test('moving a category takes its whole branch with it', function () {
    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    $travel = category('سلفة سفر', 'Travel advance', $ahmed);
    $staff = category('شؤون الموظفين', 'Staff');

    $this->tree->move($ahmed, $staff);

    expect($ahmed->fresh()->path)->toBe((string) $staff->id)
        ->and($ahmed->fresh()->depth)->toBe(1)
        ->and($travel->fresh()->path)->toBe($staff->id.'/'.$ahmed->id)
        ->and($travel->fresh()->depth)->toBe(2);
});

test('moving a category to the root lifts its branch too', function () {
    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    $travel = category('سلفة سفر', 'Travel advance', $ahmed);

    $this->tree->move($ahmed, null);

    expect($ahmed->fresh()->parent_id)->toBeNull()
        ->and($ahmed->fresh()->depth)->toBe(0)
        ->and($ahmed->fresh()->path)->toBe('')
        ->and($travel->fresh()->path)->toBe((string) $ahmed->id)
        ->and($travel->fresh()->depth)->toBe(1);
});

test('a branch keeps its shape when a sibling with a similar id moves', function () {
    // Guards the prefix bug: path "1/5" is a substring of "11/5".
    $first = category('الأول', 'First');
    $others = ExpenseCategory::factory()->count(9)->create();
    $eleventh = category('الحادي عشر', 'Eleventh');

    $childOfFirst = category('ابن الأول', 'Child of first', $first);
    $childOfEleventh = category('ابن الحادي عشر', 'Child of eleventh', $eleventh);

    $destination = category('الوجهة', 'Destination');
    $this->tree->move($first, $destination);

    expect($childOfFirst->fresh()->path)->toBe($destination->id.'/'.$first->id)
        ->and($childOfEleventh->fresh()->path)->toBe((string) $eleventh->id);

    expect($others)->toHaveCount(9);
});

test('a category cannot become its own parent', function () {
    $advances = category('السلف', 'Advances');

    $this->tree->move($advances, $advances);
})->throws(TreeException::class);

test('a category cannot move inside its own branch', function () {
    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    $travel = category('سلفة سفر', 'Travel advance', $ahmed);

    expect(fn () => $this->tree->move($advances, $travel))
        ->toThrow(TreeException::class);

    expect($advances->fresh()->parent_id)->toBeNull();
});

test('the tree refuses a fourth level', function () {
    $root = category('جذر', 'Root');
    $second = category('ثان', 'Second', $root);
    $third = category('ثالث', 'Third', $second);
    $orphan = category('يتيم', 'Orphan');

    expect(fn () => $this->tree->move($orphan, $third))
        ->toThrow(TreeException::class);
});

test('a category with children cannot move somewhere its children would not fit', function () {
    $root = category('جذر', 'Root');
    $second = category('ثان', 'Second', $root);

    $parent = category('أب', 'Parent');
    category('ابن', 'Child', $parent);

    // Parent would land at depth 2, pushing its child to depth 3.
    expect(fn () => $this->tree->move($parent, $second))
        ->toThrow(TreeException::class);

    expect($parent->fresh()->parent_id)->toBeNull();
});

test('the refusal is phrased for the person reading it', function () {
    app()->setLocale('ar');

    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);

    try {
        $this->tree->move($advances, $ahmed);
        $this->fail('The move should have been refused.');
    } catch (TreeException $exception) {
        expect($exception->getMessage())
            ->toContain('السلف')
            ->toContain('أحمد أشرف');
    }
});

test('reordering siblings writes their new positions', function () {
    $first = category('الأول', 'First', null, 0);
    $second = category('الثاني', 'Second', null, 1);
    $third = category('الثالث', 'Third', null, 2);

    $this->tree->reorder([$third->id, $first->id, $second->id]);

    expect($third->fresh()->sort_order)->toBe(0)
        ->and($first->fresh()->sort_order)->toBe(1)
        ->and($second->fresh()->sort_order)->toBe(2)
        ->and($this->tree->tree()->pluck('id')->all())->toBe([$third->id, $first->id, $second->id]);
});

test('categories under different parents cannot be reordered together', function () {
    $parent = category('أب', 'Parent');
    $child = category('ابن', 'Child', $parent);
    $root = category('جذر', 'Root');

    $this->tree->reorder([$child->id, $root->id]);
})->throws(TreeException::class);

test('a rebuild repairs derived columns without touching parentage', function () {
    $advances = category('السلف', 'Advances');
    $ahmed = category('أحمد أشرف', 'Ahmed Ashraf', $advances);
    $travel = category('سلفة سفر', 'Travel advance', $ahmed);

    // Simulate an import that filled in parent_id and nothing else.
    ExpenseCategory::query()->update(['depth' => 0, 'path' => '']);

    expect($this->tree->rebuild())->toBe(2);

    expect($ahmed->fresh()->depth)->toBe(1)
        ->and($ahmed->fresh()->path)->toBe((string) $advances->id)
        ->and($travel->fresh()->depth)->toBe(2)
        ->and($travel->fresh()->path)->toBe($advances->id.'/'.$ahmed->id)
        ->and($travel->fresh()->parent_id)->toBe($ahmed->id);
});

test('a rebuild reports nothing to do on a healthy tree', function () {
    $advances = category('السلف', 'Advances');
    category('أحمد أشرف', 'Ahmed Ashraf', $advances);

    expect($this->tree->rebuild())->toBe(0);
});
