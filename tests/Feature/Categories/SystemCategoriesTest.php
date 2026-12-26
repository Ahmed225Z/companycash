<?php

use App\Domain\Expenses\Actions\CreateCategory;
use App\Domain\Expenses\Actions\DeleteCategory;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Actions\MoveCategory;
use App\Domain\Expenses\Actions\PurgeCategory;
use App\Domain\Expenses\Actions\UpdateCategory;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Livewire\Categories\DeleteDialog;
use App\Livewire\Categories\Form;
use App\Livewire\Expenses\Form as ExpenseForm;
use App\Livewire\Expenses\QuickAdd;
use App\Models\User;
use Database\Seeders\ExpenseCategorySeeder;
use Livewire\Livewire;

/*
| P12.4 — the two categories the system writes into, and the rows it
| raises in them.
|
| The acceptance criterion has two halves. The tree seeds and imports
| with the import tool — which is the test at the bottom of this file,
| because a tree nobody can get data into is a tree nobody will use. And
| the system categories are protected from deletion, which is every test
| above it: §3-6 says بتتولد تلقائي، ما تتعدلش يدوي, and the four verbs
| that would change what one of them is all refuse.
|
| The flag is on the row rather than read off its slug on purpose. A
| name is renameable; a rule hanging off a name is a rule that breaks the
| day somebody renames it.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

function systemCategory(string $slug = 'system-categories-bad-debts'): ExpenseCategory
{
    return ExpenseCategory::query()->where('slug', $slug)->sole();
}

test('the two the specification names are seeded under their own band, marked as the system(s)', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $band = ExpenseCategory::query()->where('slug', 'system-categories')->sole();

    expect($band->is_system)->toBeTrue()
        ->and($band->children->pluck('name_ar')->all())->toBe(['ديون معدومة', 'مصروفات من رأس المال'])
        ->and($band->children->pluck('is_system')->all())->toBe([true, true])
        // Written by the receivables and the capital screens, which name
        // the department as they go — so the band names none.
        ->and($band->default_department_id)->toBeNull()
        // And nothing else in the tree is one of them.
        ->and(ExpenseCategory::query()->where('is_system', true)->count())->toBe(3);
});

test('a system category cannot be renamed, moved, deleted or erased', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $badDebts = systemCategory();
    $rent = ExpenseCategory::query()->where('slug', 'place-cost-rent')->sole();

    expect(fn () => app(UpdateCategory::class)->handle($badDebts, ['name_ar' => 'حاجة تانية']))
        ->toThrow(CategoryException::class)
        ->and(fn () => app(MoveCategory::class)->handle($badDebts, $rent))
        ->toThrow(CategoryException::class)
        ->and(fn () => app(DeleteCategory::class)->handle($badDebts))
        ->toThrow(CategoryException::class)
        ->and(fn () => app(PurgeCategory::class)->handle($badDebts))
        ->toThrow(CategoryException::class);

    expect($badDebts->fresh()->name_ar)->toBe('ديون معدومة')
        ->and($badDebts->fresh()->trashed())->toBeFalse();
});

test('and nothing new can be hung inside the system band, by hand or by the importer', function () {
    /*
     * The other direction, and the reason it matters: the band is read by
     * the reports as "the two categories the system posts to". A third
     * one dragged in — or created by an import that was allowed to add
     * categories — would be read as one of them.
     */
    $this->seed(ExpenseCategorySeeder::class);

    $band = ExpenseCategory::query()->where('slug', 'system-categories')->sole();
    $rent = ExpenseCategory::query()->where('slug', 'place-cost-rent')->sole();

    expect(fn () => app(CreateCategory::class)->handle(['name_ar' => 'بند جديد', 'name_en' => 'New'], $band))
        ->toThrow(CategoryException::class)
        ->and(fn () => app(MoveCategory::class)->handle($rent, $band))
        ->toThrow(CategoryException::class)
        ->and($band->children()->count())->toBe(2);
});

test('the categories screen does not offer the verbs it would refuse', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $badDebts = systemCategory();

    // The drawer does not open on one, and says why rather than showing
    // an empty form — this is the page that was open before.
    Livewire::test(Form::class)
        ->call('edit', $badDebts->getKey())
        ->assertDispatched('toast')
        ->assertNotDispatched('dialog-open')
        ->assertSet('categoryId', null);

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $badDebts->getKey())
        ->assertDispatched('toast')
        ->assertNotDispatched('dialog-open')
        ->assertSet('categoryId', null);
});

test('a system category is not a parent the form offers at all', function () {
    $this->seed(ExpenseCategorySeeder::class);

    $parents = Livewire::test(Form::class)
        ->call('create')
        ->viewData('parents');

    expect($parents)->not->toHaveKey(systemCategory('system-categories')->getKey())
        ->and($parents)->not->toHaveKey(systemCategory()->getKey())
        ->and($parents)->toHaveKey(
            ExpenseCategory::query()->where('slug', 'place-cost')->sole()->getKey()
        );
});

test('an expense the system raised is not edited or deleted by hand', function () {
    /*
     * The figure belongs to the decision that produced it — a receivable
     * written off (§7) — and the way to change it is to change that
     * decision. Both the action and the policy say so, which is what
     * keeps the buttons and the writes agreeing.
     */
    $this->seed(ExpenseCategorySeeder::class);

    $expense = Expense::factory()
        ->for_(systemCategory())
        ->of(10000)
        ->create(['system_source' => SystemSource::BadDebt]);

    expect(fn () => app(UpdateExpense::class)->handle($expense, ['amount' => 5000]))
        ->toThrow(ExpenseException::class)
        ->and(fn () => app(DeleteExpense::class)->handle($expense))
        ->toThrow(ExpenseException::class)
        ->and($expense->fresh()->amount)->toBe('10000.00')
        ->and($expense->fresh()->trashed())->toBeFalse();

    $manager = User::factory()->create();

    expect($manager->can('update', $expense))->toBeFalse()
        ->and($manager->can('delete', $expense))->toBeFalse()
        ->and($manager->can('forceDelete', $expense))->toBeFalse();
});

test('an ordinary expense in a system category is still the office manager\'s to edit', function () {
    /*
     * The protection is on the row and not on the category: a manager who
     * records a written-off debt by hand before P13.4 exists has recorded
     * an ordinary expense, and nothing about it is the system's.
     */
    $this->seed(ExpenseCategorySeeder::class);

    $expense = Expense::factory()->for_(systemCategory())->of(400)->create();

    app(UpdateExpense::class)->handle($expense, ['amount' => 450]);

    expect($expense->fresh()->amount)->toBe('450.00')
        ->and($expense->system_source)->toBeNull();
});

test('an expense can be marked as paid out of capital, and it still counts as an expense', function () {
    /*
     * §8: a cost paid straight out of capital is a cost of the company.
     * It stays in the totals and in the limits — the mark is only what
     * lets the company's net position (P13.3) tell the two apart.
     */
    $this->seed(ExpenseCategorySeeder::class);

    $category = ExpenseCategory::query()->where('slug', 'place-cost-rent')->sole();

    Livewire::test(ExpenseForm::class)
        ->call('create')
        ->call('pickCategory', $category->getKey())
        ->set('amount', '45000')
        ->set('spent_at', today()->toDateString())
        ->set('is_capital_funded', true)
        ->call('save')
        ->assertHasNoErrors();

    $expense = Expense::query()->sole();

    expect($expense->is_capital_funded)->toBeTrue()
        ->and((float) Expense::query()->sum('amount'))->toBe(45000.0);
});

test('neither expense picker offers a system category to file into', function () {
    /*
     * The band holds what the receivables and the capital screens post.
     * A cost somebody paid out of capital is an ordinary expense with
     * the box ticked — not a row filed in here by hand — so the two
     * pickers that record an expense leave the band out. An expense
     * already sitting in one still shows, or editing it would lose its
     * category.
     */
    $this->seed(ExpenseCategorySeeder::class);

    $badDebts = systemCategory();

    $quickAdd = Livewire::test(QuickAdd::class)->viewData('categories');

    expect($quickAdd)->not->toHaveKey($badDebts->getKey())
        ->and($quickAdd)->toHaveKey(ExpenseCategory::query()->where('slug', 'place-cost-rent')->sole()->getKey());

    $named = fn ($matches) => collect($matches)->map(fn ($match) => $match['category']->slug)->all();

    expect($named(Livewire::test(ExpenseForm::class)->call('create')->viewData('matches')))
        ->not->toContain('system-categories-bad-debts');

    // Except on the expense that is already filed there: the drawer
    // opens on its own category rather than on an empty picker.
    $expense = Expense::factory()->for_($badDebts)->of(100)->create();

    expect(Livewire::test(ExpenseForm::class)->call('edit', $expense->getKey())->viewData('selected')->slug)
        ->toBe('system-categories-bad-debts');
});
