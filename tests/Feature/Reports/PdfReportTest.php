<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Exports\Sheets\ReportSheet;
use App\Livewire\Dashboard\Period;
use App\Models\User;
use App\Reports\ColumnChart;
use App\Reports\PdfDocument;
use App\Reports\PeriodReport;
use App\Reports\Printable;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mpdf\Mpdf;

/*
| P8.2 — the period as a document.
|
| The acceptance criterion is one sentence — the Arabic has to come out
| joined and the right way round — and it is not a thing a test can look
| at. What a test can hold is everything the correct rendering depends on,
| and the first three here do: the file carries the Arabic face it was
| built with and no substitute slipped in beside it, the shaping is turned
| on for that face, and the page is laid out in the direction the language
| reads. Break any one of them and the Arabic breaks with it. The fourth
| thing is a pair of eyes, and this task was signed off with them.
|
| The rest is the report itself: its figures are the dashboard's own, its
| table is the period export's own sheet, and the two things a document
| has that a spreadsheet does not — a chart and a statement of what went
| over — say what the period actually did.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

/**
 * The engine as it was configured, before a byte was written.
 *
 * The three settings the Arabic depends on are properties of the engine
 * rather than marks on the page, so this is where they can be read.
 */
function configuredEngine(DateRange $range): Mpdf
{
    $document = new class extends PdfDocument
    {
        public ?Mpdf $captured = null;

        protected function engine(Printable $report): Mpdf
        {
            return $this->captured = parent::engine($report);
        }
    };

    $document->render(PeriodReport::for($range));

    return $document->captured;
}

/**
 * Every font the finished file carries, by name.
 *
 * @return list<string>
 */
function embeddedFonts(string $pdf): array
{
    preg_match_all('/\/BaseFont\s*\/[A-Z]+\+([A-Za-z0-9-]+)/', $pdf, $matches);

    return array_values(array_unique($matches[1]));
}

function thisMonth(): DateRange
{
    return DatePreset::ThisMonth->range();
}

test('the arabic in a report is carried by the embedded face, with no substitute beside it', function () {
    /*
    | The engine will happily decide for itself that a run of Arabic wants
    | a different typeface and embed one of its own next to ours — which
    | it did, until autoLangToFont was turned off. A report with two
    | Arabic faces in it is a report where half the lines are not the
    | brand's, so the list is asserted whole rather than searched.
    */
    ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    $pdf = app(PdfDocument::class)->render(PeriodReport::for(thisMonth()));

    expect($pdf)->toStartWith('%PDF-')
        ->and(embeddedFonts($pdf))->toBe([
            'IBMPlexSansArabic-Regular',
            'IBMPlexSansArabic-Bold',
        ]);
});

test('the shaping is on for the face the report is set in', function () {
    // Without this the glyphs are the right ones and still unjoined —
    // which is the half of the criterion that is easiest to lose.
    $font = configuredEngine(thisMonth())->fontdata[PdfDocument::FONT];

    expect($font['useOTL'])->toBe(0xFF)
        ->and($font['R'])->toBe('IBMPlexSansArabic-Regular.ttf');
});

test('the page is laid out in the direction the language reads', function () {
    expect(configuredEngine(thisMonth())->directionality)->toBe('rtl');

    app()->setLocale('en');
    flushCaches();

    expect(configuredEngine(thisMonth())->directionality)->toBe('ltr');
});

test('every figure in the summary is the one the dashboard reads', function () {
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();

    Expense::factory()->for_($rent)->on(today())->of(2_500)->create();
    Expense::factory()->for_($rent)->on(today())->of(1_500)->create();

    $range = thisMonth();
    $analytics = app(AnalyticsService::class);
    $report = PeriodReport::for($range);

    expect($report->spending->value)->toBe($analytics->sum($range))
        ->and($report->spending->count)->toBe($analytics->count($range))
        ->and($report->dailyAverage)->toBe($analytics->dailyAverage($range))
        ->and($report->averageTransaction)->toBe($analytics->averageTransaction($range))
        ->and($report->summary()[0]['value'])->toBe(Format::money(4_000));
});

test('the table in the report is the period export own sheet, read out loud', function () {
    /*
    | The point of building the document around ReportSheet rather than
    | around a second query: the file somebody signs off and the file
    | somebody reimports cannot disagree about what the month cost.
    */
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->create();
    $office = ExpenseCategory::factory()->childOf($rent)->named('مكتب القاهرة', 'Cairo office')->create();

    Expense::factory()->for_($office)->on(today())->of(3_200)->create();

    $range = thisMonth();
    $report = PeriodReport::for($range);
    $sheet = (new ReportSheet($range))->sheet();

    expect($report->table->sheet->rows)->toBe($sheet->rows)
        ->and($report->table->sheet->totals)->toBe($sheet->totals)
        // And the reader gets them as words rather than as stored values.
        ->and($report->table->rows()[0])->toContain(Format::money(3_200))
        ->and($sheet->rows[0])->toContain(Money::of(3_200));
});

test('a month with categories over their limit names every one of them', function () {
    // The task's own test: generate a month that has overspending in it
    // and look at what the report says about it.
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 1_000)->create();
    $food = ExpenseCategory::factory()->named('الضيافة', 'Hospitality')->withLimits(null, 500)->create();
    $rent = ExpenseCategory::factory()->named('الإيجار', 'Rent')->withLimits(null, 9_000)->create();

    Expense::factory()->for_($power)->on(today())->of(1_250)->create();
    Expense::factory()->for_($food)->on(today())->of(800)->create();
    Expense::factory()->for_($rent)->on(today())->of(4_000)->create();

    $exceeded = PeriodReport::for(thisMonth())->exceeded();

    $over = array_combine(array_column($exceeded, 'name'), array_column($exceeded, 'over'));

    expect($exceeded)->toHaveCount(2)
        ->and($over['الكهرباء'])->toBe(Format::money(250))
        ->and($over['الضيافة'])->toBe(Format::money(300))
        // The one inside its ceiling is not in the document at all.
        ->and($over)->not->toHaveKey('الإيجار')
        ->and(PeriodReport::for(thisMonth())->overspend())->toBe(Format::money(550));
});

test('a period still running reads its limits today, not on a day that has not happened', function () {
    /*
    | A report of the year asks the limits about the year's last day,
    | which in October is a December nothing has been spent in — so the
    | document would say nothing was ever over. The clamp is what stops
    | the most confident wrong answer in the file.
    */
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 1_000)->create();

    Expense::factory()->for_($power)->on(today())->of(1_400)->create();

    $year = DatePreset::ThisYear->range();

    expect($year->end->isAfter(today()))->toBeTrue()
        ->and(PeriodReport::for($year)->exceeded())->toHaveCount(1);
});

test('the chart counts in days over a month and in months over a year', function () {
    ExpenseCategory::factory()->create();

    $month = PeriodReport::for(thisMonth())->chart;

    expect($month->count())->toBe(today()->daysInMonth);

    flushCaches();

    expect(PeriodReport::for(DatePreset::ThisYear->range())->chart->count())->toBe(12);
});

test('the chart is drawn in the direction the labels are laid out in', function () {
    /*
    | The row of labels under the picture is a table, and the engine
    | mirrors a table in Arabic while leaving the image alone. So the
    | drawing has to mirror itself, or a month reads back to front against
    | its own axis.
    */
    $series = Series::of([
        new SeriesPoint(key: '2026-10-01', label: '1', value: Money::of(900)),
        new SeriesPoint(key: '2026-10-02', label: '2', value: Money::of(0)),
    ]);

    $rtl = ColumnChart::of($series, rtl: true);
    $ltr = ColumnChart::of($series, rtl: false);

    // One bar each: the first point. Where it sits is the whole question.
    preg_match('/<rect x="([\d.]+)"[^>]*rx="2"/', $rtl->svg(), $right);
    preg_match('/<rect x="([\d.]+)"[^>]*rx="2"/', $ltr->svg(), $left);

    expect((float) $right[1])->toBeGreaterThan(400.0)
        ->and((float) $left[1])->toBeLessThan(400.0)
        // The labels never move: the table is what mirrors them.
        ->and($rtl->labels())->toBe(['1', '2']);
});

test('the period filter hands the report over as a pdf', function () {
    ExpenseCategory::factory()->create();

    $download = data_get(
        Livewire::test(Period::class)->call('printReport')->effects,
        'download',
    );

    expect($download)->not->toBeNull()
        ->and($download['name'])->toEndWith('.pdf')
        ->and(base64_decode($download['content']))->toStartWith('%PDF-');
});

test('the report is written in the language it was asked for', function () {
    app()->setLocale('en');

    $report = PeriodReport::for(thisMonth());

    expect($report->summary()[1]['label'])->toBe('Against the period before')
        ->and($report->title())->toBe('Expenses report')
        // The document borrows the report group that P5.1 already wrote;
        // it did not start a second one beside it.
        ->and($report->title())->toBe(__('reports.types.expenses'));
});

test('the report costs the same number of queries however many expenses it covers', function () {
    /*
    | The tenth guard. A report draws a tree, a series, a limit digest and
    | a table, and every one of them is a place to put a query inside a
    | loop — so the whole document is built twice, against four expenses
    | and against a hundred and four, and the two have to agree.
    */
    $measure = function (callable $build): int {
        flushCaches();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        $build();

        $queries = count(DB::connection()->getQueryLog());
        DB::connection()->disableQueryLog();

        return $queries;
    };

    $parent = ExpenseCategory::factory()->create();
    $child = ExpenseCategory::factory()->childOf($parent)->create();

    Expense::factory()->count(4)->for_($child)->on(today())->of(100)->create();

    $build = fn () => PeriodReport::for(thisMonth());

    $small = $measure($build);

    Expense::factory()->count(100)->for_($child)->on(today())->of(100)->create();

    expect($measure($build))->toBe($small);
});
