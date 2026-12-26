<?php

use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Actions\DeleteIncome;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Actions\UpdateIncome;
use App\Domain\Income\Exceptions\IncomeException;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Receivables\Actions\SaveReceivable;
use App\Domain\Receivables\Actions\WriteOffReceivable;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Livewire\Income\Form;
use App\Livewire\Receivables\Table;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
| P13.7 and P13.8 — what the clients owe, how old it is, and what was
| given up on (§7, §15-7).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->manager = User::factory()->manager()->create();
    $this->actingAs($this->manager);
    $this->client = Client::factory()->create(['name' => 'عميل أ']);
});

/**
 * @param  array<string, mixed>  $more
 */
function owe(Client $client, string $amount, string $due = '2026-12-01', array $more = []): Receivable
{
    return app(SaveReceivable::class)->handle($more + [
        'client_id' => $client->getKey(),
        'description' => 'باقة ديسمبر',
        'due_at' => $due,
        'amount' => $amount,
    ]);
}

/**
 * @param  array<string, mixed>  $more
 */
function payOff(Receivable $receivable, string $amount, array $more = []): IncomeEntry
{
    return app(RecordIncome::class)->handle($more + [
        'collected_at' => '2026-12-10',
        'client_id' => $receivable->client_id,
        'service_id' => Service::query()->where('code', 'development')->value('id'),
        'description' => 'دفعة',
        'amount' => $amount,
        'receivable_id' => $receivable->getKey(),
    ]);
}

test('a receivable is not income until it is collected', function () {
    owe($this->client, '5000');

    expect(IncomeEntry::query()->count())->toBe(0)
        ->and(Expense::query()->count())->toBe(0);
});

test('a collection comes off what is left, and the last one closes it', function () {
    $receivable = owe($this->client, '5000');

    $first = payOff($receivable, '2000');
    expect($receivable->refresh()->remaining())->toBe('3000.00')
        ->and($receivable->status)->toBe(ReceivableStatus::Open);

    payOff($receivable, '3000');
    expect($receivable->refresh()->status)->toBe(ReceivableStatus::Paid);

    // And it opens again when one of them turns out not to have come.
    app(DeleteIncome::class)->handle($first);
    expect($receivable->refresh()->status)->toBe(ReceivableStatus::Open)
        ->and($receivable->remaining())->toBe('2000.00');
});

test('a collection moved to another receivable is counted on the new one alone', function () {
    $one = owe($this->client, '5000');
    $two = owe($this->client, '4000');
    $entry = payOff($one, '1000');

    app(UpdateIncome::class)->handle($entry, ['receivable_id' => $two->getKey()]);

    expect($one->refresh()->remaining())->toBe('5000.00')
        ->and($two->refresh()->remaining())->toBe('3000.00');
});

test('a collection still waiting for approval has not paid anything', function () {
    app(RecordSettingValue::class)->handle('approval_required_above', '500', '2026-01-01');
    $this->actingAs(User::factory()->officeManager()->create());
    $receivable = owe($this->client, '5000');

    payOff($receivable, '1000');

    expect($receivable->refresh()->remaining())->toBe('5000.00');
});

test('dollars owed and paid at another rate close the debt', function () {
    $receivable = owe($this->client, '100', more: ['currency' => 'USD', 'fx_rate' => '50']);

    payOff($receivable, '100', ['currency' => 'USD', 'fx_rate' => '48']);

    expect($receivable->refresh()->status)->toBe(ReceivableStatus::Paid);
});

test('a receivable is paid by its own client and nobody else', function () {
    $receivable = owe(Client::factory()->create(), '5000');

    payOff($receivable, '1000', ['client_id' => $this->client->getKey()]);
})->throws(IncomeException::class);

test('writing off ten thousand files a bad debt expense of ten thousand on the day it was decided (§15-7)', function () {
    $receivable = owe($this->client, '10000', '2026-06-01');

    app(WriteOffReceivable::class)->handle($receivable);

    $expense = Expense::query()->sole();

    expect((string) $expense->amount)->toBe('10000.00')
        ->and($expense->spent_at->toDateString())->toBe('2026-12-13')
        ->and($expense->category->name_ar)->toBe('ديون معدومة')
        ->and($receivable->refresh()->status)->toBe(ReceivableStatus::BadDebt);

    // The decision is changed where it was made.
    expect(fn () => app(DeleteExpense::class)->handle($expense))->toThrow(ExpenseException::class);
});

test('only what is left is written off, and paying after all is income that says so', function () {
    $receivable = owe($this->client, '10000');
    payOff($receivable, '4000');
    app(WriteOffReceivable::class)->handle($receivable->refresh());

    expect((string) Expense::query()->sole()->amount)->toBe('6000.00');

    $entry = payOff($receivable, '6000');

    expect($entry->description)->toStartWith('تحصيل دين معدوم')
        ->and($receivable->refresh()->status)->toBe(ReceivableStatus::BadDebt)
        ->and(Expense::query()->count())->toBe(1);
});

test('a write-off made by mistake is taken back with its expense', function () {
    $receivable = owe($this->client, '10000');
    app(WriteOffReceivable::class)->handle($receivable);

    Livewire::test(Table::class)->call('undoWriteOff', $receivable->getKey());

    expect($receivable->refresh()->status)->toBe(ReceivableStatus::Open)
        ->and(Expense::query()->count())->toBe(0);
});

test('the ages of a debt are thirty days, ninety, and past it (§7)', function () {
    owe($this->client, '1', '2026-12-20');
    owe($this->client, '10', '2026-11-13');
    owe($this->client, '100', '2026-11-12');
    owe($this->client, '1000', '2026-09-14');
    owe($this->client, '10000', '2026-09-13');

    $row = app(ReceivableLedger::class)->aging()[$this->client->getKey()];

    expect($row)->toMatchArray([
        'not_due' => '1.00', '0_30' => '10.00', '31_90' => '1100.00', 'over_90' => '10000.00', 'total' => '11111.00',
    ])->and(app(ReceivableLedger::class)->overdue(60)['total'])->toBe('11000.00');
});

test('the screen adds one, and the collect button opens the income form on it', function () {
    Livewire::test(Table::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('description', 'دفعة أولى')
        ->set('amount', '900')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('دفعة أولى');

    $receivable = Receivable::query()->sole();

    Livewire::test(Form::class)
        ->dispatch('income-collect', receivable: $receivable->getKey())
        ->assertSet('client_id', (string) $this->client->getKey())
        ->assertSet('amount', '900.00')
        ->set('service_id', (string) Service::query()->where('code', 'development')->value('id'))
        ->call('save')
        ->assertHasNoErrors();

    expect($receivable->refresh()->status)->toBe(ReceivableStatus::Paid);
});

test('writing off is the general manager\'s button', function () {
    $receivable = owe($this->client, '10000');
    $this->actingAs(User::factory()->officeManager()->create());

    Livewire::test(Table::class)
        ->assertDontSee(__('receivables.actions.write_off'))
        ->call('writeOff', $receivable->getKey())
        ->assertForbidden();
});

test('a receivable with collections on it is not deleted', function () {
    $receivable = owe($this->client, '5000');
    payOff($receivable, '1000');

    Livewire::test(Table::class)->call('remove', $receivable->getKey())->assertDispatched('toast', variant: 'danger');

    expect(Receivable::query()->count())->toBe(1);
});
