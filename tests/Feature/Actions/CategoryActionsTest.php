<?php

use App\Domain\Expenses\Actions\CreateCategory;
use App\Domain\Expenses\Actions\DeleteCategory;
use App\Domain\Expenses\Actions\MoveCategory;
use App\Domain\Expenses\Actions\RestoreCategory;
use App\Domain\Expenses\Actions\UpdateCategory;
use App\Domain\Expenses\Enums\CategoryDeletionStrategy;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Exceptions\TreeException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\ExpenseCalculator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('creating a category puts it in the tree and names it', function () {
    $advances = app(CreateCategory::class)->handle([
        'name_ar' => 'السلف',
        'name_en' => 'Advances',
        'type' => ExpenseType::Advance,
    ]);

    $ahmed = app(CreateCategory::class)->handle([
        'name_ar' => 'أحمد أشرف',
        'name_en' => 'Ahmed Ashraf',
    ], $advances);

    expect($advances->slug)->toBe('advances')
        ->and($advances->depth)->toBe(0)
        ->and($ahmed->parent_id)->toBe($advances->id)
        ->and($ahmed->depth)->toBe(1)
        ->and($ahmed->path)->toBe((string) $advances->id)
        ->and($ahmed->slug)->toBe('ahmed-ashraf');
});

test('a repeated name still gets a slug of its own', function () {
    $first = app(CreateCategory::class)->handle(['name_ar' => 'الصيانة', 'name_en' => 'Maintenance']);
    $second = app(CreateCategory::class)->handle(['name_ar' => 'الصيانة', 'name_en' => 'Maintenance']);
    $third = app(CreateCategory::class)->handle(['name_ar' => 'الصيانة', 'name_en' => 'Maintenance']);

    expect([$first->slug, $second->slug, $third->slug])
        ->toBe(['maintenance', 'maintenance-2', 'maintenance-3']);
});

test('a caller cannot smuggle the tree columns in', function () {
    $parent = ExpenseCategory::factory()->create();

    $category = app(CreateCategory::class)->handle([
        'name_ar' => 'بند',
        'name_en' => 'Category',
        'parent_id' => $parent->id,
        'depth' => 2,
        'path' => '99/98',
    ]);

    expect($category->parent_id)->toBeNull()
        ->and($category->depth)->toBe(0)
        ->and($category->path)->toBe('');
});

test('an edit records only what moved', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create(['max_limit' => 10000]);

    app(UpdateCategory::class)->handle($category, ['max_limit' => 12000, 'name_en' => 'Electricity']);

    $logged = DB::table('activity_logs')->where('action', 'updated')->first();

    $before = json_decode($logged->old_values, true);
    $after = json_decode($logged->new_values, true);

    expect($category->fresh()->max_limit)->toBe('12000.00')
        ->and($after)->toHaveKey('max_limit')
        ->and($after)->not->toHaveKey('name_en')
        // The two columns carry the same fields: the pair is the two of
        // them read together (D-074).
        ->and($before)->toBe(['max_limit' => '10000.00'])
        ->and($after['max_limit'])->toBe('12000.00');
});

test('an edit that changes nothing writes no log line', function () {
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    app(UpdateCategory::class)->handle($category, ['name_en' => 'Electricity']);

    expect(DB::table('activity_logs')->where('action', 'updated')->count())->toBe(0);
});

test('a move is recorded, and an impossible one is refused', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $staff = ExpenseCategory::factory()->named('الموظفون', 'Staff')->create();

    app(MoveCategory::class)->handle($ahmed, $staff);

    expect($ahmed->fresh()->parent_id)->toBe($staff->id)
        ->and(DB::table('activity_logs')->where('action', 'updated')->count())->toBe(1);

    expect(fn () => app(MoveCategory::class)->handle($staff, $ahmed))
        ->toThrow(TreeException::class);
});

test('the impact of a delete is known before it happens', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();
    $travel = ExpenseCategory::factory()->childOf($ahmed)->create();

    Expense::factory()->for_($advances)->count(2)->create();
    Expense::factory()->for_($ahmed)->count(3)->create();
    Expense::factory()->for_($travel)->count(1)->create();

    $impact = app(DeleteCategory::class)->impact($advances);

    expect($impact->children)->toBe(1)
        ->and($impact->descendants)->toBe(2)
        ->and($impact->ownExpenses)->toBe(2)
        ->and($impact->branchExpenses)->toBe(6)
        ->and($impact->hasChildren())->toBeTrue()
        ->and($impact->hasExpenses())->toBeTrue();
});

test('deleting a category can lift its children into its place', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $travel = ExpenseCategory::factory()->named('سلفة سفر', 'Travel')->childOf($ahmed)->create();

    $result = app(DeleteCategory::class)->handle($advances, CategoryDeletionStrategy::PromoteChildren);

    expect($result->childrenPromoted)->toBe(1)
        ->and($result->categoriesDeleted)->toBe(1)
        ->and(ExpenseCategory::query()->whereKey($advances->id)->doesntExist())->toBeTrue();

    expect($ahmed->fresh()->parent_id)->toBeNull()
        ->and($ahmed->fresh()->depth)->toBe(0)
        ->and($travel->fresh()->depth)->toBe(1)
        ->and($travel->fresh()->path)->toBe((string) $ahmed->id);
});

test('deleting a category can take its whole branch with it', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();
    $travel = ExpenseCategory::factory()->childOf($ahmed)->create();

    Expense::factory()->for_($travel)->count(2)->create();

    $result = app(DeleteCategory::class)->handle($advances, CategoryDeletionStrategy::DeleteBranch);

    expect($result->categoriesDeleted)->toBe(3)
        ->and($result->childrenPromoted)->toBe(0)
        ->and($result->expensesHidden)->toBe(2)
        ->and(ExpenseCategory::query()->count())->toBe(0)
        ->and(ExpenseCategory::withTrashed()->count())->toBe(3);
});

test('deleting a category keeps its spending, out of sight', function () {
    $category = ExpenseCategory::factory()->create();
    Expense::factory()->for_($category)->of(5000)->create();

    app(DeleteCategory::class)->handle($category);

    expect(Expense::query()->count())->toBe(1)
        ->and((float) Expense::query()->sum('amount'))->toBe(5000.00)
        ->and(app(ExpenseCalculator::class)->own($category))->toBe('5000.00');
});

test('a restore brings the branch back', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->childOf($advances)->create();
    ExpenseCategory::factory()->childOf($ahmed)->create();

    app(DeleteCategory::class)->handle($advances, CategoryDeletionStrategy::DeleteBranch);

    $result = app(RestoreCategory::class)->handle($advances->fresh() ?? ExpenseCategory::withTrashed()->find($advances->id));

    expect($result->descendantsRestored)->toBe(2)
        ->and($result->promotedToRoot)->toBeFalse()
        ->and(ExpenseCategory::query()->count())->toBe(3);
});

test('a category whose parent is still in the trash comes back as a root', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();

    app(DeleteCategory::class)->handle($advances, CategoryDeletionStrategy::DeleteBranch);

    $result = app(RestoreCategory::class)->handle(ExpenseCategory::withTrashed()->find($ahmed->id));

    expect($result->promotedToRoot)->toBeTrue()
        ->and($result->category->parent_id)->toBeNull()
        ->and($result->category->depth)->toBe(0)
        ->and(ExpenseCategory::query()->count())->toBe(1);
});

test('every action leaves a line in the trail, under a readable name', function () {
    $category = app(CreateCategory::class)->handle(['name_ar' => 'الكهرباء', 'name_en' => 'Electricity']);
    app(UpdateCategory::class)->handle($category, ['max_limit' => 9000]);
    app(DeleteCategory::class)->handle($category);
    app(RestoreCategory::class)->handle(ExpenseCategory::withTrashed()->find($category->id));

    $entries = DB::table('activity_logs')->orderBy('id')->get();

    expect($entries->pluck('action')->all())->toBe(['created', 'updated', 'deleted', 'restored'])
        ->and($entries->pluck('subject_type')->unique()->all())->toBe(['expense_category'])
        ->and($entries->pluck('user_id')->unique()->all())->toBe([auth()->id()]);
});
