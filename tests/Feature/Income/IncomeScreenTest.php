<?php

use App\Backups\Backup;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Actions\UpdateIncome;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Models\Employee;
use App\Domain\Treasury\Actions\RecordExchangeRate;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Income\Form;
use App\Livewire\Income\Table;
use App\Livewire\Trash\Bin;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.10 — the screen that records a collection
|--------------------------------------------------------------------------
|
| The task's acceptance criterion is the first test, and it is §15-3 word
| for word: a thousand dollars at fifty is stored in both currencies, and
| the figures every report reads are in pounds.
|
| After it, the four promises the screen makes:
|
|  - The rate is suggested and never decided: the last one recorded on or
|    before the day opens the field, and the person types over it.
|  - The summary box before the save is the save's own arithmetic — the
|    same call, so the same figures to the piastre.
|  - A direct cost line comes out of the account it was paid from and
|    never becomes a company expense (principle 3).
|  - An edit works the figures out again with the rates of the
|    collection's day, and a delete goes to the trash (the user's own
|    choice, 2026-12-13) with the thirty-day window of §4 row 2.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');

    app()->setLocale('ar');

    $this->manager = User::factory()->manager()->create();

    $this->actingAs($this->manager);

    $this->client = Client::factory()->create(['name' => 'عميل أ']);
});

afterEach(function () {
    Carbon::setTestNow();
});

function screenService(string $code): Service
{
    return Service::query()->where('code', $code)->firstOrFail();
}

function screenCostType(string $slug): DirectCostType
{
    return DirectCostType::query()->where('slug', $slug)->firstOrFail();
}

/**
 * A collection recorded straight through the action, for the tests that
 * are about what happens to one afterwards.
 *
 * @param  array<string, mixed>  $overrides
 */
function screenEntry(Client $client, array $overrides = []): IncomeEntry
{
    return app(RecordIncome::class)->handle($overrides + [
        'collected_at' => '2026-12-10',
        'client_id' => $client->getKey(),
        'service_id' => screenService('sem')->getKey(),
        'description' => 'حملة ديسمبر',
        'amount' => '20000',
    ], [[
        'cost_type_id' => screenCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);
}

test('a thousand dollars at fifty is stored in both currencies and read in pounds (§15-3)', function () {
    app(RecordExchangeRate::class)->handle('USD', '49.5000', '2026-12-01');

    Livewire::test(Form::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('service_id', (string) screenService('development')->getKey())
        ->set('description', 'موقع الشركة')
        ->set('currency', 'USD')
        // The last recorded rate is offered, and the day's own is typed
        // over it.
        ->assertSet('fx_rate', '49.5000')
        ->set('fx_rate', '50')
        ->set('amount', '1000')
        ->call('save')
        ->assertHasNoErrors();

    $entry = IncomeEntry::query()->sole();

    expect($entry->amount)->toBe('1000.00')
        ->and($entry->currency)->toBe('USD')
        ->and($entry->fx_rate)->toBe('50.0000')
        ->and($entry->amount_egp)->toBe('50000.00')
        ->and($entry->net_egp)->toBe('50000.00');

    // And the rate that was typed stays on the row however the rate
    // moves afterwards (principle 6).
    app(RecordExchangeRate::class)->handle('USD', '52.0000', '2026-12-13');

    expect($entry->fresh()->amount_egp)->toBe('50000.00');
});

test('the rate offered is the last one on or before the day collected, not the newest one', function () {
    app(RecordExchangeRate::class)->handle('USD', '48.0000', '2026-11-01');
    app(RecordExchangeRate::class)->handle('USD', '51.0000', '2026-12-12');

    Livewire::test(Form::class)
        ->call('create')
        ->set('collected_at', '2026-11-20')
        ->set('currency', 'USD')
        ->assertSet('fx_rate', '48.0000');
});

test('a foreign currency with no rate typed is refused against the rate field', function () {
    Livewire::test(Form::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('service_id', (string) screenService('development')->getKey())
        ->set('description', 'موقع')
        ->set('currency', 'USD')
        ->set('fx_rate', null)
        ->set('amount', '1000')
        ->call('save')
        ->assertHasErrors(['fx_rate' => 'required_unless']);

    expect(IncomeEntry::query()->count())->toBe(0);
});

test('the summary box shows the figures the save then stores', function () {
    $component = Livewire::test(Form::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('service_id', (string) screenService('sem')->getKey())
        ->set('description', 'حملة')
        ->set('amount', '20000')
        ->call('addCost')
        ->set('costs.0.cost_type_id', (string) screenCostType('ad-spend')->getKey())
        ->set('costs.0.amount', '4000');

    // §15-1's figures, in the box, before anything is written.
    $component->assertSeeHtml('data-income-summary')
        ->assertSee(money('4697.00'))
        ->assertSee(money('15303.00'));

    expect(IncomeEntry::query()->count())->toBe(0);

    $component->call('save')->assertHasNoErrors();

    expect(IncomeEntry::query()->sole())
        ->direct_cost_egp->toBe('4697.00')
        ->net_egp->toBe('15303.00');
});

test('a cost line comes out of the account it was paid from and is never a company expense', function () {
    $wallet = Account::query()->where('slug', 'wallet')->firstOrFail();
    $default = Account::default();

    Livewire::test(Form::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('service_id', (string) screenService('sem')->getKey())
        ->set('description', 'حملة')
        ->set('amount', '20000')
        ->call('addCost')
        ->set('costs.0.cost_type_id', (string) screenCostType('ad-spend')->getKey())
        ->set('costs.0.amount', '4000')
        ->set('costs.0.account_id', (string) $wallet->getKey())
        ->call('save')
        ->assertHasNoErrors();

    $line = IncomeDirectCost::query()->sole();

    expect($line->account_id)->toBe($wallet->getKey())
        ->and(IncomeEntry::query()->sole()->account_id)->toBe($default->getKey())
        ->and(Expense::query()->count())->toBe(0);
});

test('choosing a client brings their salesperson and their currency', function () {
    $seller = User::factory()->sales()->create();
    $employee = Employee::factory()->of($seller)->create(['is_sales' => true]);
    $client = Client::factory()->of($seller)->create(['default_currency' => 'USD']);

    Livewire::test(Form::class)
        ->call('create')
        ->set('client_id', (string) $client->getKey())
        ->assertSet('sales_employee_id', (string) $employee->getKey())
        ->assertSet('currency', 'USD');
});

test('a service change empties a cost line whose kind the new service does not offer', function () {
    $adSpend = screenCostType('ad-spend');

    Livewire::test(Form::class)
        ->call('create')
        ->set('service_id', (string) screenService('sem')->getKey())
        ->call('addCost')
        ->set('costs.0.cost_type_id', (string) $adSpend->getKey())
        ->set('service_id', (string) screenService('development')->getKey())
        ->assertSet('costs.0.cost_type_id', '');
});

test('an edit replaces the lines and works the figures out again with the day’s rates', function () {
    $entry = screenEntry($this->client);

    Livewire::test(Form::class)
        ->call('edit', $entry->getKey())
        ->assertSet('amount', '20000.00')
        ->assertCount('costs', 1)
        ->set('costs.0.amount', '2000')
        ->call('save')
        ->assertHasNoErrors();

    $entry->refresh();

    expect($entry->direct_cost_egp)->toBe('2348.00')
        ->and($entry->net_egp)->toBe('17652.00')
        ->and($entry->costs()->count())->toBe(1);
});

test('the edit leaves a line in the trail with the net moving from one figure to the other', function () {
    $entry = screenEntry($this->client);

    app(UpdateIncome::class)->handle($entry, ['amount' => '25000'], [[
        'cost_type_id' => screenCostType('ad-spend')->getKey(),
        'amount' => '4000',
    ]]);

    $line = DB::table('activity_logs')->where('action', 'updated')->sole();

    expect(json_decode($line->old_values, true)['net_egp'])->toBe('15303.00')
        ->and(json_decode($line->new_values, true)['net_egp'])->toBe('20303.00');
});

test('a deleted collection leaves the figures, waits in the trash and comes back', function () {
    $entry = screenEntry($this->client);

    Livewire::test(Table::class)
        ->call('remove', $entry->getKey());

    expect(IncomeEntry::query()->count())->toBe(0)
        ->and(IncomeEntry::onlyTrashed()->count())->toBe(1);

    Livewire::test(Bin::class)
        ->set('tab', 'income')
        ->assertSee('حملة ديسمبر')
        ->call('restore', $entry->getKey());

    expect(IncomeEntry::query()->sole()->net_egp)->toBe('15303.00');
});

test('only the manager erases a collection for good, and its lines and invoice go with it', function () {
    Storage::fake(IncomeEntry::ATTACHMENT_DISK);
    Storage::disk(IncomeEntry::ATTACHMENT_DISK)->put('income-attachments/x.pdf', 'pdf');

    $entry = screenEntry($this->client, ['attachment_path' => 'income-attachments/x.pdf']);
    $entry->delete();

    $officeManager = User::factory()->officeManager()->create();

    $this->actingAs($officeManager);

    Livewire::test(Bin::class)
        ->set('tab', 'income')
        ->call('confirmPurge', $entry->getKey())
        ->set('acknowledged', true)
        ->call('purge');

    expect(IncomeEntry::onlyTrashed()->count())->toBe(1);

    $this->actingAs($this->manager);

    Livewire::test(Bin::class)
        ->set('tab', 'income')
        ->call('confirmPurge', $entry->getKey())
        ->set('acknowledged', true)
        ->call('purge');

    expect(IncomeEntry::withTrashed()->count())->toBe(0)
        ->and(IncomeDirectCost::query()->count())->toBe(0);

    Storage::disk(IncomeEntry::ATTACHMENT_DISK)->assertMissing('income-attachments/x.pdf');
});

test('the office manager edits what was collected in the last thirty days and nothing older', function () {
    $recent = screenEntry($this->client, ['collected_at' => '2026-12-01']);
    $old = screenEntry($this->client, ['collected_at' => '2026-10-01']);

    $officeManager = User::factory()->officeManager()->create();

    expect($officeManager->can('update', $recent))->toBeTrue()
        ->and($officeManager->can('update', $old))->toBeFalse()
        ->and($officeManager->can('delete', $old))->toBeFalse()
        ->and($this->manager->can('update', $old))->toBeTrue();

    $this->actingAs($officeManager);

    Livewire::test(Form::class)
        ->call('edit', $old->getKey())
        ->assertForbidden();
});

test('the salesperson does not reach the income screen', function () {
    $this->actingAs(User::factory()->sales()->create())
        ->get(route('income.index'))
        ->assertForbidden();

    $this->actingAs(User::factory()->officeManager()->create())
        ->get(route('income.index'))
        ->assertOk();
});

test('an invoice is kept on the private disk and served behind the login', function () {
    Storage::fake(Form::DISK);

    Livewire::test(Form::class)
        ->call('create')
        ->set('client_id', (string) $this->client->getKey())
        ->set('service_id', (string) screenService('development')->getKey())
        ->set('description', 'موقع')
        ->set('amount', '5000')
        ->set('attachment', UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'))
        ->call('save')
        ->assertHasNoErrors();

    $entry = IncomeEntry::query()->sole();

    expect($entry->attachment_path)->toStartWith(IncomeEntry::ATTACHMENT_DIRECTORY.'/');

    Storage::disk(Form::DISK)->assertExists($entry->attachment_path);

    $this->get(route('income.attachment', $entry))->assertOk();
});

test('the table totals are the sums of the stored columns over everything the filters match', function () {
    screenEntry($this->client);
    screenEntry($this->client, ['description' => 'حملة يناير', 'amount' => '10000']);

    Livewire::test(Table::class)
        ->assertSee(money('30000'))
        ->assertSee(money('9394.00'))
        ->assertSee(money('20606.00'))
        ->set('search', 'يناير')
        ->assertSee(money('10000'))
        ->assertDontSee(money('30000'));
});

test('the trash carries a deleted collection and its invoice path in the backup', function () {
    $entry = screenEntry($this->client, ['attachment_path' => 'income-attachments/y.pdf']);
    $entry->delete();

    $contents = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$contents) {
        $contents .= $chunk;
    });

    $row = json_decode($contents, true)['income_entries'][0];

    expect($row['attachment_path'])->toBe('income-attachments/y.pdf')
        ->and($row['deleted_at'])->not->toBeNull();
});

test('no two controls on the income screen answer to the same id', function () {
    $html = $this->get(route('income.index'))->assertOk()->getContent();

    preg_match_all('/\sid="([^"]+)"/', $html, $matches);

    $duplicated = array_keys(array_filter(
        array_count_values($matches[1]),
        fn (int $count) => $count > 1,
    ));

    expect($duplicated)->toBe([]);
});
