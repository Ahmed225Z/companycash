<?php

use App\Backups\Backup;
use App\Backups\Restore;
use App\Domain\Approvals\Actions\ApproveMovement;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryAnalytics;
use App\Domain\Expenses\Services\ExpenseCalculator;
use App\Domain\Expenses\Services\PatternAnalytics;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Actions\UpdateIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Actions\LockPeriod;
use App\Domain\Periods\Actions\UnlockPeriod;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Imports\CategoryResolver;
use App\Imports\Field;
use App\Imports\Mapping;
use App\Imports\RowParser;
use App\Imports\Table;
use App\Livewire\Approvals\Queue;
use App\Livewire\Expenses\DeleteDialog;
use App\Livewire\Expenses\Form as ExpenseForm;
use App\Livewire\Expenses\QuickAdd;
use App\Livewire\Expenses\Table as ExpenseTable;
use App\Livewire\Income\Form as IncomeForm;
use App\Livewire\Income\Table as IncomeTable;
use App\Livewire\Periods\Table as PeriodsTable;
use App\Livewire\Trash\Bin;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.11 — approval, and closing a month
|--------------------------------------------------------------------------
|
| The two acceptance criteria come first, word for word from §15:
|
|  5. fifteen thousand with approval on at ten thousand is "waiting for
|     approval" and in no figure until the manager approves it;
|  6. the office manager editing in a closed month is refused, and the manager
|     may with a mandatory reason that is in the change log.
|
| Then the ways around each of them.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-23 10:00:00');

    app()->setLocale('ar');

    $this->manager = User::factory()->manager()->create();
    $this->officeManager = User::factory()->officeManager()->create();
    $this->client = Client::factory()->create(['name' => 'عميل أ']);

    $this->actingAs($this->manager);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function collection(array $overrides = [], ?string $reason = null): IncomeEntry
{
    return app(RecordIncome::class)->handle($overrides + [
        'collected_at' => '2026-12-10',
        'client_id' => test()->client->getKey(),
        'service_id' => Service::query()->where('code', 'development')->value('id'),
        'description' => 'موقع',
        'amount' => '15000',
    ], [], $reason);
}

function novemberExpense(): Expense
{
    return Expense::factory()->create(['spent_at' => '2026-11-28', 'amount' => '500.00']);
}

function approvalAbove(string $amount, string $from = '2026-01-01'): void
{
    app(RecordSettingValue::class)->handle('approval_required_above', $amount, $from);
}

function expenseApprovalAbove(string $amount, string $from = '2026-01-01'): void
{
    app(RecordSettingValue::class)->handle('expense_approval_required_above', $amount, $from);
}

/**
 * @param  array<string, mixed>  $extra
 */
function paidOut(string $amount, string $on = '2026-12-10', array $extra = []): Expense
{
    return app(CreateExpense::class)->handle($extra + [
        'expense_category_id' => ExpenseCategory::query()->whereNotNull('default_department_id')->value('id')
            ?? ExpenseCategory::factory()->create()->getKey(),
        'amount' => $amount,
        'spent_at' => $on,
        'beneficiary' => 'مورّد',
    ])->expense;
}

function closeNovember(): PeriodLock
{
    return app(LockPeriod::class)->handle('2026-11-01');
}

/* ---- §15-5: approval ---------------------------------------------- */

test('fifteen thousand over a ten thousand threshold waits, and counts once the manager approves it (§15-5)', function () {
    approvalAbove('10000');

    $this->actingAs($this->officeManager);

    Livewire::test(IncomeForm::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('service_id', (string) Service::query()->where('code', 'development')->value('id'))
        ->set('description', 'موقع')
        ->set('amount', '15000')
        ->assertSee(__('income.summary.approval'))
        ->call('save')
        ->assertHasNoErrors();

    $entry = IncomeEntry::query()->sole();

    expect($entry->status)->toBe(ApprovalStatus::Draft)
        ->and(IncomeEntry::query()->approved()->sum('net_egp'))->toEqual(0);

    // On the list with its badge, and in none of the totals over it.
    Livewire::test(IncomeTable::class)
        ->assertSee(ApprovalStatus::Draft->label())
        ->assertSee(__('income.totals', ['amount' => money('0'), 'costs' => money('0'), 'net' => money('0')]));

    $this->actingAs($this->manager);

    Livewire::test(IncomeTable::class)
        ->call('approve', $entry->getKey())
        ->assertSee(__('income.totals', ['amount' => money('15000'), 'costs' => money('0'), 'net' => money('15000')]));

    expect($entry->fresh()->status)->toBe(ApprovalStatus::Approved)
        ->and(DB::table('activity_logs')->where('subject_type', 'income_entry')->where('action', 'updated')->sole())
        ->user_id->toBe($this->manager->getKey())
        ->new_values->toContain('"status":"approved"', '"approved_by":'.$this->manager->getKey());
});

test('nothing waits with approval off, at the threshold itself, or before the day it was switched on', function () {
    expect(collection()->status)->toBe(ApprovalStatus::Approved);

    approvalAbove('10000', '2026-12-01');

    $this->actingAs($this->officeManager);

    expect(collection(['amount' => '10000'])->status)->toBe(ApprovalStatus::Approved)
        ->and(collection(['amount' => '10000.01'])->status)->toBe(ApprovalStatus::Draft)
        ->and(collection(['collected_at' => '2026-11-10'])->status)->toBe(ApprovalStatus::Approved);
});

test('the threshold is read in pounds whatever the client paid in', function () {
    approvalAbove('10000');
    $this->actingAs($this->officeManager);

    expect(collection(['amount' => '1000', 'currency' => 'USD', 'fx_rate' => '50'])->status)
        ->toBe(ApprovalStatus::Draft);
});

test('the office manager approves what somebody else filed and never their own (§15-10)', function () {
    approvalAbove('10000');

    $this->actingAs(User::factory()->officeManager()->create());
    $theirs = collection();

    $this->actingAs($this->officeManager);
    $own = collection();

    expect($this->officeManager->can('approve', $theirs))->toBeTrue()
        ->and($this->officeManager->can('approve', $own))->toBeFalse()
        ->and($this->manager->can('approve', $own))->toBeTrue();

    Livewire::test(IncomeTable::class)->call('approve', $own->getKey())->assertForbidden();

    // The approval screen lists what the button would answer: theirs, and
    // a line saying one of one's own is waiting on somebody else.
    Livewire::test(Queue::class)
        ->assertSeeHtml('approveIncome('.$theirs->getKey().')')
        ->assertDontSeeHtml('approveIncome('.$own->getKey().')')
        ->assertSee(trans_choice('approvals.elsewhere', 1))
        ->call('approveIncome', $own->getKey())
        ->assertForbidden();

    $this->actingAs($this->manager);

    Livewire::test(Queue::class)
        ->assertSeeHtml('approveIncome('.$own->getKey().')')
        ->call('approveIncome', $own->getKey());

    expect($own->fresh())
        ->status->toBe(ApprovalStatus::Approved)
        ->approved_by->toBe($this->manager->getKey())
        ->approved_at->not->toBeNull();

    // Editing somebody else's makes it one's own.
    $this->actingAs($this->officeManager);
    app(UpdateIncome::class)->handle($theirs, ['amount' => '90000']);

    expect($this->officeManager->can('approve', $theirs->fresh()))->toBeFalse();
});

test('the general manager\'s own movement approves itself, and the row and the trail say so', function () {
    approvalAbove('10000');
    expenseApprovalAbove('1000');

    $entry = collection();
    $expense = paidOut('5000');

    foreach ([$entry, $expense] as $movement) {
        expect($movement->fresh())
            ->status->toBe(ApprovalStatus::Approved)
            ->approved_by->toBe($this->manager->getKey());
    }

    expect(DB::table('activity_logs')->where('subject_type', 'income_entry')->where('action', 'created')->value('new_values'))
        ->toContain('"approved_by":'.$this->manager->getKey());

    // Below the threshold nobody approved anything, and the row says that.
    expect(collection(['amount' => '500'])->fresh())
        ->status->toBe(ApprovalStatus::Approved)
        ->approved_by->toBeNull();
});

test('the general manager correcting somebody else\'s draft does not approve it', function () {
    approvalAbove('10000');

    $this->actingAs($this->officeManager);
    $entry = collection();

    $this->actingAs($this->manager);
    app(UpdateIncome::class)->handle($entry, ['description' => 'موقع الشركة']);

    expect($entry->fresh()->status)->toBe(ApprovalStatus::Draft);
});

/* ---- the expenses, by a threshold of their own (D-085) ------------- */

test('an expense above its own threshold waits outside every figure until it is approved', function () {
    expenseApprovalAbove('1000');

    $this->actingAs($this->officeManager);

    $expense = paidOut('5000');
    $range = DateRange::custom('2026-12-01', '2026-12-31');
    $total = fn () => app(AnalyticsService::class)->thisMonth()->value;

    expect($expense->status)->toBe(ApprovalStatus::Draft)
        ->and($total())->toBe('0.00')
        ->and(app(ExpenseCalculator::class)->total('2026-12-01', '2026-12-31'))->toBe('0.00')
        ->and(app(PatternAnalytics::class)->accounts($range)->isEmpty())->toBeTrue()
        ->and(app(CategoryAnalytics::class)->beneficiaries($range))->toHaveCount(0);

    // On the list with its badge, out of the total and out of the file.
    $table = Livewire::test(ExpenseTable::class)
        ->assertSee(ApprovalStatus::Draft->label())
        ->assertSee(trans_choice('expenses.waiting', 1, ['amount' => money('5000')]));

    expect($table->instance()->query()->total())->toBe('0.00')
        ->and($table->instance()->query()->reported()->count())->toBe(0);

    $table->call('approve', $expense->getKey())->assertForbidden();

    $this->actingAs($this->manager);
    Livewire::test(Queue::class)->call('approveExpense', $expense->getKey());

    expect($expense->fresh()->approved_by)->toBe($this->manager->getKey())
        ->and($total())->toBe('5000.00');
});

test('the two thresholds are switched on and off apart, each from its own day', function () {
    $this->actingAs($this->manager);
    approvalAbove('10000');

    $this->actingAs($this->officeManager);

    expect(collection()->status)->toBe(ApprovalStatus::Draft)
        ->and(paidOut('99999')->status)->toBe(ApprovalStatus::Approved);

    $this->actingAs($this->manager);
    expenseApprovalAbove('1000', '2026-12-15');
    $this->actingAs($this->officeManager);

    expect(paidOut('5000')->status)->toBe(ApprovalStatus::Approved)
        ->and(paidOut('5000', '2026-12-16')->status)->toBe(ApprovalStatus::Draft);
});

test('an approved expense that is edited and still above the threshold waits again', function () {
    expenseApprovalAbove('1000');

    $expense = paidOut('5000');

    $this->actingAs($this->officeManager);
    app(UpdateExpense::class)->handle($expense, ['title' => 'إيجار']);

    expect($expense->fresh())
        ->status->toBe(ApprovalStatus::Draft)
        ->approved_by->toBeNull();

    // Down below it there is nothing to wait for.
    app(UpdateExpense::class)->handle($expense, ['amount' => '900']);

    expect($expense->fresh()->status)->toBe(ApprovalStatus::Approved);
});

test('what a write-off or a payroll run posts was approved there', function () {
    expenseApprovalAbove('1000');
    $this->actingAs($this->officeManager);

    expect(paidOut('5000', extra: ['system_source' => SystemSource::Payroll])->status)->toBe(ApprovalStatus::Approved)
        ->and(paidOut('5000', extra: ['system_source' => SystemSource::Recurring])->status)->toBe(ApprovalStatus::Draft);
});

test('a month with an expense still waiting is not closed', function () {
    expenseApprovalAbove('1000');

    $this->actingAs($this->officeManager);
    paidOut('5000', '2026-11-28');

    $this->actingAs($this->manager);

    expect(fn () => closeNovember())->toThrow(PeriodException::class);
});

test('an edit cannot carry a movement past the threshold without being approved', function () {
    approvalAbove('10000');

    $this->actingAs($this->officeManager);

    $entry = collection(['amount' => '5000']);

    expect($entry->status)->toBe(ApprovalStatus::Approved);

    app(UpdateIncome::class)->handle($entry, ['amount' => '50000']);

    expect($entry->fresh()->status)->toBe(ApprovalStatus::Draft);

    // Back under it there is nothing to wait for.
    app(UpdateIncome::class)->handle($entry, ['amount' => '6000']);

    expect($entry->fresh()->status)->toBe(ApprovalStatus::Approved);
});

test('any edit by the office manager to a movement above the threshold sends it back to waiting', function () {
    approvalAbove('10000');

    $entry = collection();

    $this->actingAs($this->officeManager);

    // Saved without a change, it is the movement that was approved.
    app(UpdateIncome::class)->handle($entry, []);
    expect($entry->fresh()->status)->toBe(ApprovalStatus::Approved);

    app(UpdateIncome::class)->handle($entry, ['description' => 'موقع الشركة']);
    expect($entry->fresh())->status->toBe(ApprovalStatus::Draft)->approved_by->toBeNull();

    $this->actingAs($this->manager);
    app(ApproveMovement::class)->handle($entry->fresh());

    // The general manager's own edit is approved by the general manager.
    app(UpdateIncome::class)->handle($entry, ['amount' => '20000']);
    expect($entry->fresh())->status->toBe(ApprovalStatus::Approved)->approved_by->toBe($this->manager->getKey());
});

/* ---- §15-6: a closed month ---------------------------------------- */

test('the office manager is refused in a closed month, and the manager edits it with a reason on the trail (§15-6)', function () {
    $expense = novemberExpense();

    closeNovember();

    // Inside the office manager's thirty days, and refused all the same.
    expect($this->officeManager->can('update', $expense))->toBeFalse();

    $this->actingAs($this->officeManager);

    Livewire::test(ExpenseForm::class)->call('edit', $expense->getKey())->assertForbidden();

    expect(fn () => app(UpdateExpense::class)->handle($expense->fresh(), ['amount' => '900'], 'سبب'))
        ->toThrow(PeriodException::class);

    $this->actingAs($this->manager);

    $form = Livewire::test(ExpenseForm::class)
        ->call('edit', $expense->getKey())
        ->assertSeeHtml('id="expense-form-reason"')
        ->set('amount', '900')
        ->call('save')
        ->assertHasErrors('reason');

    expect($expense->fresh()->amount)->toBe('500.00');

    $form->set('reason', 'الفاتورة اتصححت')->call('save')->assertHasNoErrors();

    $line = DB::table('activity_logs')->where('subject_type', 'expense')->where('action', 'updated')->sole();

    expect($expense->fresh()->amount)->toBe('900.00')
        ->and($line->reason)->toBe('الفاتورة اتصححت')
        ->and($line->user_id)->toBe($this->manager->getKey())
        ->and(json_decode($line->old_values, true)['amount'])->toBe('500.00');
});

test('the same holds for a collection', function () {
    $entry = collection(['collected_at' => '2026-11-28']);

    closeNovember();

    expect($entry->fresh()->period_locked)->toBeTrue()
        ->and($this->officeManager->can('update', $entry))->toBeFalse()
        ->and($this->officeManager->can('delete', $entry))->toBeFalse();

    Livewire::test(IncomeForm::class)
        ->call('edit', $entry->getKey())
        ->assertSeeHtml('id="income-form-reason"')
        ->set('amount', '16000')
        ->call('save')
        ->assertHasErrors('reason')
        ->set('reason', 'العميل حوّل فرق')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->fresh()->amount)->toBe('16000.00')
        ->and(DB::table('activity_logs')->where('subject_type', 'income_entry')->where('action', 'updated')->value('reason'))
        ->toBe('العميل حوّل فرق');
});

test('a movement cannot be recorded into a closed month or moved in or out of one by the office manager', function () {
    $inside = novemberExpense();
    $outside = Expense::factory()->create(['spent_at' => '2026-12-05']);
    $entry = collection();

    closeNovember();

    $this->actingAs($this->officeManager);

    $attributes = ['expense_category_id' => $outside->expense_category_id, 'amount' => '10', 'spent_at' => '2026-11-30'];

    expect(fn () => app(CreateExpense::class)->handle($attributes))->toThrow(PeriodException::class)
        ->and(fn () => app(UpdateExpense::class)->handle($outside, ['spent_at' => '2026-11-30']))->toThrow(PeriodException::class)
        ->and(fn () => app(UpdateExpense::class)->handle($inside, ['spent_at' => '2026-12-01']))->toThrow(PeriodException::class)
        ->and(fn () => collection(['collected_at' => '2026-11-30']))->toThrow(PeriodException::class)
        ->and(fn () => app(UpdateIncome::class)->handle($entry, ['collected_at' => '2026-11-30']))->toThrow(PeriodException::class);

    // On the form it is said against the date.
    Livewire::test(ExpenseForm::class)
        ->call('create', category: $outside->expense_category_id, date: '2026-11-30')
        ->assertDontSeeHtml('id="expense-form-reason"')
        ->set('amount', '10')
        ->call('save')
        ->assertHasErrors('spent_at');

    expect(Expense::query()->count())->toBe(2);
});

test('the quick entry sends the manager to the full form, which has room for a reason', function () {
    $category = novemberExpense()->expense_category_id;

    closeNovember();

    Livewire::test(QuickAdd::class)
        ->set('expense_category_id', (string) $category)
        ->set('amount', '10')
        ->set('spent_at', '2026-11-30')
        ->call('add')
        ->assertHasErrors('spent_at')
        ->assertSee(__('periods.errors.use_full_form'));

    Livewire::test(ExpenseForm::class)
        ->call('create', category: $category, date: '2026-11-30')
        ->set('amount', '10')
        ->set('reason', 'إيصال وصل متأخر')
        ->call('save')
        ->assertHasNoErrors();

    expect(DB::table('activity_logs')->where('action', 'created')->where('subject_type', 'expense')->value('reason'))
        ->toBe('إيصال وصل متأخر');
});

test('a delete in a closed month asks why, on both sides of the ledger', function () {
    $expense = novemberExpense();
    $entry = collection(['collected_at' => '2026-11-28']);

    closeNovember();

    Livewire::test(DeleteDialog::class)
        ->call('confirm', $expense->getKey())
        ->call('delete')
        ->assertHasErrors('reason')
        ->set('reason', 'مكرر')
        ->call('delete')
        ->assertHasNoErrors()
        ->assertNotDispatched('expense-deleted');

    Livewire::test(IncomeTable::class)
        ->call('remove', $entry->getKey())
        ->assertDispatched('dialog-open')
        ->call('removeWithReason')
        ->assertHasErrors('reason')
        ->set('reason', 'مكرر')
        ->call('removeWithReason')
        ->assertHasNoErrors();

    expect(Expense::query()->count())->toBe(0)
        ->and(IncomeEntry::query()->count())->toBe(0)
        ->and(DB::table('activity_logs')->where('action', 'deleted')->pluck('reason')->all())->toBe(['مكرر', 'مكرر']);
});

test('a restore into a closed month is refused to the office manager and asks the manager why', function () {
    $expense = novemberExpense();
    app(DeleteExpense::class)->handle($expense);

    closeNovember();

    $this->actingAs($this->officeManager);

    Livewire::test(Bin::class)->call('restore', $expense->getKey());

    expect($expense->fresh()->trashed())->toBeTrue();

    $this->actingAs($this->manager);

    $bin = Livewire::test(Bin::class)
        ->call('restore', $expense->getKey())
        ->assertDispatched('dialog-open')
        ->call('confirmRestore')
        ->assertHasErrors('reason');

    expect($expense->fresh()->trashed())->toBeTrue();

    $bin->set('reason', 'اتحذف بالغلط')->call('confirmRestore')->assertHasNoErrors();

    expect($expense->fresh()->trashed())->toBeFalse()
        ->and(DB::table('activity_logs')->where('action', 'restored')->value('reason'))->toBe('اتحذف بالغلط');
});

test('a closed month never holds a draft', function () {
    approvalAbove('10000');

    $this->actingAs($this->officeManager);
    $entry = collection(['collected_at' => '2026-11-26']);
    $this->actingAs($this->manager);

    // Not closed over a figure nobody has decided about.
    expect(fn () => closeNovember())->toThrow(PeriodException::class)
        ->and(PeriodLock::query()->count())->toBe(0);

    $entry->delete();
    closeNovember();

    // The manager recording into it, or restoring into it, with a reason
    // is the approval.
    expect(collection(['collected_at' => '2026-11-20'], 'سبب')->status)->toBe(ApprovalStatus::Approved);

    Livewire::test(Bin::class)
        ->set('tab', 'income')
        ->call('restore', $entry->getKey())
        ->set('reason', 'سبب')
        ->call('confirmRestore');

    expect(IncomeEntry::query()->waiting()->count())->toBe(0)
        ->and(IncomeEntry::query()->count())->toBe(2);
});

/* ---- closing and opening ------------------------------------------ */

test('closing and opening a month are the general manager\'s, and opening one takes a reason', function () {
    $entry = collection(['collected_at' => '2026-11-30']);

    $this->actingAs($this->officeManager);

    $this->get(route('periods.index'))->assertForbidden();
    Livewire::test(PeriodsTable::class)->assertForbidden();

    $this->actingAs($this->manager);

    Livewire::test(PeriodsTable::class)
        ->call('lock', '2026-11')
        ->assertSee($this->manager->name)
        ->call('confirmUnlock', '2026-11')
        ->call('unlock')
        ->assertHasErrors('reason')
        ->set('reason', 'فاتورة ناقصة')
        ->call('unlock')
        ->assertHasNoErrors();

    expect(PeriodLock::query()->count())->toBe(0)
        ->and($entry->fresh()->period_locked)->toBeFalse()
        ->and(DB::table('activity_logs')->where('subject_type', 'period_lock')->orderBy('id')->get(['action', 'reason'])->toArray())
        ->toEqual([
            (object) ['action' => 'created', 'reason' => null],
            (object) ['action' => 'deleted', 'reason' => 'فاتورة ناقصة'],
        ]);

    // Opening it by the action alone is no way around the reason.
    $lock = closeNovember();

    expect(fn () => app(UnlockPeriod::class)->handle($lock, '  '))->toThrow(PeriodException::class);
});

test('a month still running is not closed, and a closed one is not closed twice', function () {
    expect(fn () => app(LockPeriod::class)->handle('2026-12-01'))->toThrow(PeriodException::class);

    closeNovember();

    expect(fn () => closeNovember())->toThrow(PeriodException::class);

    // The last day is still the month.
    Carbon::setTestNow('2026-12-31 23:00:00');
    expect(fn () => app(LockPeriod::class)->handle('2026-12-01'))->toThrow(PeriodException::class);

    Carbon::setTestNow('2027-01-01 00:00:01');
    expect(app(LockPeriod::class)->handle('2026-12-01')->month->toDateString())->toBe('2026-12-01');
});

test('only the closed month is closed, from its first day to its last', function () {
    closeNovember();

    expect(PeriodLock::covers('2026-10-31'))->toBeFalse()
        ->and(PeriodLock::covers('2026-11-01'))->toBeTrue()
        ->and(PeriodLock::covers('2026-11-30'))->toBeTrue()
        ->and(PeriodLock::covers('2026-12-01'))->toBeFalse()
        ->and(PeriodLock::covers('2025-11-15'))->toBeFalse()
        ->and(PeriodLock::covers('مش تاريخ'))->toBeFalse();
});

test('the screen counts what each month holds and offers no button where there is something waiting', function () {
    approvalAbove('10000');

    novemberExpense();
    $this->actingAs($this->officeManager);
    collection(['collected_at' => '2026-11-10']);
    $this->actingAs($this->manager);

    Livewire::test(PeriodsTable::class)
        ->assertSee(trans_choice('periods.status.waiting', 1))
        ->assertDontSeeHtml("lock('2026-11')")
        ->assertSeeHtml("lock('2026-10')")
        ->assertDontSeeHtml("lock('2026-12')")
        ->call('lock', '2026-11');

    expect(PeriodLock::query()->count())->toBe(0);
});

/* ---- the other doors into the ledger ------------------------------- */

test('a file with a row in a closed month says so in the preview', function () {
    closeNovember();

    $draft = (new RowParser(app(CategoryResolver::class)->load()))->parse(
        ['2026-11-15', '100'],
        2,
        Mapping::of([Field::SpentAt->value => '0', Field::Amount->value => '1'], new Table(['date', 'amount'], [['2026-11-15', '100']])),
        createMissing: false,
        write: false,
    );

    expect($draft->errors)->toContain(__('imports.errors.closed_month', ['value' => '2026-11-15']));
});

test('the closed months travel in the backup, and an older file leaves them closed', function () {
    collection(['collected_at' => '2026-11-10']);
    closeNovember();

    $contents = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$contents) {
        $contents .= $chunk;
    });

    app(UnlockPeriod::class)->handle(PeriodLock::query()->sole(), 'سبب');
    app(Restore::class)->fromJson($contents);

    expect(PeriodLock::covers('2026-11-10'))->toBeTrue()
        ->and(PeriodLock::query()->sole()->locked_by)->toBe($this->manager->getKey())
        ->and(IncomeEntry::query()->sole()->period_locked)->toBeTrue();

    // A file from before P12.11 has no such key, and its rows say nothing.
    $older = json_decode($contents, true);
    unset($older['period_locks']);
    $older['income_entries'][0]['period_locked'] = false;

    app(Restore::class)->from($older);

    expect(PeriodLock::covers('2026-11-10'))->toBeTrue()
        ->and(IncomeEntry::query()->sole()->period_locked)->toBeTrue();
});
