<?php

use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Categories\Tree;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P6.3 — moving categories by dragging them.
|
| The gesture lives in the browser; everything it can mean is decided on
| the server, and that is what is pinned here. A row dropped on the edge of
| another joins its level at that point; a row dropped on the middle of
| another joins its branch. Both go through the same two actions the form
| uses, so neither can leave the derived columns behind.
|
| The acceptance criterion is the refusals: a move the tree will not have
| is answered with the sentence it already writes for a reader, and the
| table is left exactly as it was. The two named in the task — a parent
| dragged under its own child, and a drop that would make a fourth level —
| each have a test, and so does the third way of getting there: a branch
| that would fit under a parent on its own but not with its children.
|
| And every move can be taken back, order and parentage together.
*/

/**
 * Three roots, two of them childless, and one three levels deep.
 *
 * sort_order is spelled out rather than left at the factory's zero: the
 * reading order is the thing under test, and ties broken by name are not
 * an order anybody chose.
 *
 * @return array<string, ExpenseCategory>
 */
function reorderTree(): array
{
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create(['sort_order' => 0]);
    $marketing = ExpenseCategory::factory()->named('التسويق', 'Marketing')->create(['sort_order' => 1]);
    $salaries = ExpenseCategory::factory()->named('المرتبات', 'Salaries')->create(['sort_order' => 2]);

    $cairo = ExpenseCategory::factory()->named('مقر القاهرة', 'Cairo')->childOf($rent)->create(['sort_order' => 0]);
    $giza = ExpenseCategory::factory()->named('مقر الجيزة', 'Giza')->childOf($rent)->create(['sort_order' => 1]);
    $parking = ExpenseCategory::factory()->named('الجراج', 'Parking')->childOf($cairo)->create(['sort_order' => 0]);

    return compact('rent', 'marketing', 'salaries', 'cairo', 'giza', 'parking');
}

/**
 * One level of the tree, by name, in the order it would be read in.
 *
 * @return list<string>
 */
function levelNames(?ExpenseCategory $parent): array
{
    return ExpenseCategory::query()
        ->where('parent_id', $parent?->getKey())
        ->ordered()
        ->pluck('name_ar')
        ->all();
}

beforeEach(function () {
    app()->setLocale('ar');
    $this->actingAs(User::factory()->create());
});

test('a row dropped on the middle of another joins its branch, at the end of it', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['rent']->id, position: 'inside')
        ->assertHasNoErrors();

    $marketing = $tree['marketing']->fresh();

    expect($marketing->parent_id)->toBe($tree['rent']->id)
        ->and($marketing->depth)->toBe(1)
        ->and($marketing->path)->toBe((string) $tree['rent']->id)
        // Dropped on a row, not between two: it goes last.
        ->and(levelNames($tree['rent']))->toBe(['مقر القاهرة', 'مقر الجيزة', 'التسويق']);
});

test('a row dropped on the top edge of another lands above it in the same level', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['salaries']->id, target: $tree['rent']->id, position: 'before');

    expect(levelNames(null))->toBe(['المرتبات', 'الإيجار', 'التسويق'])
        ->and($tree['salaries']->fresh()->parent_id)->toBeNull();
});

test('a row dropped on the bottom edge of another lands below it', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['rent']->id, target: $tree['marketing']->id, position: 'after');

    expect(levelNames(null))->toBe(['التسويق', 'الإيجار', 'المرتبات']);
});

test('a row dropped between the children of another parent changes both its level and its place in it', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['giza']->id, position: 'before');

    expect($tree['marketing']->fresh()->parent_id)->toBe($tree['rent']->id)
        ->and(levelNames($tree['rent']))->toBe(['مقر القاهرة', 'التسويق', 'مقر الجيزة'])
        ->and(levelNames(null))->toBe(['الإيجار', 'المرتبات']);
});

test('dragging a parent under its own child is refused, and the tree is left alone', function () {
    /*
    | The first acceptance test. Parking sits two levels under Rent, so
    | Rent cannot go inside it — and the reader is told why in the words
    | CategoryTreeService writes, not an error page.
    */
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['rent']->id, target: $tree['parking']->id, position: 'inside')
        ->assertDispatched('toast', message: __('categories.errors.cycle', [
            'name' => $tree['rent']->name_ar,
            'parent' => $tree['parking']->name_ar,
        ]), variant: 'danger');

    $rent = $tree['rent']->fresh();

    expect($rent->parent_id)->toBeNull()
        ->and($rent->depth)->toBe(0)
        ->and(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات'])
        ->and($tree['parking']->fresh()->path)->toBe($tree['rent']->id.'/'.$tree['cairo']->id);
});

test('a drop that would make a fourth level is refused', function () {
    // Parking is already as deep as the tree goes.
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['parking']->id, position: 'inside')
        ->assertDispatched('toast', message: __('categories.errors.too_deep', [
            'max' => ExpenseCategory::MAX_DEPTH + 1,
        ]), variant: 'danger');

    expect($tree['marketing']->fresh()->parent_id)->toBeNull();
});

test('a branch is refused where it would fit alone but its children would not', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['rent']->id, target: $tree['marketing']->id, position: 'inside')
        ->assertDispatched('toast', message: __('categories.errors.subtree_too_deep', [
            'name' => $tree['rent']->name_ar,
            'max' => ExpenseCategory::MAX_DEPTH + 1,
        ]), variant: 'danger');

    expect($tree['rent']->fresh()->parent_id)->toBeNull()
        ->and($tree['parking']->fresh()->depth)->toBe(2);
});

test('a drop on the row being dragged, or with a meaning nobody sends, does nothing', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['rent']->id, target: $tree['rent']->id, position: 'inside')
        ->dispatch('category-dropped', category: $tree['rent']->id, target: $tree['marketing']->id, position: 'sideways')
        ->assertNotDispatched('toast')
        ->assertSet('lastMove', null);

    expect(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات']);
});

test('the row menu moves a category one step up or down without a pointer', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->call('moveDown', $tree['rent']->id)
        ->assertSet('lastMove.parent', null);

    expect(levelNames(null))->toBe(['التسويق', 'الإيجار', 'المرتبات']);

    // And back: the two are each other's inverse.
    Livewire::test(Tree::class)->call('moveUp', $tree['rent']->id);

    expect(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات']);
});

test('a category already first or last in its level stays where it is', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->call('moveUp', $tree['rent']->id)
        ->call('moveDown', $tree['salaries']->id)
        // Nothing moved, so there is nothing to take back.
        ->assertSet('lastMove', null);

    expect(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات']);
});

test('a move can be taken back, parent and order together', function () {
    /*
    | Marketing is dragged out of the root level and into Rent's, between
    | its two children. Undoing it has to put back both halves: the parent
    | it came from, and the place it held in that level — second of three,
    | which a plain move back would turn into third.
    */
    $tree = reorderTree();

    $component = Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['cairo']->id, position: 'before');

    expect(levelNames($tree['rent']))->toBe(['التسويق', 'مقر القاهرة', 'مقر الجيزة']);

    $component->call('undoMove')
        ->assertDispatched('toast', message: __('categories.messages.move_undone'), variant: 'success')
        ->assertSet('lastMove', null);

    $marketing = $tree['marketing']->fresh();

    expect($marketing->parent_id)->toBeNull()
        ->and($marketing->depth)->toBe(0)
        ->and(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات'])
        ->and(levelNames($tree['rent']))->toBe(['مقر القاهرة', 'مقر الجيزة']);
});

test('a reorder within one level can be taken back too', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['salaries']->id, target: $tree['rent']->id, position: 'before')
        ->call('undoMove');

    expect(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات']);
});

test('the strip above the table says which kind of move it was', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['rent']->id, position: 'inside')
        ->assertSee(__('categories.tree.moved_under', [
            'name' => $tree['marketing']->name_ar,
            'parent' => $tree['rent']->name_ar,
        ]))
        ->assertSee(__('common.actions.undo'));

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['salaries']->id, target: $tree['rent']->id, position: 'before')
        ->assertSee(__('categories.tree.moved_within', ['name' => $tree['salaries']->name_ar]));

    // Back out to the root level: a third thing to say.
    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['parking']->id, target: $tree['rent']->id, position: 'after')
        ->assertSee(__('categories.tree.moved_to_root', ['name' => $tree['parking']->name_ar]));
});

test('the strip can be dismissed without taking the move back', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['rent']->id, position: 'inside')
        ->call('dismissUndo')
        ->assertSet('lastMove', null)
        ->assertDontSee(__('common.actions.undo'));

    expect($tree['marketing']->fresh()->parent_id)->toBe($tree['rent']->id);
});

test('a moved row is opened up to, so it can be seen where it landed', function () {
    $tree = reorderTree();

    // Rent's branch is closed, so a category dropped two levels down
    // inside it would otherwise land out of sight.
    Livewire::test(Tree::class)
        ->set('open', [])
        ->dispatch('category-dropped', category: $tree['marketing']->id, target: $tree['cairo']->id, position: 'inside')
        ->assertSet('open', [$tree['rent']->id, $tree['cairo']->id])
        ->assertSee($tree['marketing']->name_ar);
});

test('the trail gets a line for each row that ended up somewhere else', function () {
    /*
    | Salaries is dragged to the front of the root level, which pushes the
    | other two down a place: three rows in different positions, three
    | lines, each naming where it came from.
    */
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['salaries']->id, target: $tree['rent']->id, position: 'before');

    $logged = DB::table('activity_logs')
        ->where('subject_type', 'expense_category')
        ->get()
        ->mapWithKeys(fn (object $row) => [$row->subject_id => [
            json_decode($row->old_values, true)['sort_order'],
            json_decode($row->new_values, true)['sort_order'],
        ]]);

    // Where it came from, where it went — one field, read out of the two
    // columns the line keeps it in (D-074).
    expect($logged)->toHaveCount(3)
        ->and($logged[$tree['salaries']->id])->toBe([2, 0])
        ->and($logged[$tree['rent']->id])->toBe([0, 1])
        ->and($logged[$tree['marketing']->id])->toBe([1, 2]);
});

test('a drag that ends where it started writes nothing at all', function () {
    $tree = reorderTree();

    Livewire::test(Tree::class)
        ->dispatch('category-dropped', category: $tree['rent']->id, target: $tree['marketing']->id, position: 'before');

    expect(levelNames(null))->toBe(['الإيجار', 'التسويق', 'المرتبات'])
        ->and(DB::table('activity_logs')->count())->toBe(0);
});
