<?php

use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Payroll\Services\PayrollBuilder;
use App\Domain\Receivables\Models\Receivable;
use App\Imports\Importer;
use App\Imports\ImportKind;
use App\Imports\ImportMode;
use App\Imports\Mapping;
use App\Imports\Readers\CsvReader;
use App\Imports\Table;
use App\Imports\TemplateImporter;
use App\Livewire\Imports\History;
use App\Livewire\Imports\Wizard;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P13.1 to P13.4, P13.7 to P13.10 — the five templates of Annex C
|--------------------------------------------------------------------------
|
| Read out of docs/import-samples, one file for each template: about fifty
| good rows and the mistakes the annex asks for, so what is proved here is
| a file somebody can open and try.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-13 10:00:00');
    app()->setLocale('ar');
    $this->seed(ExpenseCategorySeeder::class);
    $this->actingAs(User::factory()->manager()->create());
});

function sampleTable(ImportKind $kind): Table
{
    return app(CsvReader::class)->read(base_path("docs/import-samples/{$kind->value}.csv"));
}

/**
 * @param  list<list<string|int>>  $rows
 */
function templateTable(ImportKind $kind, array $rows): Table
{
    return new Table(array_keys($kind->columns()), array_map(fn (array $row) => array_map('strval', $row), $rows));
}

function bringIn(ImportKind $kind, Table $table, ImportMode $mode = ImportMode::Partial, bool $replace = false, ?int &$batch = null)
{
    $batch = null;

    return app(TemplateImporter::class)->import($kind, $table, $kind->value.'.csv', $mode, $replace, $batch);
}

/**
 * @return list<string>
 */
function refusals(array $failures): array
{
    return array_map(fn ($draft) => $draft->reason(), $failures);
}

test('a year of monthly totals comes to the file to the piastre, and its total row is refused (§15-8)', function () {
    $run = bringIn(ImportKind::IncomeMonthly, sampleTable(ImportKind::IncomeMonthly));

    expect($run->written)->toBe(60)
        ->and(refusals($run->failures))->toBe([
            __('imports.errors.total_row'),
            __('imports.errors.repeated', ['row' => 35]),
            __('imports.errors.bad_month', ['value' => '2019-13']),
            __('imports.errors.unknown_service', ['value' => 'Printing']),
            __('imports.errors.bad_amount', ['value' => 'ألف']),
        ])
        ->and(Money::of(IncomeEntry::query()->sum('net_egp')))->toBe('340200.00')
        ->and($run->reconciliation->years()['2019']['system'])->toBe('340200.00');

    // The row that was sent twice is a difference, and the only one.
    expect($run->reconciliation->differences())->toHaveCount(1)
        ->and($run->reconciliation->differences()[0])->toMatchArray(['month' => '2019-07', 'difference' => '-9999.00']);

    $entry = IncomeEntry::query()->orderBy('collected_at')->first();
    expect($entry->client->is_system)->toBeTrue()
        ->and($entry->collected_at->toDateString())->toBe('2019-01-31')
        ->and($entry->is_imported)->toBeTrue();
});

test('the detailed income makes its clients, works out its nets and refuses what is wrong', function () {
    $run = bringIn(ImportKind::IncomeDetailed, sampleTable(ImportKind::IncomeDetailed));

    expect($run->written)->toBe(48)
        ->and($run->failures)->toHaveCount(6)
        ->and(refusals($run->failures))->toContain(
            __('imports.errors.total_row'),
            __('imports.errors.missing_rate', ['currency' => 'USD']),
            __('imports.errors.unknown_service', ['value' => 'خدمة وهمية']),
            __('imports.errors.repeated', ['row' => 5]),
            __('imports.errors.missing', ['field' => 'client']),
            __('imports.errors.unknown_employee', ['value' => 'موظف مش موجود']),
        )
        ->and($run->newClients)->toHaveCount(6)
        // §6's own example, 20,000 less 4,000 of advertising, to the pound.
        ->and((string) IncomeEntry::query()->where('amount', 20000)->first()->net_egp)->toBe('15303.00')
        ->and((string) IncomeEntry::query()->where('currency', 'USD')->first()->amount_egp)->toBe('10000.00');
});

test('the preview says all of that and leaves nothing behind', function () {
    $batch = null;
    $run = app(TemplateImporter::class)->preview(ImportKind::IncomeDetailed, sampleTable(ImportKind::IncomeDetailed), 'a.csv', false, $batch);

    expect($run->written)->toBe(48)
        ->and($run->newClients)->toHaveCount(6)
        ->and($run->reconciliation->years()['2025']['system'])->toBe('516000.00')
        ->and(IncomeEntry::withTrashed()->count())->toBe(0)
        ->and(Client::query()->count())->toBe(0)
        // Nor in the record of who did what: none of it was done.
        ->and(DB::table('activity_logs')->where('subject_type', 'income')->count())->toBe(0);
});

test('one bad row takes the whole file back when that is what was asked', function () {
    $run = bringIn(ImportKind::IncomeDetailed, sampleTable(ImportKind::IncomeDetailed), ImportMode::AllOrNothing);

    expect($run->kept)->toBeFalse()
        ->and($run->written)->toBe(0)
        ->and(IncomeEntry::query()->count())->toBe(0)
        ->and(DB::table('import_batches')->sole()->status)->toBe('failed');
});

test('a month imported before asks to be replaced, and the old rows go to the trash', function () {
    $row = ['2025-01-10', 'عميل 1', 'SEM', 'إعلانات', 20000, '', '', '', '', '', ''];
    bringIn(ImportKind::IncomeDetailed, templateTable(ImportKind::IncomeDetailed, [$row]));

    $row[4] = 21000;
    $newer = templateTable(ImportKind::IncomeDetailed, [$row, ['2025-02-10', ...array_slice($row, 1)]]);

    $refused = bringIn(ImportKind::IncomeDetailed, $newer);
    expect($refused->written)->toBe(1)->and($refused->conflicts)->toHaveCount(1);

    IncomeEntry::query()->where('collected_at', 'like', '2025-02%')->forceDelete();

    expect(bringIn(ImportKind::IncomeDetailed, $newer, replace: true)->written)->toBe(2)
        ->and(Money::of(IncomeEntry::query()->sum('amount')))->toBe('42000.00')
        ->and(IncomeEntry::onlyTrashed()->count())->toBe(1);
});

test('detail replaces a monthly total, and a total never replaces detail (§11)', function () {
    $total = templateTable(ImportKind::IncomeMonthly, [[2025, 1, 'SEM', 9000]]);
    $detail = templateTable(ImportKind::IncomeDetailed, [['2025-01-10', 'عميل 1', 'SEM', 'إعلانات', 20000, '', '', '', '', '', '']]);

    bringIn(ImportKind::IncomeMonthly, $total);
    expect(bringIn(ImportKind::IncomeDetailed, $detail, replace: true)->written)->toBe(1)
        ->and(IncomeEntry::query()->sole()->client->name)->toBe('عميل 1');

    $refused = bringIn(ImportKind::IncomeMonthly, $total, replace: true);
    expect($refused->written)->toBe(0)->and(IncomeEntry::query()->count())->toBe(1);
});

test('a row refused after it had cleared the month puts the old rows back', function () {
    $row = ['2025-01-10', 'عميل 1', 'SEM', 'إعلانات', 20000, '', '', '', '', '', ''];
    bringIn(ImportKind::IncomeDetailed, templateTable(ImportKind::IncomeDetailed, [$row]));

    // A cost of a kind the service does not offer is refused by the
    // engine, which is after the month was cleared.
    $row[7] = 'domain';
    $row[8] = 100;

    expect(bringIn(ImportKind::IncomeDetailed, templateTable(ImportKind::IncomeDetailed, [$row]), replace: true)->written)->toBe(0)
        ->and(IncomeEntry::query()->count())->toBe(1);
});

test('the payroll of a year files each month on the team it names', function () {
    foreach (['موظف 1', 'موظف 2', 'موظف 3', 'موظف 4'] as $name) {
        Employee::factory()->create(['name' => $name, 'started_on' => '2024-01-01']);
    }

    // Opened and left as a draft: it gives way to the file.
    app(PayrollBuilder::class)->open('2025-01');

    $run = bringIn(ImportKind::Payroll, sampleTable(ImportKind::Payroll));

    expect($run->written)->toBe(48)
        ->and($run->failures)->toHaveCount(5)
        ->and(PayrollSheet::query()->count())->toBe(12)
        ->and(PayrollSheet::of('2025-01')->isApproved())->toBeTrue()
        // 336,000 of salaries, 2,000 of bonuses, 400 of deductions.
        ->and(Money::of(Expense::query()->sum('amount')))->toBe('337600.00')
        ->and(Expense::query()->where('beneficiary', 'موظف 1')->first()->department->slug)->toBe('programming');
});

test('capital, assets and receivables come in from one file', function () {
    $run = bringIn(ImportKind::Capital, sampleTable(ImportKind::Capital));

    expect($run->written)->toBe(50)
        ->and($run->failures)->toHaveCount(5)
        ->and(CapitalMovement::query()->count())->toBe(40)
        ->and(Receivable::query()->count())->toBe(10)
        // The one with no client, and the one sent twice.
        ->and($run->reconciliation->differences())->toHaveCount(2);
});

test('the expenses file refuses its total, its repeat and what the tree does not have', function () {
    $table = sampleTable(ImportKind::Expenses);
    $outcome = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::Partial, 'expenses.csv');

    expect($outcome->imported)->toBe(48)
        ->and(refusals($outcome->failures))->toHaveCount(5)
        ->and(refusals($outcome->failures)[0])->toContain(__('imports.errors.total_row'))
        ->and(Expense::query()->where('is_imported', true)->where('import_batch_id', $outcome->batchId)->count())->toBe(48);

    // And the very same file again is a file of repeats.
    $again = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::Partial, 'expenses.csv');
    expect($again->imported)->toBe(0)->and(Expense::query()->count())->toBe(48);
});

test('a cancelled batch takes all of its rows with it and nothing else', function (ImportKind $kind) {
    foreach (['موظف 1', 'موظف 2', 'موظف 3', 'موظف 4'] as $name) {
        Employee::factory()->create(['name' => $name, 'started_on' => '2024-01-01']);
    }

    bringIn($kind, sampleTable($kind), batch: $batch);

    Livewire::test(History::class)
        ->call('confirmCancel', $batch)
        ->call('cancel')
        ->assertHasErrors('reason')
        ->set('reason', 'ملف قديم')
        ->call('cancel')
        ->assertHasNoErrors()
        ->assertSee(__('imports.batches.cancelled'));

    expect(IncomeEntry::query()->count())->toBe(0)
        ->and(Expense::query()->count())->toBe(0)
        ->and(PayrollSheet::query()->count())->toBe(0)
        ->and(CapitalMovement::query()->count())->toBe(0)
        ->and(Receivable::query()->count())->toBe(0);
})->with([[ImportKind::IncomeDetailed], [ImportKind::Payroll], [ImportKind::Capital]]);

test('the wizard goes from the file to the result, with the reconciliation on the way', function () {
    $file = UploadedFile::fake()->createWithContent('income.csv', (string) file_get_contents(base_path('docs/import-samples/income_monthly.csv')));

    Livewire::test(Wizard::class)
        ->set('kind', ImportKind::IncomeMonthly->value)
        ->set('file', $file)
        ->assertSet('step', Wizard::PREVIEW)
        ->assertSee(__('imports.reconciliation.title'))
        ->set('mode', 'partial')
        ->call('confirm')
        ->assertSet('step', Wizard::DONE);

    expect(IncomeEntry::query()->count())->toBe(60);

    $batch = DB::table('import_batches')->sole();
    $this->get(route('data.reconciliation', ['batch' => $batch->id, 'format' => 'csv']))->assertOk();

    // The refused rows come back with their own columns, to be corrected.
    expect($this->get(route('data.import-errors', ['batch' => $batch->id]))->streamedContent())
        ->toContain('net_amount')->toContain('Printing');
});

test('a file short of a column is refused with the column named', function () {
    Livewire::test(Wizard::class)
        ->set('kind', ImportKind::IncomeMonthly->value)
        ->set('file', UploadedFile::fake()->createWithContent('a.csv', "year,month,service\n2019,1,SEM\n"))
        ->assertSet('step', Wizard::UPLOAD)
        ->assertSee('net_amount');
});

test('the payroll and the capital are the general manager\'s to import (§11)', function () {
    $this->actingAs(User::factory()->officeManager()->create());

    Livewire::test(Wizard::class)
        ->assertDontSee(ImportKind::Payroll->label())
        ->set('kind', ImportKind::Payroll->value)
        ->assertForbidden();

    $this->get(route('data.template', ['format' => 'csv', 'kind' => 'payroll']))->assertForbidden();
    $this->get(route('data.template', ['format' => 'csv', 'kind' => 'income_detailed']))->assertOk();
    $this->get(route('data.index'))->assertOk()->assertDontSee(__('imports.batches.title'));
});
