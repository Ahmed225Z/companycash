<?php

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Categories\Tree;
use App\Livewire\Expenses\DeleteDialog;
use App\Livewire\Expenses\Form;
use App\Livewire\Expenses\QuickAdd;
use App\Livewire\Expenses\Table;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| P6.5 — recording an expense, editing it, deleting it, bringing it back.
|
| The form writes nothing itself: CreateExpense and UpdateExpense own the
| currency default, the activity trail and the limit reading. So what is
| tested here is the form's own share of the work — that the right fields
| reach the action, that an amount nobody can save is shown against the
| field rather than thrown, that the category picker finds a person two
| levels down the tree, and that a receipt lands on the private disk and
| nowhere else.
|
| The last test is the acceptance criterion written out: an advance filed
| against a person, and the figures — the person's and the parent's —
| moving the moment it is saved, with nothing reloaded.
*/

beforeEach(function () {
    app()->setLocale('ar');

    // Recording an expense is a permission since P12.1, and the forms
    // below ask for it before they write anything: a manager drives them
    // here, which is what every one of these tests meant all along.
    $this->actingAs(User::factory()->create());
});

/**
 * Advances, a person under it, and a second branch to file nothing under.
 *
 * @return array<string, ExpenseCategory>
 */
function expenseForm(): array
{
    $advances = ExpenseCategory::factory()
        ->named('السلف', 'Advances')
        ->ofType(ExpenseType::Advance)
        ->create(['code' => '5100']);

    $ahmed = ExpenseCategory::factory()
        ->named('أحمد أشرف', 'Ahmed Ashraf')
        ->ofType(ExpenseType::Advance)
        ->childOf($advances)
        ->create();

    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    return compact('advances', 'ahmed', 'rent');
}

test('an expense is recorded with the fields the form collected', function () {
    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create')
        ->call('pickCategory', $tree['ahmed']->id)
        ->set('amount', '2500')
        ->set('spent_at', '2026-10-20')
        ->set('title', 'سلفة أكتوبر')
        ->set('beneficiary', 'أحمد أشرف')
        ->set('account_id', (string) Account::query()->where('slug', 'cash')->value('id'))
        ->set('reference', 'RC-1200')
        ->set('notes', 'سلفة على حساب المرتب')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('expenses-changed')
        ->assertDispatched('dialog-close', name: Form::DIALOG);

    $expense = Expense::sole();

    expect($expense->expense_category_id)->toBe($tree['ahmed']->id)
        ->and($expense->amount)->toBe('2500.00')
        ->and($expense->spent_at->toDateString())->toBe('2026-10-20')
        ->and($expense->title)->toBe('سلفة أكتوبر')
        ->and($expense->beneficiary)->toBe('أحمد أشرف')
        ->and($expense->account->slug)->toBe('cash')
        ->and($expense->reference)->toBe('RC-1200')
        // The action's business, not the form's — but an expense with no
        // currency is not saved at all.
        ->and($expense->currency)->toBe('EGP')
        ->and($expense->attachment_path)->toBeNull();
});

test('the form opens on today, and on the category it was handed', function () {
    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['ahmed']->id)
        ->assertSet('expense_category_id', (string) $tree['ahmed']->id)
        ->assertSet('spent_at', today()->toDateString())
        ->assertDispatched('dialog-open', name: Form::DIALOG);
});

test('a description left empty is no description, not an empty one', function () {
    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->call('save')
        ->assertHasNoErrors();

    expect(Expense::sole()->title)->toBeNull();
});

test('the picker finds a person by the branch above them', function () {
    $tree = expenseForm();

    // "advances" matches nothing in the child's own name: it is the parent
    // above it that the search ran over.
    Livewire::test(Form::class)
        ->call('create')
        ->set('categoryQuery', 'advances')
        ->assertViewHas('matches', fn ($matches) => $matches
            ->pluck('category.id')
            ->contains($tree['ahmed']->id))
        ->assertViewHas('matches', fn ($matches) => ! $matches
            ->pluck('category.id')
            ->contains($tree['rent']->id));
});

test('the picker finds a category by its code', function () {
    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create')
        ->set('categoryQuery', '5100')
        ->assertViewHas('matches', fn ($matches) => $matches->pluck('category.id')->all() === [
            $tree['advances']->id,
        ]);
});

test('a search that matches nothing says so instead of offering the tree', function () {
    expenseForm();

    Livewire::test(Form::class)
        ->call('create')
        ->set('categoryQuery', 'لا يوجد بند بهذا الاسم')
        ->assertViewHas('matches', fn ($matches) => $matches->isEmpty())
        ->assertSee(__('expenses.picker.empty'));
});

test('a stopped category is not offered, but the one being edited still is', function () {
    $stopped = ExpenseCategory::factory()->named('بند موقوف', 'Stopped')->inactive()->create();

    // Charged while it was running: the expense is still there afterwards.
    $expense = Expense::factory()->for_($stopped)->of(400)->on(today())->create();

    Livewire::test(Form::class)
        ->call('create')
        ->assertViewHas('matches', fn ($matches) => $matches->isEmpty());

    Livewire::test(Form::class)
        ->call('edit', $expense->id)
        ->assertViewHas('selected', fn (?ExpenseCategory $selected) => $selected?->is($stopped));
});

test('an amount of zero is refused on the field, and nothing is written', function () {
    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '0')
        ->call('save')
        ->assertHasErrors(['amount'])
        ->assertNotDispatched('expenses-changed');

    expect(Expense::count())->toBe(0);
});

test('an expense with no category is refused on the field', function () {
    expenseForm();

    Livewire::test(Form::class)
        ->call('create')
        ->set('amount', '120')
        ->call('save')
        ->assertHasErrors(['expense_category_id']);

    expect(Expense::count())->toBe(0);
});

test('editing rewrites the fields and can move the expense to another category', function () {
    $tree = expenseForm();

    $expense = Expense::factory()->for_($tree['rent'])->of(900)->on('2026-09-01')->create([
        'title' => 'إيجار سبتمبر',
    ]);

    Livewire::test(Form::class)
        ->call('edit', $expense->id)
        ->assertSet('amount', '900.00')
        ->assertSet('title', 'إيجار سبتمبر')
        ->assertSet('spent_at', '2026-09-01')
        ->set('amount', '1100')
        ->call('pickCategory', $tree['ahmed']->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('expenses-changed');

    $expense->refresh();

    expect($expense->amount)->toBe('1100.00')
        ->and($expense->expense_category_id)->toBe($tree['ahmed']->id)
        ->and(Expense::count())->toBe(1);
});

test('save and add another keeps what a run of receipts shares and clears the rest', function () {
    $tree = expenseForm();

    $form = Livewire::test(Form::class)
        ->call('create', $tree['ahmed']->id)
        ->set('spent_at', '2026-10-20')
        ->set('beneficiary', 'أحمد أشرف')
        ->set('account_id', (string) Account::query()->where('slug', 'bank')->value('id'))
        ->set('amount', '300')
        ->set('reference', 'RC-1')
        ->call('saveAndNew')
        ->assertHasNoErrors()
        // The drawer stays open: that is the whole point of the button.
        ->assertNotDispatched('dialog-close')
        ->assertSet('expense_category_id', (string) $tree['ahmed']->id)
        ->assertSet('spent_at', '2026-10-20')
        ->assertSet('beneficiary', 'أحمد أشرف')
        // The account is one of the things a run of receipts shares.
        ->assertSet('account_id', (string) Account::query()->where('slug', 'bank')->value('id'))
        ->assertSet('amount', null)
        ->assertSet('reference', null)
        // And the next one is a new expense, not an edit of the first.
        ->assertSet('expenseId', null);

    $form->set('amount', '450')->call('save')->assertHasNoErrors();

    expect(Expense::count())->toBe(2)
        ->and(Expense::pluck('amount')->all())->toBe(['300.00', '450.00'])
        ->and(Expense::pluck('beneficiary')->unique()->all())->toBe(['أحمد أشرف']);
});

test('a receipt is stored on the private disk and the path lands on the row', function () {
    Storage::fake(Form::DISK);

    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->set('attachment', UploadedFile::fake()->image('receipt.png'))
        ->call('save')
        ->assertHasNoErrors();

    $path = Expense::sole()->attachment_path;

    expect($path)->toStartWith(Form::DIRECTORY.'/')
        ->and(Storage::disk(Form::DISK)->exists($path))->toBeTrue();
});

test('a file of the wrong kind or the wrong size is refused', function () {
    Storage::fake(Form::DISK);

    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->set('attachment', UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))
        ->call('save')
        ->assertHasErrors(['attachment']);

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->set('attachment', UploadedFile::fake()->image('huge.png')->size(Form::MAX_KILOBYTES + 1))
        ->call('save')
        ->assertHasErrors(['attachment']);

    expect(Expense::count())->toBe(0);
});

test('replacing a receipt deletes the one it replaced', function () {
    Storage::fake(Form::DISK);

    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->set('attachment', UploadedFile::fake()->image('first.png'))
        ->call('save');

    $first = Expense::sole()->attachment_path;

    Livewire::test(Form::class)
        ->call('edit', Expense::sole()->id)
        ->set('attachment', UploadedFile::fake()->image('second.png'))
        ->call('save')
        ->assertHasNoErrors();

    $second = Expense::sole()->attachment_path;

    expect($second)->not->toBe($first)
        ->and(Storage::disk(Form::DISK)->exists($second))->toBeTrue()
        // Nothing points at the old file any more, so it is not kept.
        ->and(Storage::disk(Form::DISK)->exists($first))->toBeFalse();
});

test('removing a receipt clears the column and the file, but only on save', function () {
    Storage::fake(Form::DISK);

    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->set('attachment', UploadedFile::fake()->image('receipt.png'))
        ->call('save');

    $path = Expense::sole()->attachment_path;

    // Removed and then abandoned: the file is still there.
    Livewire::test(Form::class)
        ->call('edit', Expense::sole()->id)
        ->call('removeAttachment');

    expect(Storage::disk(Form::DISK)->exists($path))->toBeTrue();

    Livewire::test(Form::class)
        ->call('edit', Expense::sole()->id)
        ->call('removeAttachment')
        ->call('save')
        ->assertHasNoErrors();

    expect(Expense::sole()->attachment_path)->toBeNull()
        ->and(Storage::disk(Form::DISK)->exists($path))->toBeFalse();
});

test('an attachment is read through the login and nowhere else', function () {
    Storage::fake(Form::DISK);

    $tree = expenseForm();

    Livewire::test(Form::class)
        ->call('create', $tree['rent']->id)
        ->set('amount', '900')
        ->set('attachment', UploadedFile::fake()->image('receipt.png'))
        ->call('save');

    $expense = Expense::sole();

    // Signed out on purpose: the form above needed somebody signed in to
    // record the expense at all (P12.1), and the claim here is about what
    // a stranger gets.
    auth()->logout();

    $this->get(route('expenses.attachment', $expense->id))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.attachment', $expense->id))
        ->assertOk();

    // And a salesperson is not "somebody signed in" for this: a receipt
    // is part of a movement, and movements are not theirs to read.
    $this->actingAs(User::factory()->sales()->create())
        ->get(route('expenses.attachment', $expense->id))
        ->assertForbidden();
});

test('an expense with no attachment has nothing to serve', function () {
    $tree = expenseForm();

    $expense = Expense::factory()->for_($tree['rent'])->create();

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.attachment', $expense->id))
        ->assertNotFound();
});

test('the quick row writes an expense from three fields and keeps the two that repeat', function () {
    $tree = expenseForm();

    Livewire::test(QuickAdd::class, ['row' => true])
        ->assertSet('spent_at', today()->toDateString())
        ->set('expense_category_id', (string) $tree['ahmed']->id)
        ->set('spent_at', '2026-10-18')
        ->set('amount', '750')
        ->call('add')
        ->assertHasNoErrors()
        ->assertDispatched('expenses-changed')
        // The figure belonged to the expense just saved; the category and
        // the day are what the next receipt in the stack shares with it.
        ->assertSet('amount', null)
        ->assertSet('expense_category_id', (string) $tree['ahmed']->id)
        ->assertSet('spent_at', '2026-10-18');

    $expense = Expense::sole();

    expect($expense->amount)->toBe('750.00')
        ->and($expense->expense_category_id)->toBe($tree['ahmed']->id)
        ->and($expense->spent_at->toDateString())->toBe('2026-10-18')
        ->and($expense->title)->toBeNull();
});

test('the quick row refuses an expense with no category or no amount', function () {
    expenseForm();

    Livewire::test(QuickAdd::class)
        ->set('amount', '750')
        ->call('add')
        ->assertHasErrors(['expense_category_id']);

    expect(Expense::count())->toBe(0);
});

test('the quick row only offers categories that are still active', function () {
    $tree = expenseForm();

    ExpenseCategory::factory()->named('بند موقوف', 'Stopped')->inactive()->create();

    Livewire::test(QuickAdd::class)
        ->assertViewHas('categories', function (array $categories) use ($tree) {
            $offered = array_keys($categories);
            sort($offered);

            $active = [$tree['advances']->id, $tree['ahmed']->id, $tree['rent']->id];
            sort($active);

            return $offered === $active;
        });
});

test('the quick row hands what has been typed over to the drawer', function () {
    $tree = expenseForm();

    Livewire::test(QuickAdd::class)
        ->set('expense_category_id', (string) $tree['ahmed']->id)
        ->set('spent_at', '2026-10-18')
        ->call('expand')
        ->assertDispatched('expense-create', category: $tree['ahmed']->id, date: '2026-10-18');
});

test('deleting an expense is soft, and the dialog shows what is about to go', function () {
    $tree = expenseForm();

    $expense = Expense::factory()->for_($tree['ahmed'])->of(500)->on(today())->create([
        'title' => 'سلفة',
    ]);

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $expense->id)
        ->assertDispatched('dialog-open', name: DeleteDialog::DIALOG)
        ->assertSee($tree['ahmed']->name_ar)
        ->assertSee(__('expenses.messages.confirm_delete'))
        ->call('delete')
        ->assertDispatched('expense-deleted', expense: $expense->id)
        ->assertDispatched('expenses-changed');

    expect($expense->fresh()->trashed())->toBeTrue()
        ->and(Expense::count())->toBe(0)
        ->and(Expense::withTrashed()->count())->toBe(1);
});

test('the table offers the way back, and the restore brings the total with it', function () {
    $tree = expenseForm();

    $expense = Expense::factory()->for_($tree['ahmed'])->of(500)->on(today())->create();

    Livewire::test(DeleteDialog::class)->call('confirm', $expense->id)->call('delete');

    $table = Livewire::test(Table::class)
        // The row is gone and so is its money.
        ->assertViewHas('total', '0.00')
        ->dispatch('expense-deleted', expense: $expense->id)
        ->assertSee(__('common.actions.restore'))
        ->call('restoreDeleted')
        ->assertDispatched('toast');

    expect($expense->fresh()->trashed())->toBeFalse();

    $table->assertViewHas('total', '500.00')
        // The banner goes away with the thing it was offering.
        ->assertViewHas('deleted', null);
});

test('an advance against a person, and the figures moving the moment it is saved', function () {
    /*
    | The acceptance criterion for P6.5: after a save, the category's own
    | total and its parent's are right — and the screen that was already
    | open picks them up from the event, with nothing reloaded.
    */
    $tree = expenseForm();

    $table = Livewire::test(Table::class)->assertViewHas('total', '0.00');

    Livewire::test(Form::class)
        ->call('create', $tree['ahmed']->id)
        ->set('amount', '2500')
        ->set('spent_at', today()->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    // The table was rendered before the expense existed; the event is all
    // it gets, and it is enough.
    $table->dispatch('expenses-changed', expense: Expense::sole()->id)
        ->assertViewHas('total', '2500.00');

    // And the money is in the person's row and in Advances above it.
    Livewire::test(Tree::class)->assertViewHas('rows', function (array $rows) use ($tree) {
        $byId = collect($rows)->keyBy(fn (array $row) => $row['category']->id);

        return $byId[$tree['ahmed']->id]['total'] === '2500.00'
            && $byId[$tree['advances']->id]['total'] === '2500.00';
    });
});
