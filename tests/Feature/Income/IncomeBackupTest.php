<?php

use App\Backups\Backup;
use App\Backups\InvalidBackup;
use App\Backups\Restore;
use App\Backups\Shape;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Settings\Timeline;
use App\Domain\Treasury\Actions\RecordExchangeRate;
use App\Livewire\Imports\Wizard;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.9 — the income module travels in the backup
|--------------------------------------------------------------------------
|
| P12.6 built the five base-data tables and left them out of the backup on
| purpose, with the reason written down: the file was the expense ledger,
| and restoring an expense ledger has no business emptying the client
| list. The answer was never to carry them on their own but to carry them
| with the income that points at them, and that is this phase.
|
| So the first test is the whole promise in one sentence: take a backup,
| delete everything, restore, and every row of every table the format
| carries is where it was — the clients, the services, the collections and
| the cost lines included.
|
| The rest are the three decisions that are not obvious:
|
|  - A service's tax has no foreign key to travel on, because one table
|    holds every rate in the system (D-080). It has to be put in the file
|    deliberately, or a restored service would have no tax at all.
|  - An employee's commission is in the same table and the employees are
|    not in the file until P14 — so those lines are left exactly where
|    they are rather than replaced by a file that cannot refill them.
|  - A file written before this phase cannot replace the accounts that a
|    ledger it knows nothing about is standing on.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-09 10:00:00');

    app()->setLocale('ar');

    $this->user = User::factory()->manager()->create();

    $this->actingAs($this->user);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * The backup, as the browser would receive it.
 */
function incomeBackupFile(): string
{
    $contents = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$contents) {
        $contents .= $chunk;
    });

    return $contents;
}

/**
 * Every row of every table the format carries, read the way it reads them.
 *
 * @return array<string, mixed>
 */
function everyTableAsItStands(): array
{
    $tables = [];

    foreach (array_keys(Shape::TABLES) as $table) {
        $tables[$table] = DB::table($table)
            ->orderBy('id')
            ->get(Shape::columns($table))
            ->map(fn (object $row) => Shape::read($table, $row))
            ->all();
    }

    return $tables;
}

/**
 * A company with clients, services, rates and a month of income.
 */
function aCompanyThatEarns(): IncomeEntry
{
    $seller = User::factory()->sales()->create();
    $employee = Employee::factory()->of($seller)->sales(3)->create();

    $client = Client::factory()->of($seller)->create(['name' => 'عميل أ', 'company' => 'شركة أ']);

    app(RecordExchangeRate::class)->handle('USD', '50.25', '2026-12-01');

    // A tax on one service, so the timeline has a line to travel.
    app(RecordSettingValue::class)->handle(
        Service::TAX_ON_REVENUE,
        '5',
        '2026-06-01',
        Service::query()->where('code', 'hosting')->firstOrFail(),
    );

    $entry = app(RecordIncome::class)->handle([
        'client_id' => $client->getKey(),
        'service_id' => Service::query()->where('code', 'sem')->value('id'),
        'description' => 'باقة ديسمبر',
        'amount' => '20000',
        'collected_at' => '2026-12-05',
        'sales_employee_id' => $employee->getKey(),
    ], [[
        'cost_type_id' => DB::table('direct_cost_types')->where('slug', 'ad-spend')->value('id'),
        'amount' => '4000',
        'vendor' => 'Google Ads',
    ]]);

    // A second collection in another currency, so the stored rate travels.
    app(RecordIncome::class)->handle([
        'client_id' => $client->getKey(),
        'service_id' => Service::query()->where('code', 'hosting')->value('id'),
        'description' => 'استضافة سنوية',
        'amount' => '1000',
        'currency' => 'USD',
        'fx_rate' => '50.25',
        'is_tax_invoice' => true,
        'collected_at' => '2026-12-07',
    ]);

    return $entry;
}

/**
 * Everything the backup is now responsible for, gone.
 */
function wipeTheWholeLedger(): void
{
    foreach ([
        'income_direct_costs',
        'income_entries',
        'expenses',
        'category_limit_overrides',
        'expense_categories',
        'clients',
        'direct_cost_type_service',
        'direct_cost_types',
        'services',
        'client_sources',
        'exchange_rates',
        'settings',
    ] as $table) {
        DB::table($table)->delete();
    }

    DB::table('settings_history')->where('subject_type', '!=', 'employee')->delete();

    Settings::flush();
}

test('the clients, the services and the collections travel in the file and come back exactly', function () {
    aCompanyThatEarns();

    $before = everyTableAsItStands();

    $file = incomeBackupFile();

    wipeTheWholeLedger();

    expect(DB::table('income_entries')->count())->toBe(0)
        ->and(DB::table('clients')->count())->toBe(0)
        ->and(DB::table('services')->count())->toBe(0);

    $summary = app(Restore::class)->fromJson($file);

    expect(everyTableAsItStands())->toEqual($before)
        ->and($summary->clients)->toBe(1)
        ->and($summary->incomeEntries)->toBe(2)
        ->and($summary->incomeCosts)->toBe(1);
});

test('the figures on a collection come back as they were filed, not worked out again', function () {
    aCompanyThatEarns();

    $file = incomeBackupFile();

    wipeTheWholeLedger();

    // §15-4 is why the four figures are columns and not a reading: a
    // restore that worked them out again would work them out with
    // whatever the settings say on the day of the restore.
    Settings::setFrom('vat_on_ad_spend_percent', '25', '2026-01-01');

    app(Restore::class)->fromJson($file);

    $entry = IncomeEntry::query()->where('description', 'باقة ديسمبر')->firstOrFail();

    expect($entry->direct_cost_egp)->toBe('4697.00')
        ->and($entry->net_egp)->toBe('15303.00')
        ->and($entry->costs()->firstOrFail()->multiplier_applied)->toBe('1.1742');
});

test('a service’s dated tax travels with the service, and the stored rate with the movement', function () {
    aCompanyThatEarns();

    $file = incomeBackupFile();

    wipeTheWholeLedger();

    app(Restore::class)->fromJson($file);

    $hosting = Service::query()->where('code', 'hosting')->firstOrFail();

    expect($hosting->taxOnRevenueOn('2026-12-07'))->toBe('5.00')
        // And before the day it started, §6-أ's default.
        ->and($hosting->taxOnRevenueOn('2026-01-01'))->toBe('0.00');

    $dollars = IncomeEntry::query()->where('currency', 'USD')->firstOrFail();

    expect($dollars->fx_rate)->toBe('50.2500')
        ->and($dollars->amount_egp)->toBe('50250.00')
        ->and($dollars->tax_egp)->toBe('2513.00');
});

test('an employee’s commission is left where it is, because the employees are not in the file yet', function () {
    aCompanyThatEarns();

    $employee = Employee::query()->firstOrFail();

    expect($employee->commissionRateOn())->toBe('3.00');

    $file = incomeBackupFile();

    wipeTheWholeLedger();

    app(Restore::class)->fromJson($file);

    // The line was never touched: the row it belongs to is not in the
    // file, so replacing it would be handing back a salesperson with no
    // commission (Shape::HISTORY_OWNERS).
    expect($employee->fresh()->commissionRateOn())->toBe('3.00')
        ->and(Timeline::lines(Employee::COMMISSION_RATE, $employee))->toHaveCount(1);
});

test('a backup written before the income module leaves the clients where they are', function () {
    aCompanyThatEarns();

    $document = json_decode(incomeBackupFile(), true);

    // What such a file looks like: no income, no base data.
    foreach (['client_sources', 'services', 'direct_cost_types', 'direct_cost_type_service', 'clients', 'exchange_rates', 'income_entries', 'income_direct_costs', 'settings_history'] as $key) {
        unset($document[$key]);
    }

    // It cannot be restored while a ledger is standing on the accounts it
    // would replace — and it is refused before a row is touched.
    expect(fn () => app(Restore::class)->from($document))->toThrow(InvalidBackup::class);

    expect(DB::table('income_entries')->count())->toBe(2);

    // With the income gone, the same file restores and the clients, the
    // services and the rates stay exactly where they are.
    DB::table('income_direct_costs')->delete();
    DB::table('income_entries')->delete();

    app(Restore::class)->from($document);

    expect(DB::table('clients')->count())->toBe(1)
        ->and(DB::table('services')->count())->toBe(6)
        ->and(DB::table('exchange_rates')->count())->toBe(1);
});

test('a file whose collection points at a client it does not carry is refused before anything is touched', function () {
    aCompanyThatEarns();

    $document = json_decode(incomeBackupFile(), true);

    $document['clients'] = [];

    expect(fn () => app(Restore::class)->from($document))->toThrow(InvalidBackup::class);

    // Nothing was wiped on the way to finding out.
    expect(DB::table('income_entries')->count())->toBe(2)
        ->and(DB::table('clients')->count())->toBe(1);
});

test('the restore says how many clients and collections came back', function () {
    aCompanyThatEarns();

    $file = incomeBackupFile();

    wipeTheWholeLedger();

    Livewire::test(Wizard::class)
        ->set('file', UploadedFile::fake()->createWithContent('companycash-backup.json', $file))
        ->assertSet('step', Wizard::RESTORE)
        ->call('restore')
        ->assertSet('step', Wizard::DONE)
        ->assertSet('result.clients', 1)
        ->assertSet('result.income', 2);

    expect(DB::table('income_entries')->count())->toBe(2);
});
