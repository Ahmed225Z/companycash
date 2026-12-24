<?php

use App\Backups\Backup;
use App\Backups\Restore;
use App\Backups\Shape;
use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Queries\ExpenseQuery;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Treasury\Models\Account;
use App\Exports\CategoryNames;
use App\Exports\ExportFormat;
use App\Exports\Sheet;
use App\Exports\Sheets\ExpensesSheet;
use App\Exports\Writers\CsvWriter;
use App\Imports\Importer;
use App\Imports\ImportMode;
use App\Imports\Mapping;
use App\Imports\Readers\CsvReader;
use App\Imports\Readers\XlsxReader;
use App\Models\User;
use App\Support\AnalyticsCache;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| P8.5 — out of the system and back into it, over an empty schema.
|
| Every piece of this has been tested on its own: the sheets in P8.1, the
| backup and the restore in P8.3, the mapping and the preview in P8.4.
| What none of those tests can show is the one thing this task asks about
| — whether what comes out is enough to rebuild what was there. They all
| run against a database that still holds the data, so a field an export
| quietly drops is a field the assertions still find.
|
| So the database is thrown away in the middle of every test here.
| `migrate:fresh` between the export and the import is not decoration: it
| is what makes this a comparison of a file against a ledger instead of a
| ledger against itself (D-061). Afterwards the ids start from one again
| and nothing in the second half of a test can be reading what the first
| half left behind.
|
| Two round trips, because the system has two ways out and they come back
| differently:
|
|  - the backup is the database (D-055), so it comes back exact — ids,
|    deleted rows and settings included — and the test compares the three
|    tables row by row;
|  - a sheet is a screen in a file (D-049), so it comes back as the ledger
|    and not as the rows: new ids, the tree rebuilt from the paths in the
|    category column, and the figures identical to the piastre.
|
| The third test is the boundary between them: the workbook is a document
| and carries a totals row, which is not an expense — the reason D-050
| made the CSV the data half, and the reason the machine's round trip is
| the CSV.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/roundtrip'));
});

/**
 * A ledger worth losing: two branches, three levels, every field on an
 * expense filled in somewhere, and the rows the screens do not show.
 *
 * @return array<string, ExpenseCategory>
 */
function roundTripLedger(): array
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

    // The third level, which is as deep as the tree goes.
    $trip = ExpenseCategory::factory()
        ->named('سلفة سفر', 'Travel advance')
        ->childOf($ahmed)
        ->create();

    $rent = ExpenseCategory::factory()
        ->named('الإيجار', 'Rent')
        ->withLimits(null, 15_000)
        ->create(['code' => '4100']);

    $power = ExpenseCategory::factory()
        ->named('الكهرباء', 'Electricity')
        ->childOf($rent)
        ->create();

    // Nobody has spent anything under this one, and that is its job here.
    $dormant = ExpenseCategory::factory()->named('التسويق', 'Marketing')->create();

    CategoryLimitOverride::factory()
        ->for_($rent)
        ->covering('2026-09-01', '2026-09-30')
        ->withLimits(null, 20_000)
        ->create(['reason' => 'زيادة الإيجار في سبتمبر']);

    Expense::factory()->for_($rent)->on('2026-08-01')->of(12_000)->create([
        'title' => 'إيجار أغسطس، المقر',
        'beneficiary' => 'شركة "النيل" للعقارات',
        'account_id' => Account::query()->where('slug', 'bank')->value('id'),
        'reference' => 'TR-8801',
        'notes' => 'محوّل من حساب البنك',
    ]);

    Expense::factory()->for_($power)->on('2026-08-14')->of(1_250.75)->create([
        'title' => 'كهرباء أغسطس',
        'account_id' => Account::query()->where('slug', 'cash')->value('id'),
    ]);

    Expense::factory()->for_($ahmed)->on('2026-09-02')->of(2_500)->create([
        'title' => 'سلفة',
        'beneficiary' => 'أحمد أشرف',
        'account_id' => Account::query()->where('slug', 'wallet')->value('id'),
    ]);

    Expense::factory()->for_($trip)->on('2026-09-18')->of(3_333.33)->create([
        'title' => 'سفر الإسكندرية',
        'account_id' => Account::query()->where('slug', 'card')->value('id'),
        'reference' => 'INV-12/2026',
    ]);

    Expense::factory()->for_($advances)->on('2026-10-05')->of(900.10)->create([
        'account_id' => Account::query()->where('slug', 'instapay')->value('id'),
    ]);

    // Two rows no sheet carries: a receipt is a file on the private disk,
    // and a deleted expense is on no screen. The backup carries both
    // (D-055), and the last test here is the one that says so.
    Expense::factory()->for_($rent)->on('2026-10-11')->of(640)->create([
        'title' => 'صيانة المصعد',
        'attachment_path' => 'receipts/2026/10/lift.pdf',
    ]);

    Expense::factory()->for_($power)->on('2026-10-20')->of(410.50)->create([
        'title' => 'فاتورة مكرّرة',
    ])->delete();

    Settings::set('company_name', 'إكستريم للمقاولات');
    Settings::set('warn_threshold_percent', 70);

    return compact('advances', 'ahmed', 'trip', 'rent', 'power', 'dormant');
}

/**
 * Throw the database away and put the schema back up, empty.
 *
 * The one line this whole task is about, with two pieces of housekeeping
 * around it that the suite's own arrangements make necessary.
 *
 * The transaction goes first. Every test in the suite runs inside one so
 * that it leaves no trace, and SQLite will not rebuild a database from
 * inside a transaction — so the transaction is unwound, which throws the
 * fixture away. That is not a side effect to be worked around: by this
 * point the file has been taken, and the data being gone is the whole
 * premise of the test.
 *
 * Then the suite is told that the database it has been handing round is
 * not there any more. The whole process shares one in-memory database,
 * kept between tests as an open connection, and `migrate:fresh` builds its
 * schema in a new one — so a test after this one would otherwise be given
 * the emptied connection this test tore down. Clearing the flag makes the
 * next test migrate its own.
 *
 * The cache is retired by hand because nothing else can: the observers
 * that bump it watch models being saved, and a schema dropped from
 * underneath them is not something a model ever hears about.
 */
function rebuildDatabase(): void
{
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    Artisan::call('migrate:fresh', ['--quiet' => true]);

    RefreshDatabaseState::$migrated = false;

    AnalyticsCache::bump();
    Settings::flush();
}

/**
 * The ledger as its own figures, named the way a file names things.
 *
 * Keyed by category path and never by id, because half the round trips
 * here come back with new ids — the file carried `السلف > أحمد أشرف` and
 * not the number 7. What this returns is comparable across a rebuilt
 * database, which is the whole requirement.
 *
 * @return array<string, mixed>
 */
function ledgerFigures(): array
{
    $range = DateRange::unbounded();
    $query = new ExpenseQuery($range);

    $names = CategoryNames::read(app(CategoryTreeService::class));
    $analytics = app(AnalyticsService::class);

    $figures = [
        'categories' => $names->categories->count(),
        'expenses' => $query->count(),
        'total' => $query->total(),
        'tree' => [],
        'own' => [],
        'rollup' => [],
    ];

    foreach ($names->categories as $category) {
        $figures['tree'][$names->path($category->getKey())] = [
            'depth' => (int) $category->depth,
            'parent' => $names->parents($category->getKey()),
        ];
    }

    foreach ([false, true] as $rollup) {
        foreach ($analytics->categories()->totals($range, rollup: $rollup) as $total) {
            /** @var CategoryTotal $total */
            $figures[$rollup ? 'rollup' : 'own'][$names->path($total->categoryId)] = [
                $total->value,
                $total->count,
            ];
        }
    }

    ksort($figures['tree']);
    ksort($figures['own']);
    ksort($figures['rollup']);

    return $figures;
}

/**
 * The expenses sheet with nothing narrowing it: every row the ledger has.
 */
function wholeLedgerSheet(): Sheet
{
    return (new ExpensesSheet(new ExpenseQuery(DateRange::unbounded())))->sheet();
}

/**
 * Every expense as the database holds it, named by its category's path.
 *
 * Read from the models and not from a sheet, which is the whole point of
 * it: the sheet decides which columns leave the system, so comparing one
 * export against another would say nothing about a column the export has
 * stopped carrying — both sides would be missing it. This asks the ledger
 * what it holds, so a field that goes out of the file and comes back
 * empty is a difference.
 *
 * `attachment_path` is not here, and that is not an oversight: a receipt
 * is a file on the private disk and no sheet carries its path (D-055).
 * The backup's own test is where that column is accounted for.
 *
 * @return list<array<string, string|null>>
 */
function ledgerRows(): array
{
    $names = CategoryNames::read(app(CategoryTreeService::class));

    $rows = Expense::query()->get()->map(fn (Expense $expense) => [
        'spent_at' => $expense->spent_at->toDateString(),
        'category' => $names->path($expense->expense_category_id),
        'title' => $expense->title,
        'beneficiary' => $expense->beneficiary,
        'account' => $expense->account?->name,
        'reference' => $expense->reference,
        'amount' => Money::of($expense->amount),
        'currency' => $expense->currency,
        'notes' => $expense->notes,
    ])->all();

    usort($rows, fn (array $a, array $b) => implode('|', $a) <=> implode('|', $b));

    return $rows;
}

/**
 * A sheet's rows in an order that does not depend on ids.
 *
 * Two expenses on one day are ordered by id, and after a round trip the
 * ids are different numbers in a different order — so the rows are
 * compared as a set. What is being asserted is that the file holds the
 * same rows, not that the database handed them out in the same sequence.
 *
 * @return list<list<string|int|float|null>>
 */
function sheetRows(Sheet $sheet): array
{
    $rows = $sheet->rows;

    usort($rows, fn (array $a, array $b) => implode('|', $a) <=> implode('|', $b));

    return $rows;
}

/**
 * Every row of the three tables a backup is made of, as the database
 * holds them — the soft-deleted ones included, which is the point.
 *
 * Read with `select *` and deliberately not through `Shape`. Shape is the
 * format: it is the list of columns a backup carries, and reading both
 * sides of the comparison through it would hide the one fault that
 * matters most here — a column the format has stopped carrying. The
 * database is asked what the tables hold instead, so a column missing
 * from the backup shows up as a column missing after the restore.
 *
 * One difference is forgiven, and only one: a midnight time. A date
 * column written through a model arrives in SQLite as
 * `2026-09-01 00:00:00`, and the backup writes a date as a date and
 * restores it as `2026-09-01` — on purpose, so that a file taken on a
 * developer's SQLite restores onto the server's MySQL (D-055). It is the
 * same day either way, and MySQL's own DATE column never had the time on
 * it to begin with.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function tablesAsRows(): array
{
    $tables = [];

    foreach (array_keys(Shape::TABLES) as $table) {
        $tables[$table] = DB::table($table)
            ->orderBy('id')
            ->get()
            ->map(fn (object $row) => array_map(
                fn (mixed $value) => is_string($value) ? Str::replaceEnd(' 00:00:00', '', $value) : $value,
                (array) $row,
            ))
            ->all();
    }

    return $tables;
}

function roundTripFile(string $name, string $contents): string
{
    $path = storage_path('framework/testing/roundtrip/'.$name);

    File::ensureDirectoryExists(dirname($path));
    File::put($path, $contents);

    return $path;
}

test('the whole database leaves as one file, the schema is rebuilt from nothing, and every figure comes back', function () {
    roundTripLedger();

    $figures = ledgerFigures();
    $tables = tablesAsRows();
    $settings = Settings::all();

    $file = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$file) {
        $file .= $chunk;
    });

    rebuildDatabase();

    // Nothing from here on can be reading what the first half left behind.
    expect(ExpenseCategory::withTrashed()->count())->toBe(0)
        ->and(Expense::withTrashed()->count())->toBe(0)
        ->and(DB::table('settings')->count())->toBe(0);

    // The accounts are not in a backup — they are who is allowed in, not
    // the data (D-055) — so one exists again before the file is read.
    $this->actingAs(User::factory()->create());

    $summary = app(Restore::class)->fromJson($file);

    expect(ledgerFigures())->toEqual($figures)
        // Row by row and column by column, not just the totals: a restore
        // that gets every figure right and loses a category's colour is
        // not a restore.
        ->and(tablesAsRows())->toEqual($tables)
        ->and(Settings::all())->toEqual($settings)
        ->and($summary->categories)->toBe(6)
        ->and($summary->expenses)->toBe(7)
        ->and($summary->limitOverrides)->toBe(1);
});

test('the expenses leave as a csv, the schema is rebuilt from nothing, and the file puts the ledger back', function () {
    $tree = roundTripLedger();

    $figures = ledgerFigures();
    $rows = ledgerRows();
    $sheet = wholeLedgerSheet();

    // The ledger, written down before it is destroyed, so that nothing
    // below this line can pass by comparing two empty databases.
    expect($figures['categories'])->toBe(6)
        ->and($figures['expenses'])->toBe(6)
        ->and($figures['total'])->toBe(Money::of(20_624.18))
        ->and($sheet->count())->toBe(6);

    $path = roundTripFile('expenses.csv', app(CsvWriter::class)->contents($sheet));

    rebuildDatabase();

    expect(ExpenseCategory::count())->toBe(0)
        ->and(Expense::count())->toBe(0);

    $this->actingAs(User::factory()->create());

    $table = app(CsvReader::class)->read($path);

    $outcome = app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        createMissing: true,
        mode: ImportMode::AllOrNothing,
        fileName: 'expenses.csv',
    );

    $after = ledgerFigures();

    // A category nobody spent anything under is not in a sheet of
    // expenses and does not come back from one. That is what the backup
    // is for, and it is the only difference in the figures.
    $dormant = $tree['dormant']->name;

    expect($outcome->failed)->toBe(0)
        ->and($outcome->rolledBack)->toBeFalse()
        ->and($outcome->imported)->toBe($figures['expenses'])
        ->and($after['expenses'])->toBe($figures['expenses'])
        // To the piastre, summed by the database rather than by adding
        // the column up in PHP.
        ->and($after['total'])->toBe($figures['total'])
        ->and($after['tree'])->toEqual(Arr::except($figures['tree'], [$dormant]))
        ->and($after['own'])->toEqual(Arr::except($figures['own'], [$dormant]))
        ->and($after['rollup'])->toEqual(Arr::except($figures['rollup'], [$dormant]))
        ->and($after['categories'])->toBe($figures['categories'] - 1)
        // Every expense, field by field, asked of the ledger rather than
        // of the file: a column the export has stopped carrying is a
        // column that comes back empty here.
        ->and(ledgerRows())->toEqual($rows)
        // And the file taken afterwards is the file taken before it, cell
        // for cell.
        ->and(sheetRows(wholeLedgerSheet()))->toEqual(sheetRows($sheet));
});

test('the tree comes back three levels deep, rebuilt from the paths in the file', function () {
    roundTripLedger();

    $path = roundTripFile('expenses.csv', app(CsvWriter::class)->contents(wholeLedgerSheet()));

    rebuildDatabase();

    $this->actingAs(User::factory()->create());

    $table = app(CsvReader::class)->read($path);

    app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        createMissing: true,
        mode: ImportMode::AllOrNothing,
        fileName: 'expenses.csv',
    );

    $advances = ExpenseCategory::where('name_ar', 'السلف')->sole();
    $ahmed = ExpenseCategory::where('name_ar', 'أحمد أشرف')->sole();
    $trip = ExpenseCategory::where('name_ar', 'سلفة سفر')->sole();

    // Not the exported paths read back, but the tree columns themselves,
    // as CategoryTreeService wrote them while the import walked the path.
    expect($advances->parent_id)->toBeNull()
        ->and($advances->depth)->toBe(0)
        ->and($ahmed->parent_id)->toBe($advances->id)
        ->and($ahmed->depth)->toBe(1)
        ->and($trip->parent_id)->toBe($ahmed->id)
        ->and($trip->depth)->toBe(2)
        ->and($trip->path)->toBe($advances->id.'/'.$ahmed->id)
        // And the money is where the path filed it: under the leaf, with
        // the branch above it keeping its own.
        ->and(Money::of($trip->expenses()->sum('amount')))->toBe(Money::of(3_333.33))
        ->and(Money::of($ahmed->expenses()->sum('amount')))->toBe(Money::of(2_500));
});

test('the workbook is a document, and its totals row is not an expense', function () {
    roundTripLedger();

    $sheet = wholeLedgerSheet();

    Storage::fake('local');

    ExportFormat::Xlsx->writer()->store($sheet, 'roundtrip/expenses.xlsx', 'local');

    rebuildDatabase();

    $this->actingAs(User::factory()->create());

    $table = app(XlsxReader::class)->read(Storage::disk('local')->path('roundtrip/expenses.xlsx'));

    // Partial, because "all or nothing" would refuse the whole file over
    // its own footer — which is the point being made.
    $outcome = app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        createMissing: true,
        mode: ImportMode::Partial,
        fileName: 'expenses.xlsx',
    );

    expect($table->count())->toBe($sheet->count() + 1)
        ->and($outcome->imported)->toBe($sheet->count())
        ->and($outcome->failed)->toBe(1)
        // The refused row is the footer, and the sum that was sitting in
        // its amount column did not become an expense.
        ->and($outcome->failures[0]->cells['spent_at'])->toBe($sheet->totals[0])
        ->and((new ExpenseQuery(DateRange::unbounded()))->total())->toBe($sheet->totals[7]);
});

test('what the sheet leaves behind is what the backup is for', function () {
    roundTripLedger();

    $csv = app(CsvWriter::class)->contents(wholeLedgerSheet());

    $file = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$file) {
        $file .= $chunk;
    });

    expect($csv)->not->toContain('فاتورة مكرّرة')
        ->and($csv)->not->toContain('receipts/2026/10/lift.pdf')
        ->and($file)->toContain('فاتورة مكرّرة')
        ->and($file)->toContain('receipts/2026/10/lift.pdf');
});
