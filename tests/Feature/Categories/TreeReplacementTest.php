<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use Illuminate\Database\Migrations\Migration;

/*
| P12.4 — the migration that replaces the tree, read against the data it
| has to carry across.
|
| This is the part of the task that is not a feature: a thousand expenses
| on this machine are standing on the generic tree, and the specification
| replaces it. So the migration is tested the way it will be run — on a
| database that holds the old categories and spending filed under them —
| rather than trusted because it reads well.
|
| What it has to get right, in the order the tests say it:
|   · spending moves to the category Appendix B names for it, and where
|     Appendix B names no line for an old one, to the band above;
|   · a category both trees keep is the same row afterwards, with its
|     expenses and its id;
|   · nothing is removed while something is still standing on it;
|   · a database that never had the old tree is left alone, because
|     that is a fresh install and the seeder plants Appendix B itself.
*/

function replacement(): Migration
{
    return require database_path(
        'migrations/2026_12_06_100001_replace_category_tree_with_appendix_b.php'
    );
}

/**
 * Enough of the starting tree for the migration to recognise it, with an
 * expense on each line.
 *
 * @return array<string, ExpenseCategory>
 */
function startingTree(): array
{
    $make = function (string $nameAr, string $nameEn, string $slug, ?ExpenseCategory $parent = null, ExpenseType $type = ExpenseType::Variable) {
        $factory = ExpenseCategory::factory()->named($nameAr, $nameEn)->ofType($type);

        return ($parent === null ? $factory : $factory->childOf($parent))->create(['slug' => $slug]);
    };

    $electricity = $make('الكهرباء', 'Electricity', 'electricity');
    $water = $make('المياه', 'Water', 'water');
    $rent = $make('الإيجار', 'Rent', 'rent');
    $miscellaneous = $make('متنوع', 'Miscellaneous', 'miscellaneous');
    $advances = $make('السلف', 'Advances', 'advances', null, ExpenseType::Advance);
    $hossam = $make('حسام', 'Hossam', 'advances-hossam', $advances, ExpenseType::Advance);

    foreach ([$electricity, $water, $rent, $miscellaneous, $hossam] as $category) {
        Expense::factory()->for_($category)->of(1000)->create();
    }

    return compact('electricity', 'water', 'rent', 'miscellaneous', 'advances', 'hossam');
}

function filedUnderSlug(string $slug): int
{
    return Expense::query()->whereRelation('category', 'slug', $slug)->count();
}

test('the spending moves to the line Appendix B names for it, or to the band where it names none', function () {
    startingTree();

    replacement()->up();

    expect(filedUnderSlug('place-cost-electricity'))->toBe(1)
        ->and(filedUnderSlug('place-cost-rent'))->toBe(1)
        ->and(filedUnderSlug('administrative-expenses-sundries'))->toBe(1)
        // Water: a cost of the place that the specification does not break
        // out, so it goes on the band itself rather than on whichever line
        // was nearest.
        ->and(filedUnderSlug('place-cost'))->toBe(1)
        // Nothing was lost and nothing was invented on the way.
        ->and(Expense::count())->toBe(5)
        ->and(Expense::query()->whereNull('expense_category_id')->count())->toBe(0);
});

test('a category both trees keep is the same row afterwards, with its expenses and its id', function () {
    /*
     * Appendix B keeps the advances with a line per employee, so there is
     * nothing to re-file: the row is renamed in place. Which also means
     * its limits, its code and everything pointing at it survive — a
     * re-file would have been a worse answer to the same question.
     */
    $tree = startingTree();

    replacement()->up();

    $advances = ExpenseCategory::query()->where('slug', 'advances')->sole();
    $hossam = ExpenseCategory::query()->where('slug', 'advances-hossam')->sole();

    expect($advances->getKey())->toBe($tree['advances']->getKey())
        ->and($hossam->getKey())->toBe($tree['hossam']->getKey())
        ->and($hossam->parent_id)->toBe($advances->getKey())
        ->and($hossam->expenses()->count())->toBe(1)
        ->and($advances->type)->toBe(ExpenseType::Advance);
});

test('the categories the specification drops are taken out of the tree', function () {
    startingTree();

    replacement()->up();

    expect(ExpenseCategory::withTrashed()->whereIn('slug', ['electricity', 'water', 'rent', 'miscellaneous'])->count())
        ->toBe(0)
        // And what stands in their place is Appendix B, whole.
        ->and(ExpenseCategory::query()->roots()->count())->toBe(12)
        ->and(ExpenseCategory::query()->where('is_system', true)->count())->toBe(3);
});

test('a category somebody added by hand is not this migration to delete', function () {
    /*
     * A line under "متنوع" that was never in the starting tree has an
     * owner, and it is not the specification. The band it hangs off is
     * deactivated instead of deleted: out of the pickers, still there to
     * be looked at and moved.
     */
    $tree = startingTree();

    $mine = ExpenseCategory::factory()
        ->named('حاجة بتاعتي', 'Mine')
        ->childOf($tree['miscellaneous'])
        ->create();

    Expense::factory()->for_($mine)->of(250)->create();

    replacement()->up();

    $miscellaneous = ExpenseCategory::query()->where('slug', 'miscellaneous')->sole();

    expect($miscellaneous->is_active)->toBeFalse()
        ->and($mine->fresh()->parent_id)->toBe($miscellaneous->getKey())
        ->and($mine->fresh()->expenses()->count())->toBe(1)
        // Its own expense still left, though: that one was the starting
        // tree's and had a name in Appendix B to go to.
        ->and($miscellaneous->expenses()->count())->toBe(0);
});

test('a database that never had the starting tree is left exactly as it is', function () {
    /*
     * A fresh install: the migrations run on an empty table and the
     * seeder plants Appendix B itself. A migration that planted it here
     * as well would collide with the seeder on the first slug they share.
     */
    $mine = ExpenseCategory::factory()->named('بندي', 'Mine')->create();

    replacement()->up();

    expect(ExpenseCategory::count())->toBe(1)
        ->and(ExpenseCategory::query()->sole()->getKey())->toBe($mine->getKey());
});

test('running it twice changes nothing the second time', function () {
    startingTree();

    replacement()->up();

    $categories = ExpenseCategory::count();
    $expenses = Expense::query()->pluck('expense_category_id', 'id')->all();

    replacement()->up();

    expect(ExpenseCategory::count())->toBe($categories)
        ->and(Expense::query()->pluck('expense_category_id', 'id')->all())->toBe($expenses);
});
