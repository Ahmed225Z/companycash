<?php

use App\Domain\Expenses\Actions\DeleteCategory;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Actions\PurgeCategory;
use App\Domain\Expenses\Actions\RestoreExpense;
use App\Domain\Expenses\Enums\CategoryDeletionStrategy;
use App\Domain\Expenses\Exceptions\TrashException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Trash\Bin;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| P6.7 — the trash, and what data safety actually means here.
|
| The acceptance criterion is a negative one and it is the first test:
| what is in the trash is in no total, no count and no breakdown. The
| restore is the other half of the same sentence — the figure that went
| away comes back exactly as it was, not as a new row.
|
| The rest is about the only operation in the system that destroys
| something. It is asked for twice, it refuses to pull a category out
| from under its spending or its branch, and it takes the receipt off
| the disk with the row, because a permanent delete that leaves the
| invoice behind has not deleted anything.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->actingAs(User::factory()->create(['name' => 'أحمد أشرف']));
});

/**
 * A category with spending under it, and nothing deleted yet.
 *
 * @return array{category: ExpenseCategory, expense: Expense}
 */
function trashFixture(float $amount = 1200): array
{
    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    return [
        'category' => $category,
        'expense' => Expense::factory()->for_($category)->of($amount)->on(today())->create(),
    ];
}

test('a deleted expense leaves every figure, and comes back to all of them', function () {
    /*
    | The acceptance test, written out. 1,200 spent today: the month
    | reads 1,200, the trash is empty. Delete it and the month reads
    | nothing while the row waits in the trash with its figure intact.
    | Restore it and the month reads 1,200 again — the same row, not a
    | second one.
    */
    ['expense' => $expense] = trashFixture(1200);

    $month = fn (): array => [
        (float) app(AnalyticsService::class)->thisMonth()->value,
        app(AnalyticsService::class)->thisMonth()->count,
    ];

    expect($month())->toBe([1200.0, 1]);

    app(DeleteExpense::class)->handle($expense);
    Cache::flush();

    expect($month())->toBe([0.0, 0])
        ->and(Expense::count())->toBe(0)
        ->and(Expense::onlyTrashed()->count())->toBe(1);

    Livewire::test(Bin::class)
        ->assertSee(money(1200))
        ->call('restore', $expense->id);

    Cache::flush();

    expect($month())->toBe([1200.0, 1])
        ->and(Expense::count())->toBe(1)
        ->and(Expense::find($expense->id)->amount)->toBe('1200.00');
});

test('each tab reads only its own side, and says who deleted what and when', function () {
    ['category' => $category, 'expense' => $expense] = trashFixture();

    $stationery = ExpenseCategory::factory()->named('قرطاسية', 'Stationery')->create();

    app(DeleteExpense::class)->handle($expense);
    app(DeleteCategory::class)->handle($stationery);

    // The expenses tab: the expense, filed under a category that is still
    // very much alive, and the name of whoever deleted it.
    Livewire::test(Bin::class)
        ->assertSee($category->name)
        ->assertSee('أحمد أشرف')
        ->assertSee(Format::dateTime($expense->fresh()->deleted_at))
        ->assertDontSee($stationery->name);

    Livewire::test(Bin::class)
        ->set('tab', 'categories')
        ->assertSee($stationery->name)
        ->assertSee('أحمد أشرف')
        ->assertDontSee($category->name);
});

test('a branch deleted together is named row by row in the trail', function () {
    /*
    | A child swept along with its parent was deleted by somebody too, and
    | the trash screen says so on both rows rather than leaving the child
    | anonymous.
    */
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $office = ExpenseCategory::factory()->named('مكتب القاهرة', 'Cairo office')->childOf($rent)->create();

    app(DeleteCategory::class)->handle($rent, CategoryDeletionStrategy::DeleteBranch);

    expect(ExpenseCategory::onlyTrashed()->count())->toBe(2);

    $named = DB::table('activity_logs')
        ->where('action', 'deleted')
        ->where('subject_type', 'expense_category')
        ->pluck('subject_id')
        ->map(fn ($id) => (int) $id)
        ->all();

    expect($named)->toContain($rent->id)
        ->and($named)->toContain($office->id);

    Livewire::test(Bin::class)
        ->set('tab', 'categories')
        ->assertSee($office->name)
        ->assertDontSee(__('trash.unknown_hand'));
});

test('rows are restored in a batch, and the ticks let go of what came back', function () {
    $category = ExpenseCategory::factory()->create();

    $expenses = Expense::factory()->count(3)->for_($category)->on(today())->create();

    foreach ($expenses as $expense) {
        app(DeleteExpense::class)->handle($expense);
    }

    Livewire::test(Bin::class)
        ->set('selected', $expenses->modelKeys())
        ->call('restoreSelected')
        ->assertSet('selected', []);

    expect(Expense::count())->toBe(3)
        ->and(Expense::onlyTrashed()->count())->toBe(0);
});

test('an expense cannot come back before the category it is filed under', function () {
    ['category' => $category, 'expense' => $expense] = trashFixture();

    app(DeleteExpense::class)->handle($expense);
    app(DeleteCategory::class)->handle($category);

    // Said on the row, so the button is not there to be clicked...
    Livewire::test(Bin::class)->assertSee(__('trash.reasons.category_trashed'));

    // ...and said again by the action, which is where the rule lives.
    expect(fn () => app(RestoreExpense::class)->handle($expense->fresh()))
        ->toThrow(TrashException::class, __('trash.errors.category_trashed'));

    expect(Expense::onlyTrashed()->count())->toBe(1);

    // The category first, and then the expense can follow it out.
    Livewire::test(Bin::class)
        ->set('tab', 'categories')
        ->call('restore', $category->id);

    Livewire::test(Bin::class)->call('restore', $expense->id);

    expect(Expense::count())->toBe(1);
});

test('a permanent delete is refused until it is acknowledged', function () {
    ['expense' => $expense] = trashFixture();

    app(DeleteExpense::class)->handle($expense);

    // The dialog opened, and answering it without the acknowledgement
    // does nothing at all — the second answer is a rule, not a hint.
    Livewire::test(Bin::class)
        ->call('confirmPurge', $expense->id)
        ->assertSet('purging', [$expense->id])
        ->assertSet('acknowledged', false)
        ->call('purge')
        ->assertSet('purging', [$expense->id]);

    expect(Expense::onlyTrashed()->count())->toBe(1);

    Livewire::test(Bin::class)
        ->call('confirmPurge', $expense->id)
        ->set('acknowledged', true)
        ->call('purge');

    expect(Expense::withTrashed()->count())->toBe(0);
});

test('erasing an expense takes its receipt off the disk, and leaves the trail behind', function () {
    Storage::fake(Expense::ATTACHMENT_DISK);

    $category = ExpenseCategory::factory()->create();

    $path = Expense::ATTACHMENT_DIRECTORY.'/receipt.pdf';
    Storage::disk(Expense::ATTACHMENT_DISK)->put($path, 'invoice');

    $expense = Expense::factory()->for_($category)->of(900)->on(today())->create([
        'attachment_path' => $path,
    ]);

    app(DeleteExpense::class)->handle($expense);

    Livewire::test(Bin::class)
        ->call('confirmPurge', $expense->id)
        ->set('acknowledged', true)
        ->call('purge');

    expect(Expense::withTrashed()->count())->toBe(0)
        ->and(Storage::disk(Expense::ATTACHMENT_DISK)->exists($path))->toBeFalse()
        // The line outlives the row it points at: a record of a deletion
        // that is deleted with it records nothing.
        ->and(DB::table('activity_logs')
            ->where('subject_type', 'expense')
            ->where('subject_id', $expense->id)
            ->where('action', 'deleted')
            ->count())->toBe(2);
});

test('a category is never erased from under its spending or its branch', function () {
    ['category' => $category, 'expense' => $expense] = trashFixture();

    $child = ExpenseCategory::factory()->named('مكتب', 'Office')->childOf($category)->create();

    app(DeleteCategory::class)->handle($category, CategoryDeletionStrategy::DeleteBranch);

    $screen = Livewire::test(Bin::class)->set('tab', 'categories');

    $screen->assertSee(__('trash.reasons.expenses'))
        ->assertSee(__('trash.reasons.branch'));

    // Asked for anyway, nothing is erased and the dialog does not open.
    $screen->call('confirmPurge', $category->id)->assertSet('purging', []);

    expect(fn () => app(PurgeCategory::class)->handle($category->fresh()))
        ->toThrow(TrashException::class);

    expect(ExpenseCategory::withTrashed()->count())->toBe(2);

    // Bottom-up, it goes: the leaf has neither spending nor children.
    $screen->call('confirmPurge', $child->id)
        ->set('acknowledged', true)
        ->call('purge');

    expect(ExpenseCategory::withTrashed()->count())->toBe(1);

    // And the parent still cannot, because the expense is still filed
    // against it — in the trash or not.
    app(DeleteExpense::class)->handle($expense);

    expect(app(PurgeCategory::class)->blockers($category->fresh()))->toBe(['expenses']);
});

test('the trash costs the same number of queries however much it holds', function () {
    /*
    | The sixth guard, and the same rule as the other screens: every
    | question this page asks — who deleted these, what they are filed
    | under, what still points at them — is asked once for the page, not
    | once per row.
    */
    $measure = function (string $tab): int {
        Cache::flush();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        Livewire::test(Bin::class)->set('tab', $tab);

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $category = ExpenseCategory::factory()->create();

    Expense::factory()->count(4)->for_($category)->on(today())->create()
        ->each(fn (Expense $expense) => app(DeleteExpense::class)->handle($expense));

    ExpenseCategory::factory()->count(4)->create()
        ->each(fn (ExpenseCategory $one) => app(DeleteCategory::class)->handle($one));

    $expenses = $measure('expenses');
    $categories = $measure('categories');

    Expense::factory()->count(100)->for_($category)->on(today())->create()
        ->each(fn (Expense $expense) => app(DeleteExpense::class)->handle($expense));

    ExpenseCategory::factory()->count(100)->create()
        ->each(fn (ExpenseCategory $one) => app(DeleteCategory::class)->handle($one));

    expect(Expense::onlyTrashed()->count())->toBe(104)
        ->and(ExpenseCategory::onlyTrashed()->count())->toBe(104)
        ->and($measure('expenses'))->toBe($expenses)
        ->and($measure('categories'))->toBe($categories);
});

test('the screen is behind the login, and reachable from every other one', function () {
    auth()->logout();

    $this->get(route('trash.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('trash.index'))
        ->assertOk()
        ->assertSee(__('trash.title'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('trash.index'));
});
