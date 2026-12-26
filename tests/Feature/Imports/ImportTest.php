<?php

use App\Backups\Backup;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Treasury\Models\Account;
use App\Exports\Column as SheetColumn;
use App\Exports\Dataset;
use App\Exports\ExportFormat;
use App\Exports\Sheet;
use App\Exports\Writers\CsvWriter;
use App\Imports\Batches;
use App\Imports\Field;
use App\Imports\Importer;
use App\Imports\ImportKind;
use App\Imports\ImportMode;
use App\Imports\Mapping;
use App\Imports\Readers\CsvReader;
use App\Imports\Readers\JsonReader;
use App\Imports\Readers\XlsxReader;
use App\Imports\Table;
use App\Imports\TemplateSheet;
use App\Livewire\Imports\Wizard;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\ExpenseCategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| P8.4 — the import with its column mapping and its preview.
|
| The acceptance criterion is the first test and it is the task's own
| words: a file with three bad rows in it, and the preview showing them
| before anything is written. The second is the other half of it — "all
| or nothing" meaning all or nothing, the categories it created included.
|
| The rest are the decisions: one Table whatever the format (D-056), one
| parse path for the dry run and the import so the preview cannot lie
| (D-057), the batch recorded outside the transaction so a rollback does
| not erase the record of itself (D-058), categories created through the
| action and never inserted (D-059), and a backup recognised by its own
| contents rather than by a tab (D-060).
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

// The files these tests write are real files on the disk, because that is
// what the readers are given. They go when the test does.
afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/imports'));
});

/**
 * Advances with a person under it, and a second branch.
 *
 * @return array<string, ExpenseCategory>
 */
function importTree(): array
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

/**
 * The heading row an exported Arabic sheet carries.
 *
 * @return list<string>
 */
function arabicHeadings(): array
{
    return array_map(fn (Field $field) => __('expenses.fields.'.$field->value, [], 'ar'), Field::cases());
}

/**
 * A row in the order the headings are written.
 *
 * @param  array<string, string>  $values
 * @return list<string>
 */
function importRow(array $values): array
{
    return array_map(fn (Field $field) => $values[$field->value] ?? '', Field::cases());
}

/**
 * @param  list<list<string>>  $rows
 */
function csvFile(array $rows, string $name = 'expenses.csv', string $separator = ','): string
{
    $lines = array_map(
        fn (array $row) => implode($separator, array_map(
            fn (string $cell) => '"'.str_replace('"', '""', $cell).'"',
            $row,
        )),
        $rows,
    );

    return writeFile($name, CsvWriter::BOM.implode("\r\n", $lines)."\r\n");
}

function writeFile(string $name, string $contents): string
{
    $path = storage_path('framework/testing/imports/'.uniqid().'-'.$name);

    File::ensureDirectoryExists(dirname($path));
    File::put($path, $contents);

    return $path;
}

function readCsv(string $path): Table
{
    return app(CsvReader::class)->read($path);
}

/**
 * The file the acceptance criterion describes: five rows, three of them
 * wrong, and each one wrong in a different way.
 */
function threeBadRows(): string
{
    return csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'الإيجار', 'amount' => '12000', 'title' => 'إيجار أكتوبر']),
        importRow(['spent_at' => 'الخميس', 'category' => 'الإيجار', 'amount' => '900']),
        importRow(['spent_at' => '2026-10-03', 'category' => 'الإيجار', 'amount' => 'ألف جنيه']),
        importRow(['spent_at' => '2026-10-04', 'category' => 'بند مش موجود', 'amount' => '500']),
        importRow(['spent_at' => '2026-10-05', 'category' => 'السلف > أحمد أشرف', 'amount' => '2500']),
    ]);
}

test('a file with three bad rows has them in the preview before anything is written', function () {
    importTree();

    $table = readCsv(threeBadRows());
    $mapping = Mapping::guess($table);

    $preview = app(Importer::class)->preview($table, $mapping, createMissing: false);

    expect($preview->rows)->toBe(5)
        ->and($preview->valid)->toBe(2)
        ->and($preview->invalid)->toBe(3)
        // Reported by the line each one is on in the file, counting the
        // heading row as row one.
        ->and(array_map(fn ($draft) => $draft->number, $preview->failures))->toBe([3, 4, 5])
        // Every row of the file is in the sample, the bad ones included:
        // the reader is checking that the columns line up.
        ->and(count($preview->sample))->toBe(5)
        ->and(Expense::count())->toBe(0);
});

test('every row says what is wrong with it, and a row with two faults says both', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => 'امبارح', 'category' => 'الإيجار', 'amount' => 'كتير']),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: false);

    expect($preview->failures[0]->errors)->toHaveCount(2)
        ->and($preview->failures[0]->reason())->toContain('امبارح')
        ->and($preview->failures[0]->reason())->toContain('كتير');
});

test('one bad row rolls the whole file back when the reader asked for all or nothing', function () {
    importTree();

    $table = readCsv(threeBadRows());

    $outcome = app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        createMissing: false,
        mode: ImportMode::AllOrNothing,
        fileName: 'expenses.csv',
    );

    expect($outcome->rolledBack)->toBeTrue()
        ->and($outcome->imported)->toBe(0)
        ->and(Expense::count())->toBe(0);
});

test('importing what is valid writes the good rows and leaves the rest out', function () {
    importTree();

    $table = readCsv(threeBadRows());

    $outcome = app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        createMissing: false,
        mode: ImportMode::Partial,
        fileName: 'expenses.csv',
    );

    expect($outcome->rolledBack)->toBeFalse()
        ->and($outcome->imported)->toBe(2)
        ->and($outcome->failed)->toBe(3)
        ->and(Expense::count())->toBe(2)
        ->and(Money::of(Expense::sum('amount')))->toBe('14500.00');
});

test('the columns are recognised from the headings, in either language', function (string $locale) {
    importTree();

    $headings = array_map(fn (Field $field) => __('expenses.fields.'.$field->value, [], $locale), Field::cases());

    $table = readCsv(csvFile([$headings, importRow(['spent_at' => '2026-10-01', 'category' => 'الإيجار', 'amount' => '100'])]));

    $mapping = Mapping::guess($table);

    expect($mapping->complete())->toBeTrue()
        ->and($mapping->column(Field::SpentAt))->toBe(0)
        ->and($mapping->column(Field::Amount))->toBe(6);
})->with(['ar', 'en']);

test('a heading that only contains the name is recognised too, and the exact one wins', function () {
    importTree();

    $table = readCsv(csvFile([
        ['تاريخ الصرف الفعلي', 'البند', 'القيمة بالجنيه', 'القيمة'],
        ['2026-10-01', 'الإيجار', '١٢٠٠', '1200'],
    ]));

    $mapping = Mapping::guess($table);

    expect($mapping->column(Field::SpentAt))->toBe(0)
        ->and($mapping->column(Field::Category))->toBe(1)
        // Column 3 is called exactly "the amount"; column 2 only contains
        // the word, so the exact match takes the field.
        ->and($mapping->column(Field::Amount))->toBe(3);
});

test('a file whose headings mean nothing is mapped by hand', function () {
    importTree();

    $table = readCsv(csvFile([
        ['A', 'B', 'C'],
        ['2026-10-01', 'الإيجار', '1200'],
    ]));

    expect(Mapping::guess($table)->complete())->toBeFalse();

    $mapping = Mapping::of([
        'spent_at' => '0',
        'category' => '1',
        'amount' => '2',
        // Chosen and then changed back to "not imported".
        'notes' => '',
        // A column that is not in the file at all is dropped rather than
        // trusted.
        'title' => '9',
    ], $table);

    expect($mapping->complete())->toBeTrue()
        ->and($mapping->has(Field::Title))->toBeFalse();

    $outcome = app(Importer::class)->import($table, $mapping, false, ImportMode::AllOrNothing, 'a.csv');

    expect($outcome->imported)->toBe(1);
});

test('the required fields that were not mapped are named, and nothing is previewed without them', function () {
    importTree();

    $table = readCsv(csvFile([['A', 'B'], ['2026-10-01', '1200']]));

    $missing = array_map(fn (Field $field) => $field->value, Mapping::of(['spent_at' => '0'], $table)->missing());

    expect($missing)->toBe(['category', 'amount']);
});

test('a path two levels deep files the money under the person and not the branch', function () {
    $tree = importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-05', 'category' => 'السلف > أحمد أشرف', 'amount' => '2500']),
    ]));

    app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::AllOrNothing, 'a.csv');

    expect(Expense::sole()->expense_category_id)->toBe($tree['ahmed']->id);
});

test('a single name resolves when one category answers to it, and refuses the row when two do', function () {
    $tree = importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-05', 'category' => 'أحمد أشرف', 'amount' => '2500']),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: false);

    expect($preview->invalid)->toBe(0)
        ->and($preview->sample[0]->attributes['expense_category_id'])->toBe($tree['ahmed']->id);

    // A second Ahmed, somewhere else in the tree.
    ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($tree['rent'])->create();

    $second = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: false);

    expect($second->invalid)->toBe(1)
        ->and($second->failures[0]->reason())->toContain('أحمد أشرف');
});

test('a category is found by its code as well as by its name', function () {
    $tree = importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-05', 'category' => '5100', 'amount' => '300']),
    ]));

    app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::AllOrNothing, 'a.csv');

    expect(Expense::sole()->expense_category_id)->toBe($tree['advances']->id);
});

test('the preview counts the categories it would create without creating any of them', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'المرافق > الكهرباء', 'amount' => '800']),
        importRow(['spent_at' => '2026-10-02', 'category' => 'المرافق > الكهرباء', 'amount' => '900']),
        importRow(['spent_at' => '2026-10-03', 'category' => 'المرافق > المياه', 'amount' => '120']),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: true);

    expect($preview->invalid)->toBe(0)
        // Two paths and not three: the same path twice is one new branch.
        ->and($preview->newCategoryCount())->toBe(2)
        ->and(ExpenseCategory::count())->toBe(3);
});

test('a missing category is created through the tree service, with its depth and path', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'المرافق > الكهرباء', 'amount' => '800']),
    ]));

    $outcome = app(Importer::class)->import($table, Mapping::guess($table), true, ImportMode::AllOrNothing, 'a.csv');

    $electricity = ExpenseCategory::where('name_ar', 'الكهرباء')->sole();
    $utilities = ExpenseCategory::where('name_ar', 'المرافق')->sole();

    expect($outcome->categoriesCreated)->toBe(2)
        ->and($utilities->depth)->toBe(0)
        ->and($utilities->path)->toBe('')
        ->and($electricity->parent_id)->toBe($utilities->id)
        ->and($electricity->depth)->toBe(1)
        ->and($electricity->path)->toBe((string) $utilities->id)
        ->and($electricity->slug)->not->toBe('')
        ->and(Expense::sole()->expense_category_id)->toBe($electricity->id);
});

test('with creating turned off, an unknown category is a refused row and not a new branch', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'المرافق', 'amount' => '800']),
    ]));

    $outcome = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::Partial, 'a.csv');

    expect($outcome->imported)->toBe(0)
        ->and($outcome->failed)->toBe(1)
        ->and(ExpenseCategory::count())->toBe(3);
});

test('a rollback takes the categories the import created with it', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'المرافق > الكهرباء', 'amount' => '800']),
        importRow(['spent_at' => 'مش تاريخ', 'category' => 'الإيجار', 'amount' => '900']),
    ]));

    $outcome = app(Importer::class)->import($table, Mapping::guess($table), true, ImportMode::AllOrNothing, 'a.csv');

    expect($outcome->rolledBack)->toBeTrue()
        ->and(Expense::count())->toBe(0)
        ->and(ExpenseCategory::count())->toBe(3);
});

test('a path deeper than the tree allows is refused rather than flattened', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'أ > ب > ج > د', 'amount' => '800']),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: true);

    expect($preview->invalid)->toBe(1)
        ->and($preview->failures[0]->reason())->toContain('أ > ب > ج > د');
});

test('a date, a figure and an account are read however the file writes them', function () {
    importTree();

    $bank = Account::query()->where('slug', 'bank')->firstOrFail();
    $cash = Account::query()->where('slug', 'cash')->firstOrFail();

    $table = readCsv(csvFile([
        arabicHeadings(),
        // Day-first, Arabic-Indic digits with a thousands separator, and a
        // currency symbol in the cell — and the account by the payment
        // method word a sheet exported before P12.5 carries, which each
        // account still answers to (Account::LEGACY_METHODS).
        importRow(['spent_at' => '05/10/2026', 'category' => 'الإيجار', 'amount' => '١٢,٥٠٠٫٥٠ ج.م', 'account' => 'تحويل بنكي']),
        // An Excel serial — what a date column looks like in a CSV saved
        // out of Excel with no format on it — and the account by its slug
        // rather than by the name on screen.
        importRow(['spent_at' => '46295', 'category' => 'الإيجار', 'amount' => '1200', 'account' => 'cash']),
        // And by the name it is actually called, which is what a file this
        // system exported today writes.
        importRow(['spent_at' => '2026-09-15', 'category' => 'الإيجار', 'amount' => '500', 'account' => $bank->name_ar]),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: false);

    expect($preview->invalid)->toBe(0)
        ->and($preview->sample[0]->attributes['spent_at'])->toBe('2026-10-05')
        ->and($preview->sample[0]->attributes['amount'])->toBe('12500.50')
        ->and($preview->sample[0]->attributes['account_id'])->toBe($bank->getKey())
        ->and($preview->sample[1]->attributes['spent_at'])->toBe('2026-09-30')
        ->and($preview->sample[1]->attributes['account_id'])->toBe($cash->getKey())
        ->and($preview->sample[2]->attributes['account_id'])->toBe($bank->getKey());
});

test('a figure that is not greater than zero is refused, and so is an account nobody has', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'الإيجار', 'amount' => '0']),
        importRow(['spent_at' => '2026-10-02', 'category' => 'الإيجار', 'amount' => '(900)']),
        importRow(['spent_at' => '2026-10-03', 'category' => 'الإيجار', 'amount' => '900', 'account' => 'شيك']),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: false);

    expect($preview->invalid)->toBe(3)
        ->and($preview->failures[2]->reason())->toContain('شيك');
});

test('a row that names no account at all lands on the default one', function () {
    importTree();

    $default = Account::query()->where('is_default', true)->firstOrFail();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-04', 'category' => 'الإيجار', 'amount' => '750']),
    ]));

    $result = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::AllOrNothing, 'a.csv');

    expect($result->imported)->toBe(1)
        // Nothing written in the cell means nothing decided, and
        // CreateExpense answers it the way it answers the form.
        ->and(Expense::sole()->account_id)->toBe($default->getKey());
});

test('a semicolon-separated file is the same file', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'الإيجار', 'amount' => '1200']),
    ], 'expenses.csv', ';'));

    expect($table->headings[0])->toBe('تاريخ الصرف')
        ->and(Mapping::guess($table)->complete())->toBeTrue();
});

test('blank lines are not rows, and the rows after them keep their own numbers', function () {
    importTree();

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'الإيجار', 'amount' => '1200']),
        ['', '', '', '', '', '', '', '', ''],
        importRow(['spent_at' => 'مش تاريخ', 'category' => 'الإيجار', 'amount' => '1200']),
    ]));

    $preview = app(Importer::class)->preview($table, Mapping::guess($table), createMissing: false);

    expect($table->count())->toBe(2)
        ->and($preview->failures[0]->number)->toBe(4);
});

test('a workbook this system wrote reads back as the same rows', function () {
    importTree();

    $sheet = new Sheet(
        dataset: Dataset::Expenses,
        name: 'x',
        fileName: 'x',
        columns: array_map(fn (Field $field) => match ($field) {
            Field::SpentAt => SheetColumn::date($field->value, $field->label()),
            Field::Amount => SheetColumn::money($field->value, $field->label()),
            default => SheetColumn::text($field->value, $field->label()),
        }, Field::cases()),
        rows: [
            ['2026-10-05', 'السلف > أحمد أشرف', 'سلفة', 'أحمد أشرف', 'نقدي', 'RC-1', '2500.00', 'EGP', '', ''],
        ],
    );

    Storage::fake('local');

    ExportFormat::Xlsx->writer()->store($sheet, 'imports/book.xlsx', 'local');

    $table = app(XlsxReader::class)->read(Storage::disk('local')->path('imports/book.xlsx'));

    $outcome = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::AllOrNothing, 'book.xlsx');

    expect($outcome->imported)->toBe(1)
        ->and(Expense::sole()->spent_at->toDateString())->toBe('2026-10-05')
        ->and(Expense::sole()->amount)->toBe('2500.00');
});

test('rows of JSON import like rows of a spreadsheet', function () {
    importTree();

    $path = writeFile('rows.json', (string) json_encode([
        ['spent_at' => '2026-10-01', 'category' => 'الإيجار', 'amount' => 12000, 'title' => 'إيجار'],
        ['spent_at' => '2026-10-02', 'category' => 'الإيجار', 'amount' => 900],
    ], JSON_UNESCAPED_UNICODE));

    $table = app(JsonReader::class)->read($path);

    expect($table->headings)->toContain('spent_at')
        // A record that is missing a key is not a record with an error in
        // it: JSON leaves out what has no value.
        ->and($table->rowNumber(0))->toBe(1);

    $outcome = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::AllOrNothing, 'rows.json');

    expect($outcome->imported)->toBe(2);
});

test('every import is recorded, and a rollback is recorded as having happened', function () {
    importTree();

    $table = readCsv(threeBadRows());
    $mapping = Mapping::guess($table);

    $batches = app(Batches::class);

    $preview = app(Importer::class)->preview($table, $mapping, createMissing: false);
    $id = $batches->previewed(null, 'expenses.csv', $preview);

    expect(DB::table('import_batches')->count())->toBe(1)
        ->and(DB::table('import_batches')->first()->status)->toBe('previewed');

    // Previewed again after a correction: the same batch, not a second one.
    $batches->previewed($id, 'expenses.csv', $preview);

    expect(DB::table('import_batches')->count())->toBe(1);

    $outcome = app(Importer::class)->import($table, $mapping, false, ImportMode::AllOrNothing, 'expenses.csv', $id);

    $batch = DB::table('import_batches')->sole();

    expect(DB::table('import_batches')->count())->toBe(1)
        ->and($batch->status)->toBe('failed')
        ->and($batch->rows_total)->toBe(5)
        ->and($batch->rows_imported)->toBe(0)
        ->and($batch->rows_failed)->toBe(1)
        ->and($batch->user_id)->toBe($this->user->id)
        ->and($outcome->batchId)->toBe((int) $batch->id);
});

test('the error file lists the refused rows, and only for the account that imported them', function () {
    importTree();

    $table = readCsv(threeBadRows());

    $outcome = app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        false,
        ImportMode::Partial,
        'expenses.csv',
    );

    $response = $this->get(route('data.import-errors', ['batch' => $outcome->batchId]));

    $response->assertOk();

    $body = $response->streamedContent();

    expect($body)->toStartWith(CsvWriter::BOM)
        ->and($body)->toContain(__('imports.report.reason'))
        // The row numbers, as the file counts them.
        ->and($body)->toContain('3')
        ->and($body)->toContain('4')
        ->and($body)->toContain('5');

    $this->actingAs(User::factory()->officeManager()->create())
        ->get(route('data.import-errors', ['batch' => $outcome->batchId]))
        ->assertNotFound();
});

test('the empty template carries the columns the import reads, and imports when filled in', function () {
    importTree();

    $response = $this->get(route('data.template', ['format' => 'csv']));

    $response->assertOk();

    $contents = $response->streamedContent();

    expect($contents)->toStartWith(CsvWriter::BOM)
        // Annex C's headings, in its order.
        ->and((new TemplateSheet(ImportKind::Expenses))->sheet()->keys())
        ->toBe(['date', 'category', 'department', 'amount', 'description', 'payment_method', 'beneficiary']);

    // Filled in and sent back, headings untouched.
    $path = writeFile('template.csv', $contents.'"2026-10-01","الإيجار","مشترك","1200","","",""'."\r\n");

    $table = readCsv($path);

    expect(Mapping::guess($table)->complete())->toBeTrue();

    $outcome = app(Importer::class)->import($table, Mapping::guess($table), false, ImportMode::AllOrNothing, 'template.csv');

    expect($outcome->imported)->toBe(1);

    $this->get(route('data.template', ['format' => 'json']))->assertNotFound();
});

test('the wizard walks from the file to the result', function () {
    importTree();

    Livewire::test(Wizard::class)
        ->assertSet('step', Wizard::UPLOAD)
        ->set('file', UploadedFile::fake()->createWithContent('expenses.csv', File::get(threeBadRows())))
        ->assertHasNoErrors()
        ->assertSet('step', Wizard::MAP)
        // Guessed, and complete, from the Arabic headings.
        ->assertSet('columns.spent_at', '0')
        ->assertSet('columns.amount', '6')
        // The acceptance criterion, read off the screen: with creating
        // turned off, this file's three bad rows are three bad rows.
        ->set('createMissing', false)
        ->call('toPreview')
        ->assertSet('step', Wizard::PREVIEW)
        ->assertSet('summary.rows', 5)
        ->assertSet('summary.invalid', 3)
        ->set('mode', ImportMode::Partial->value)
        ->call('confirm')
        ->assertSet('step', Wizard::DONE)
        ->assertSet('result.imported', 2)
        ->assertDispatched('expenses-changed');

    expect(Expense::count())->toBe(2)
        ->and(DB::table('import_batches')->sole()->status)->toBe('imported');
});

test('the wizard will not preview a file whose required columns are not mapped', function () {
    importTree();

    Livewire::test(Wizard::class)
        ->set('file', UploadedFile::fake()->createWithContent('expenses.csv', "A,B\r\n2026-10-01,1200\r\n"))
        ->assertSet('step', Wizard::MAP)
        ->call('toPreview')
        ->assertHasErrors(['columns.spent_at', 'columns.category', 'columns.amount'])
        ->assertSet('step', Wizard::MAP);
});

test('a file this import does not read is refused at the upload', function () {
    Livewire::test(Wizard::class)
        ->set('file', UploadedFile::fake()->createWithContent('notes.pdf', 'not a spreadsheet'))
        ->assertHasErrors(['file'])
        ->assertSet('step', Wizard::UPLOAD)
        ->set('file', UploadedFile::fake()->createWithContent('empty.csv', "البند,القيمة\r\n"))
        ->assertHasErrors(['file'])
        ->assertSet('step', Wizard::UPLOAD);
});

test('a backup is recognised by its contents and restores instead of importing', function () {
    $tree = importTree();

    Expense::factory()->for_($tree['rent'])->of(12000)->on('2026-10-01')->create();

    $backup = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$backup) {
        $backup .= $chunk;
    });

    // Everything goes, and the file is what comes back.
    Expense::query()->forceDelete();
    DB::table('expense_categories')->delete();

    Livewire::test(Wizard::class)
        ->set('file', UploadedFile::fake()->createWithContent('companycash-backup.json', $backup))
        ->assertSet('step', Wizard::RESTORE)
        ->call('restore')
        ->assertSet('step', Wizard::DONE)
        ->assertSet('result.kind', 'backup')
        ->assertSet('result.expenses', 1);

    expect(Expense::count())->toBe(1)
        ->and(ExpenseCategory::count())->toBe(3)
        ->and(Expense::sole()->expense_category_id)->toBe($tree['rent']->id)
        ->and(DB::table('import_batches')->sole()->type)->toBe(Batches::BACKUP);
});

test('a backup written in a format this version does not read is refused before anything is replaced', function () {
    importTree();

    $file = (string) json_encode([
        'format' => 99,
        'categories' => [],
        'expenses' => [],
    ]);

    Livewire::test(Wizard::class)
        ->set('file', UploadedFile::fake()->createWithContent('backup.json', $file))
        ->assertHasErrors(['file'])
        ->assertSet('step', Wizard::UPLOAD);

    expect(ExpenseCategory::count())->toBe(3);
});

test('the import is reached from the data screen', function () {
    $this->get(route('data.index'))
        ->assertOk()
        ->assertSeeLivewire(Wizard::class)
        ->assertSee(__('imports.title'));
});

test('Appendix B is a tree the import tool reads, by a path or by a single name', function () {
    /*
     * The second half of P12.4's acceptance criterion: the tree seeds and
     * imports with the tool that is already here. Nothing is created —
     * `createMissing: false` — so every row that lands is a row whose
     * category the resolver found in Appendix B by what the file calls
     * it: the arrow path the exports write, and a bare name where only
     * one category in the tree answers to it.
     *
     * And each expense arrives with the department of the band it was
     * filed under, which is P12.3's rule reading the new tree.
     */
    $this->seed(ExpenseCategorySeeder::class);

    $table = readCsv(csvFile([
        arabicHeadings(),
        importRow(['spent_at' => '2026-10-01', 'category' => 'تكلفة المكان > كهربا', 'amount' => '9000']),
        importRow(['spent_at' => '2026-10-02', 'category' => 'نثريات', 'amount' => '600']),
        importRow(['spent_at' => '2026-10-03', 'category' => 'مرتبات برمجة', 'amount' => '125000']),
        importRow(['spent_at' => '2026-10-04', 'category' => 'سيرفرات واستضافة > WHMCS', 'amount' => '1200']),
    ]));

    $before = ExpenseCategory::count();

    $outcome = app(Importer::class)->import(
        $table,
        Mapping::guess($table),
        createMissing: false,
        mode: ImportMode::AllOrNothing,
        fileName: 'expenses.csv',
    );

    $filedUnder = fn (string $slug) => Expense::query()
        ->whereRelation('category', 'slug', $slug)
        ->sole();

    expect($outcome->imported)->toBe(4)
        ->and($outcome->rolledBack)->toBeFalse()
        ->and(ExpenseCategory::count())->toBe($before)
        ->and($filedUnder('place-cost-electricity')->department->slug)->toBe('shared')
        ->and($filedUnder('administrative-expenses-sundries')->amount)->toBe('600.00')
        ->and($filedUnder('salaries-engineering')->department->slug)->toBe('programming')
        ->and($filedUnder('servers-hosting-whmcs')->department->slug)->toBe('hosting');
});
