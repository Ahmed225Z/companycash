<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Categories\Tree;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| P6.1 — the category tree.
|
| Two things are being guarded here. The first is what is on screen: a tree
| that hides a match behind a closed parent, or shows a child of a branch
| nobody opened, is wrong in a way that only shows up with three levels and
| a filter on — so every combination of those is pinned.
|
| The second is the acceptance criterion: the screen asks the database a
| fixed number of questions. Totals, counts and limit reports are all
| fetched in bulk, and the last test proves it by growing the tree twenty
| times over and counting again.
*/

/**
 * Three levels, two roots, and one category over its limit.
 *
 * @return array<string, ExpenseCategory>
 */
function categoryTree(): array
{
    $rent = ExpenseCategory::factory()
        ->named('الإيجار', 'Rent')
        ->ofType(ExpenseType::Fixed)
        ->withLimits(null, 10000)
        ->create();

    $office = ExpenseCategory::factory()
        ->named('مقر القاهرة', 'Cairo office')
        ->childOf($rent)
        ->create();

    $parking = ExpenseCategory::factory()
        ->named('الجراج', 'Parking')
        ->childOf($office)
        ->create(['code' => '5120']);

    $marketing = ExpenseCategory::factory()
        ->named('التسويق', 'Marketing')
        ->ofType(ExpenseType::Variable)
        ->create();

    $retired = ExpenseCategory::factory()
        ->named('مطبوعات', 'Print ads')
        ->childOf($marketing)
        ->inactive()
        ->create();

    // Rent is over its 10,000 ceiling; marketing has no limit at all.
    Expense::factory()->for_($parking)->of(12500)->on(today())->create();
    Expense::factory()->for_($marketing)->of(800)->on(today())->create();

    return compact('rent', 'office', 'parking', 'marketing', 'retired');
}

beforeEach(function () {
    app()->setLocale('ar');
});

test('the tree is behind the login', function () {
    $this->get(route('categories.index'))->assertRedirect(route('login'));
});

test('a signed-in reader gets the screen with the tree on it', function () {
    categoryTree();

    $this->actingAs(User::factory()->create())
        ->get(route('categories.index'))
        ->assertOk()
        ->assertSee(__('categories.title'))
        ->assertSee('الإيجار');
});

test('the tree opens on its roots and no further', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->assertSee($tree['rent']->name_ar)
        ->assertSee($tree['marketing']->name_ar)
        // One level down is visible because its root is open...
        ->assertSee($tree['office']->name_ar)
        // ...and the level below that is not, because it is closed.
        ->assertDontSee($tree['parking']->name_ar);
});

test('opening a branch shows what is under it, and closing it puts it away', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->call('toggle', $tree['office']->id)
        ->assertSee($tree['parking']->name_ar)
        ->call('toggle', $tree['office']->id)
        ->assertDontSee($tree['parking']->name_ar);
});

test('expand all reaches the deepest level, and collapse all leaves the roots', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->call('expandAll')
        ->assertSee($tree['parking']->name_ar)
        ->call('collapseAll')
        ->assertSee($tree['rent']->name_ar)
        ->assertDontSee($tree['office']->name_ar);
});

test('a search finds a category three levels down and brings its branch with it', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->set('search', 'الجراج')
        // The match, and the way down to it.
        ->assertSee($tree['parking']->name_ar)
        ->assertSee($tree['office']->name_ar)
        ->assertSee($tree['rent']->name_ar)
        // Everything else is out of the way.
        ->assertDontSee($tree['marketing']->name_ar);
});

test('a category can be found by its accounting code', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->set('search', '5120')
        ->assertSee($tree['parking']->name_ar)
        ->assertDontSee($tree['marketing']->name_ar);
});

test('a search in the other language still finds the category', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->set('search', 'parking')
        ->assertSee($tree['parking']->name_ar);
});

test('the type filter keeps the branch that matches', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->set('type', ExpenseType::Fixed->value)
        ->assertSee($tree['rent']->name_ar)
        ->assertDontSee($tree['marketing']->name_ar);
});

test('the status filter shows what is over its limit', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->set('status', LimitStatus::Exceeded->value)
        ->assertSee($tree['rent']->name_ar)
        // Marketing has no limit, so it has no status to match.
        ->assertDontSee($tree['marketing']->name_ar);
});

test('a stopped category is shown, found and marked', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->call('expandAll')
        ->assertSee($tree['retired']->name_ar)
        ->assertSee(__('common.labels.inactive'))
        ->set('activity', Tree::ACTIVITY_INACTIVE)
        ->assertSee($tree['retired']->name_ar)
        ->assertDontSee($tree['parking']->name_ar);
});

test('clearing the filters brings the whole tree back', function () {
    $tree = categoryTree();

    Livewire::test(Tree::class)
        ->set('search', 'الجراج')
        ->assertDontSee($tree['marketing']->name_ar)
        ->call('clearFilters')
        ->assertSee($tree['marketing']->name_ar)
        ->assertSet('search', '');
});

test('cumulative and direct are two different readings of the same row', function () {
    $tree = categoryTree();

    // Rent itself was charged nothing: the 12,500 was filed two levels
    // down, so only the cumulative view puts it on the rent row. Read off
    // the rows rather than the markup, because the limit bar on that same
    // row quotes the figure too — and it is right to, since a limit that
    // includes children does not change with how the totals are read.
    $rentTotal = fn (array $rows): string => collect($rows)
        ->firstWhere(fn (array $row) => $row['category']->id === $tree['rent']->id)['total'];

    Livewire::test(Tree::class)
        ->assertViewHas('rows', fn (array $rows) => $rentTotal($rows) === '12500.00')
        ->assertSee(__('categories.tree.reading_rollup', ['period' => __('analytics.presets.this_month')]))
        ->set('rollup', false)
        ->assertViewHas('rows', fn (array $rows) => $rentTotal($rows) === '0.00')
        ->assertSee(__('categories.tree.reading_own', ['period' => __('analytics.presets.this_month')]));
});

test('an empty system says so, and a filter that found nothing says something else', function () {
    Livewire::test(Tree::class)
        ->assertSee(__('categories.empty.title'))
        ->assertDontSee(__('categories.empty.no_matches'));

    categoryTree();

    Livewire::test(Tree::class)
        ->set('search', 'لا يوجد بند بهذا الاسم')
        ->assertSee(__('categories.empty.no_matches'))
        ->assertDontSee(__('categories.empty.title'));
});

test('the tree costs the same number of queries however many categories it holds', function () {
    /*
    | The acceptance criterion for P6.1. Every figure on the screen is
    | fetched in bulk, so opening the whole tree asks the same questions
    | whether it holds five categories or a hundred. The cache is dropped
    | before each count so both runs are cold.
    */
    $measure = function (): int {
        Cache::flush();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Tree::class)->call('expandAll');

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    categoryTree();
    $small = $measure();

    // Twenty more roots, each with a child and a grandchild, all carrying
    // limits and expenses of their own: sixty more categories.
    for ($i = 0; $i < 20; $i++) {
        $root = ExpenseCategory::factory()->withLimits(null, 5000)->create(['sort_order' => $i]);
        $child = ExpenseCategory::factory()->childOf($root)->withLimits(null, 5000)->create();
        $leaf = ExpenseCategory::factory()->childOf($child)->withLimits(null, 5000)->create();

        Expense::factory()->for_($leaf)->of(100 + $i)->on(today())->create();
    }

    expect(ExpenseCategory::count())->toBe(65)
        ->and($measure())->toBe($small);
});
