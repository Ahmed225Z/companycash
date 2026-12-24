<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Exports\Dataset;
use App\Exports\Exporter;
use App\Exports\ExportFormat;
use App\Exports\Sheets\ExpensesSheet;
use App\Exports\Writers\CsvWriter;
use App\Exports\Writers\Workbook;
use App\Jobs\BuildExport;
use App\Livewire\Categories\Tree;
use App\Livewire\Dashboard\Period;
use App\Livewire\Expenses\Table;
use App\Livewire\Exports\Tray;
use App\Livewire\Limits\Overview;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/*
| P8.1 — the four screens, in a file.
|
| The task's own test is the first one here, and it is the only claim an
| export really has to answer: a file taken with a month's filter in force
| holds that month's rows and adds up to the figure under the table. It is
| asserted against the table's own query rather than against a figure
| typed into the test, because the two agreeing is the whole point of
| ExpenseQuery owning the filters (D-049).
|
| The acceptance criterion is the second: the CSV opens in Excel with its
| Arabic intact, which comes down to three bytes at the front of the file.
|
| The rest are the decisions: the workbook is the document and the CSV is
| the data (D-050), a file above the threshold is built by a worker and
| collected from the tray (D-051), and every sheet costs the same number
| of queries whatever it holds.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

/**
 * The file a Livewire export action handed to the browser.
 */
function exportedFile(Testable $component): string
{
    $download = data_get($component->effects, 'download');

    expect($download)->not->toBeNull();

    return base64_decode($download['content']);
}

/**
 * The rows of a CSV, headings included, with the byte-order mark removed.
 *
 * @return list<list<string>>
 */
function csvRows(string $contents): array
{
    $contents = str_replace(CsvWriter::BOM, '', $contents);

    return array_map(
        fn (string $line) => str_getcsv($line),
        array_filter(explode("\n", str_replace("\r\n", "\n", $contents)), fn (string $line) => trim($line) !== ''),
    );
}

test('an export taken with a month in force holds that month and adds up to what the table says', function () {
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    // Two in the month on screen, one in the month before it. The third
    // is the control: it is in the data and not in the file.
    Expense::factory()->for_($rent)->on(today())->of(2_500)->create();
    Expense::factory()->for_($power)->on(today()->copy()->startOfMonth())->of(1_250.75)->create();
    Expense::factory()->for_($rent)->on(today()->copy()->subMonthNoOverflow())->of(9_000)->create();

    $table = Livewire::test(Table::class);

    $rows = csvRows(exportedFile($table->call('export', 'csv')));

    // One heading row and the two expenses of the month.
    expect($rows)->toHaveCount(3);

    $amounts = array_column(array_slice($rows, 1), 7);

    expect(Money::sum($amounts))->toBe(Money::of(3_750.75))
        // The figure under the table, asked of the screen itself.
        ->and(Money::sum($amounts))->toBe($table->instance()->query()->total())
        ->and(Money::sum($amounts))->not->toBe(Money::of(12_750.75));
});

test('the csv opens in excel with its arabic intact', function () {
    $category = ExpenseCategory::factory()->named('مصاريف نظافة', 'Cleaning')->create();

    Expense::factory()->for_($category)->on(today())->of(400)->create();

    $csv = exportedFile(Livewire::test(Table::class)->call('export', 'csv'));

    // The three bytes that tell Excel the file is UTF-8. Without them
    // every Arabic name in it is read as the local code page.
    expect($csv)->toStartWith(CsvWriter::BOM)
        ->and($csv)->toContain('مصاريف نظافة')
        ->and($csv)->toContain(__('expenses.fields.spent_at'));
});

test('the headings follow the language the file was asked for in', function () {
    $category = ExpenseCategory::factory()->named('الوقود', 'Fuel')->create();

    Expense::factory()->for_($category)->on(today())->of(300)->create();

    app()->setLocale('en');

    $headings = csvRows(exportedFile(Livewire::test(Table::class)->call('export', 'csv')))[0];

    expect($headings)->toContain('Date spent')
        ->and($headings)->toContain('Amount')
        ->and($headings)->not->toContain('تاريخ الصرف');
});

test('a date and an amount leave as themselves, not as something formatted', function () {
    $category = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    Expense::factory()->for_($category)->on(today())->of(1_200)->create();

    $row = csvRows(exportedFile(Livewire::test(Table::class)->call('export', 'csv')))[1];

    /*
     * The data half of D-050. Format writes figures for a reader — Arabic
     * numerals, a currency beside the amount, a Hijri date in brackets —
     * and none of that can be read back in. A CSV carries what the
     * database holds, which is what makes the round trip in P8.5 possible.
     */
    expect($row[0])->toBe(today()->toDateString())
        ->and($row[7])->toBe('1200.00')
        ->and($row[7])->not->toContain(',');
});

test('a child category leaves with the branch above it written out', function () {
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();

    Expense::factory()->for_($ahmed)->on(today())->of(500)->create();

    $row = csvRows(exportedFile(Livewire::test(Table::class)->call('export', 'csv')))[1];

    // The form the importer in P8.4 reads back.
    expect($row[1])->toBe('السلف > أحمد أشرف');
});

test('the workbook carries a totals row and the csv does not', function () {
    $category = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    Expense::factory()->count(3)->for_($category)->on(today())->of(1_000)->create();

    $sheet = (new ExpensesSheet(Livewire::test(Table::class)->instance()->query()))->sheet();

    expect($sheet->count())->toBe(3)
        ->and($sheet->hasTotals())->toBeTrue();

    // The document half of D-050: the workbook appends the totals row,
    // styles it, and formats the money column as money.
    $workbook = new Workbook($sheet);
    $rows = $workbook->array();

    expect($rows)->toHaveCount(4)
        ->and(end($rows)[0])->toBe(__('exports.totals.rows', ['count' => 3]))
        ->and(end($rows)[7])->toBe(3_000.0)
        // Row one is the heading, row five is the totals row under three.
        ->and(array_keys($workbook->styles(new Worksheet)))->toBe([1, 5])
        ->and($workbook->columnFormats())->toHaveKey('H');

    // While the CSV holds the headings and the three rows, and stops.
    expect(csvRows(exportedFile(Livewire::test(Table::class)->call('export', 'csv'))))->toHaveCount(4);
});

test('the workbook comes out named for its dataset and its period', function () {
    ExpenseCategory::factory()->create();

    Livewire::test(Table::class)
        ->call('export', 'xlsx')
        ->assertFileDownloaded(
            Dataset::Expenses->stem(today()->copy()->startOfMonth()->toDateString().'_'.today()->copy()->endOfMonth()->toDateString()).'.xlsx'
        );
});

test('a format nobody put on the page is answered with nothing at all', function () {
    ExpenseCategory::factory()->create();

    Livewire::test(Table::class)
        ->call('export', 'pdf')
        ->assertNoFileDownloaded()
        ->assertNotDispatched('toast');
});

test('each of the four screens exports what it is showing', function () {
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->withLimits(null, 1_000)->create();
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    // Over its ceiling, which is what puts it on the limits page.
    Expense::factory()->for_($rent)->on(today())->of(4_000)->create();
    Expense::factory()->for_($power)->on(today())->of(600)->create();

    // The categories tree: a row per category, whatever it spent.
    $categories = csvRows(exportedFile(Livewire::test(Tree::class)->call('export', 'csv')));

    expect($categories)->toHaveCount(3)
        ->and(array_column(array_slice($categories, 1), 1))->toContain('الإيجار', 'الكهرباء');

    // The period report: what the money went on, biggest first.
    $report = csvRows(exportedFile(Livewire::test(Period::class)->call('export', 'csv')));

    expect(array_column(array_slice($report, 1), 0))->toBe(['الإيجار', 'الكهرباء'])
        ->and($report[1][4])->toBe(Money::of(4_000));

    // The limits page: the categories that are over, near or short.
    $limits = csvRows(exportedFile(Livewire::test(Overview::class)->call('export', 'csv')));

    expect($limits)->toHaveCount(2)
        ->and($limits[1][0])->toBe('الإيجار')
        // Spent 4,000 against a 1,000 ceiling: 3,000 over.
        ->and($limits[1][9])->toBe(Money::of(3_000));
});

test('a narrowed screen exports what is left of it', function () {
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->create();

    Expense::factory()->for_($rent)->on(today())->of(2_000)->create();
    Expense::factory()->for_($power)->on(today())->of(700)->create();

    // The expenses table, filtered to one category.
    $rows = csvRows(exportedFile(
        Livewire::test(Table::class)
            ->set('category', (string) $rent->getKey())
            ->call('export', 'csv')
    ));

    expect($rows)->toHaveCount(2)
        ->and($rows[1][1])->toBe('الإيجار');

    // The categories tree, searched down to one name.
    $categories = csvRows(exportedFile(
        Livewire::test(Tree::class)->set('search', 'كهرباء')->call('export', 'csv')
    ));

    expect($categories)->toHaveCount(2)
        ->and($categories[1][1])->toBe('الكهرباء');

    // And the limits page opened on one state, which is the export side
    // of D-040: the file is about the state the banner asked about.
    $under = ExpenseCategory::factory()->named('التدريب', 'Training')->withLimits(5_000, null)->create();

    Expense::factory()->for_($under)->on(today())->of(100)->create();

    $exceeded = csvRows(exportedFile(
        Livewire::test(Overview::class)->set('state', 'under_min')->call('export', 'csv')
    ));

    expect(array_column(array_slice($exceeded, 1), 0))->toBe(['التدريب']);
});

test('an export over the threshold is handed to a worker instead of to the browser', function () {
    Queue::fake();

    config(['exports.queue_threshold' => 2]);

    $category = ExpenseCategory::factory()->create();

    Expense::factory()->count(3)->for_($category)->on(today())->of(100)->create();

    Livewire::test(Table::class)
        ->call('export', 'csv')
        // Nothing comes back: the file does not exist yet.
        ->assertNoFileDownloaded()
        ->assertDispatched('toast', message: __('exports.messages.queued'), variant: 'info')
        ->assertDispatched(Tray::QUEUED);

    Queue::assertPushed(BuildExport::class, fn (BuildExport $job) => $job->format === ExportFormat::Csv
        && $job->userId === $this->user->getKey()
        && $job->locale === 'ar');

    // And one row under the threshold is still answered on the spot.
    config(['exports.queue_threshold' => 5_000]);

    Livewire::test(Table::class)->call('export', 'csv')->assertFileDownloaded();
});

test('the file a worker built waits in the tray, for the account that asked for it', function () {
    Storage::fake('local');

    $category = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    Expense::factory()->for_($category)->on(today())->of(1_000)->create();

    $builder = new ExpensesSheet(Livewire::test(Table::class)->instance()->query());

    // Nothing in the tray until a worker has written something.
    Livewire::test(Tray::class)->assertViewHas('count', 0);

    (new BuildExport($builder, ExportFormat::Csv, $this->user->getKey(), 'ar'))
        ->handle(app(Exporter::class));

    $files = app(Exporter::class)->ready($this->user->getKey());

    expect($files)->toHaveCount(1)
        ->and($files[0]['label'])->toBe(Dataset::Expenses->label())
        ->and($files[0]['name'])->toStartWith('expenses-');

    Livewire::test(Tray::class)
        ->assertViewHas('count', 1)
        ->assertSee(Dataset::Expenses->label());

    // Collected through the route and not from a public URL.
    $response = $this->get(route('exports.download', ['name' => $files[0]['name']]));

    $response->assertOk();

    expect($response->streamedContent())->toStartWith(CsvWriter::BOM)
        ->and($response->streamedContent())->toContain('الإيجار');

    // Somebody else's tray is somebody else's.
    $this->actingAs(User::factory()->create())
        ->get(route('exports.download', ['name' => $files[0]['name']]))
        ->assertNotFound();
});

test('the tray says when the file it was waiting for has landed', function () {
    Storage::fake('local');

    $category = ExpenseCategory::factory()->create();

    Expense::factory()->for_($category)->on(today())->of(500)->create();

    $tray = Livewire::test(Tray::class)
        ->dispatch(Tray::QUEUED)
        ->assertSet('waiting', true);

    // Still nothing, so nothing is said.
    $tray->call('check')
        ->assertSet('waiting', true)
        ->assertNotDispatched('toast');

    (new BuildExport(
        new ExpensesSheet(Livewire::test(Table::class)->instance()->query()),
        ExportFormat::Csv,
        $this->user->getKey(),
        'ar',
    ))->handle(app(Exporter::class));

    $tray->call('check')
        ->assertSet('waiting', false)
        ->assertDispatched('toast', message: __('exports.messages.ready'), variant: 'success');
});

test('a worker writes the file in the language it was asked for', function () {
    Storage::fake('local');

    $category = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    Expense::factory()->for_($category)->on(today())->of(1_000)->create();

    $builder = new ExpensesSheet(Livewire::test(Table::class)->instance()->query());

    // Asked for in English, built by a worker with no request behind it.
    (new BuildExport($builder, ExportFormat::Csv, $this->user->getKey(), 'en'))
        ->handle(app(Exporter::class));

    $file = app(Exporter::class)->ready($this->user->getKey())[0];

    $contents = Storage::disk('local')->get(
        app(Exporter::class)->path($this->user->getKey(), $file['name'])
    );

    expect($contents)->toContain('Date spent')
        ->and($contents)->not->toContain('تاريخ الصرف');
});

test('an export costs the same number of queries however many rows it holds', function () {
    /*
    | The ninth guard, and the same rule the tree, the table, the banner,
    | the trash and the dashboard's last row are each held to. A sheet is
    | the easiest place in the system to write an N+1 — a category name
    | per row would do it — which is why the names come out of one tree
    | read (App\Exports\CategoryNames).
    */
    $measure = function (callable $export): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        $export();

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $parent = ExpenseCategory::factory()->create();
    $child = ExpenseCategory::factory()->childOf($parent)->create();

    Expense::factory()->count(4)->for_($child)->on(today())->of(100)->create();

    $sheet = fn () => (new ExpensesSheet(Livewire::test(Table::class)->instance()->query()))->sheet();

    $small = $measure($sheet);

    Expense::factory()->count(100)->for_($child)->on(today())->of(100)->create();

    expect($sheet()->count())->toBe(104)
        ->and($measure($sheet))->toBe($small);
});
