<?php

use App\Domain\Expenses\Enums\CategoryDeletionStrategy;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Categories\DeleteDialog;
use App\Livewire\Categories\Form;
use App\Livewire\Categories\Tree;
use Livewire\Livewire;

/*
| P6.2 — adding, editing and deleting a category.
|
| The form writes nothing itself: the actions own the slug, the tree
| columns and the activity trail. So what is tested here is the part the
| form is responsible for — that the right fields reach the right action,
| that a placement the tree would refuse is shown as a field error rather
| than thrown, and that the figures on the tree move afterwards.
|
| The last test is the acceptance criterion written out: "Advances >
| Ahmed Ashraf", an advance against it, and the money arriving in the
| parent's total.
*/

beforeEach(function () {
    app()->setLocale('ar');
});

test('a category is created with the fields the form collected', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->set('name_ar', 'الضيافة')
        ->set('name_en', 'Hospitality')
        ->set('type', ExpenseType::Variable->value)
        ->set('code', '5300')
        ->set('max_limit', '7500')
        ->set('limit_period', LimitPeriod::Monthly->value)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('categories-changed');

    $category = ExpenseCategory::where('name_en', 'Hospitality')->sole();

    expect($category->name_ar)->toBe('الضيافة')
        ->and($category->code)->toBe('5300')
        ->and($category->max_limit)->toBe('7500.00')
        ->and($category->depth)->toBe(0)
        ->and($category->parent_id)->toBeNull()
        // The slug is the action's business, not the form's, but a
        // category with no slug is not saved at all.
        ->and($category->slug)->toBe('hospitality');
});

test('the drawer opens on the parent the row it came from names', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();

    Livewire::test(Form::class)
        ->call('create', $advances->id)
        ->assertSet('parent_id', (string) $advances->id)
        ->assertDispatched('dialog-open', name: Form::DIALOG)
        ->set('name_ar', 'أحمد أشرف')
        ->call('save')
        ->assertHasNoErrors();

    $child = ExpenseCategory::where('name_ar', 'أحمد أشرف')->sole();

    expect($child->parent_id)->toBe($advances->id)
        ->and($child->depth)->toBe(1)
        ->and($child->path)->toBe((string) $advances->id);
});

test('a sub-category starts out the same kind as its parent', function () {
    $advances = ExpenseCategory::factory()
        ->named('السلف', 'Advances')
        ->ofType(ExpenseType::Advance)
        ->create();

    Livewire::test(Form::class)
        ->call('create', $advances->id)
        ->assertSet('type', ExpenseType::Advance->value);

    // A root has nothing to inherit from.
    Livewire::test(Form::class)
        ->call('create')
        ->assertSet('type', ExpenseType::Variable->value);
});

test('a name left in one language carries over to the other', function () {
    // A person filed under Advances is spelled the way their name is
    // spelled; an English name is not a second thing to think of.
    Livewire::test(Form::class)
        ->call('create')
        ->set('name_ar', 'أحمد أشرف')
        ->call('save')
        ->assertHasNoErrors();

    $category = ExpenseCategory::sole();

    expect($category->name_en)->toBe('أحمد أشرف')
        ->and($category->name_ar)->toBe('أحمد أشرف');
});

test('the form refuses what it cannot save', function () {
    ExpenseCategory::factory()->create(['code' => '5300']);

    Livewire::test(Form::class)
        ->call('create')
        ->set('name_ar', '')
        ->set('code', '5300')
        ->set('type', 'not-a-type')
        ->set('min_limit', '900')
        ->set('max_limit', '100')
        ->call('save')
        ->assertHasErrors(['name_ar', 'code', 'type', 'max_limit']);

    expect(ExpenseCategory::count())->toBe(1);
});

test('the refusal is written in the language being read', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->call('save')
        ->assertHasErrors('name_ar');

    // ":attribute مطلوب." with the system's own noun for the field.
    $message = Livewire::test(Form::class)->call('create')->call('save')
        ->errors()->first('name_ar');

    expect($message)->toContain(__('validation.attributes.name_ar'))
        ->and($message)->toMatch('/\p{Arabic}/u');
});

test('an empty limit is no limit, not a zero', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->set('name_ar', 'متنوع')
        ->set('min_limit', '')
        ->set('max_limit', '')
        ->set('code', '')
        ->call('save')
        ->assertHasNoErrors();

    $category = ExpenseCategory::sole();

    expect($category->min_limit)->toBeNull()
        ->and($category->max_limit)->toBeNull()
        ->and($category->code)->toBeNull();
});

test('editing loads the category and saves what changed', function () {
    $category = ExpenseCategory::factory()
        ->named('الكهرباء', 'Electricity')
        ->withLimits(null, 5000)
        ->create();

    Livewire::test(Form::class)
        ->call('edit', $category->id)
        ->assertSet('name_ar', 'الكهرباء')
        ->assertSet('max_limit', '5000.00')
        ->set('max_limit', '6500')
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($category->fresh()->max_limit)->toBe('6500.00')
        ->and($category->fresh()->is_active)->toBeFalse()
        ->and(ExpenseCategory::count())->toBe(1);
});

test('moving a category through the form takes its branch with it', function () {
    $fixed = ExpenseCategory::factory()->named('ثابتة', 'Fixed')->create();
    $loose = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $office = ExpenseCategory::factory()->named('المقر', 'Office')->childOf($loose)->create();

    Livewire::test(Form::class)
        ->call('edit', $loose->id)
        ->set('parent_id', (string) $fixed->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($loose->fresh()->depth)->toBe(1)
        ->and($office->fresh()->depth)->toBe(2)
        ->and($office->fresh()->path)->toBe($fixed->id.'/'.$loose->id);
});

test('a placement the tree refuses is shown against the field, not thrown', function () {
    $parent = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $child = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($parent)->create();

    // Putting a parent inside its own child would make a loop.
    Livewire::test(Form::class)
        ->call('edit', $parent->id)
        ->set('parent_id', (string) $child->id)
        ->call('save')
        ->assertHasErrors('parent_id');

    expect($parent->fresh()->parent_id)->toBeNull();
});

test('a parent that cannot take this branch is not offered at all', function () {
    $root = ExpenseCategory::factory()->named('ثابتة', 'Fixed')->create();
    $middle = ExpenseCategory::factory()->named('الإيجار', 'Rent')->childOf($root)->create();
    $leaf = ExpenseCategory::factory()->named('المقر', 'Office')->childOf($middle)->create();

    // Editing the root: it cannot go under itself, under anything in its
    // own branch, or anywhere that would push its leaf past level three.
    Livewire::test(Form::class)
        ->call('edit', $root->id)
        ->assertViewHas('parents', fn (array $parents) => $parents === []);

    // Editing the leaf: everything above it still has room.
    Livewire::test(Form::class)
        ->call('edit', $leaf->id)
        ->assertViewHas('parents', fn (array $parents) => array_keys($parents) === [$root->id, $middle->id]);
});

test('a leaf is deleted after one plain question', function () {
    $category = ExpenseCategory::factory()->named('الضيافة', 'Hospitality')->create();

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $category->id)
        ->assertDispatched('dialog-open', name: DeleteDialog::DIALOG)
        ->assertSee(__('categories.deletion.plain', ['name' => 'الضيافة']))
        ->assertDontSee(__('categories.deletion.strategy'))
        ->call('delete')
        ->assertDispatched('categories-changed');

    // Soft throughout: the row is still there, carrying a deleted_at.
    expect($category->fresh()->trashed())->toBeTrue()
        ->and(ExpenseCategory::count())->toBe(0)
        ->and(ExpenseCategory::withTrashed()->count())->toBe(1);
});

test('deleting a parent asks what happens to its children', function () {
    $parent = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $child = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($parent)->create();

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $parent->id)
        ->assertSee(__('categories.deletion.question', ['name' => 'السلف']))
        ->assertSee(__('categories.deletion.strategy'))
        // The default lifts the children up rather than taking them along.
        ->assertSet('strategy', CategoryDeletionStrategy::PromoteChildren->value)
        ->call('delete');

    expect($parent->fresh()->trashed())->toBeTrue()
        // The child stayed, and took its parent's place at the root.
        ->and($child->fresh()->trashed())->toBeFalse()
        ->and($child->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->depth)->toBe(0);
});

test('deleting a whole branch takes the children with it', function () {
    $parent = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $child = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($parent)->create();

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $parent->id)
        ->set('strategy', CategoryDeletionStrategy::DeleteBranch->value)
        ->call('delete');

    expect($parent->fresh()->trashed())->toBeTrue()
        ->and($child->fresh()->trashed())->toBeTrue()
        ->and(ExpenseCategory::count())->toBe(0)
        ->and(ExpenseCategory::withTrashed()->count())->toBe(2);
});

test('the dialog says how much spending hangs off what is about to go', function () {
    $category = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $child = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($category)->create();

    Expense::factory()->count(3)->for_($child)->create();

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $category->id)
        ->assertSee(trans_choice('categories.deletion.with_expenses', 3, ['count' => '3']))
        ->assertSee(__('categories.deletion.recoverable'));

    // Nothing is erased: the expenses come back with the category.
    Livewire::test(DeleteDialog::class)->call('confirm', $category->id)->call('delete');

    expect(Expense::withTrashed()->count())->toBe(3);
});

test('the tree opens itself on a category that was just saved', function () {
    $parent = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $child = ExpenseCategory::factory()->named('أحمد', 'Ahmed')->childOf($parent)->create();
    $grandchild = ExpenseCategory::factory()->named('سلفة مارس', 'March advance')->childOf($child)->create();

    Livewire::test(Tree::class)
        // Two levels down, behind a closed parent.
        ->assertDontSee($grandchild->name_ar)
        ->dispatch('categories-changed', category: $grandchild->id)
        ->assertSee($grandchild->name_ar);
});

test('Advances, a person under it, an advance against them, and the money in the parent', function () {
    /*
    | The acceptance criterion for P6.2, start to finish: the sub-category
    | is made from the parent's own row, the advance is filed against it,
    | and the parent's cumulative total carries it.
    */
    $advances = ExpenseCategory::factory()
        ->named('السلف', 'Advances')
        ->ofType(ExpenseType::Advance)
        ->create();

    Livewire::test(Form::class)
        ->call('create', $advances->id)
        ->set('name_ar', 'أحمد أشرف')
        ->call('save')
        ->assertHasNoErrors();

    $ahmed = ExpenseCategory::where('name_ar', 'أحمد أشرف')->sole();

    Expense::factory()->for_($ahmed)->of(2500)->on(today())->create();

    Livewire::test(Tree::class)
        ->assertViewHas('rows', function (array $rows) use ($advances) {
            $row = collect($rows)->firstWhere(fn (array $row) => $row['category']->id === $advances->id);

            return $row['total'] === '2500.00' && $row['count'] === 1;
        })
        // And the person is on screen, because saving opened the way to them.
        ->dispatch('categories-changed', category: $ahmed->id)
        ->assertSee('أحمد أشرف');
});
