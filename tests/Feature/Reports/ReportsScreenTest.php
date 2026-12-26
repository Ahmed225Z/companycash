<?php

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Exports\Sheets\GroupedSheet;
use App\Exports\Writers\CsvWriter;
use App\Livewire\Reports\Builder;
use App\Models\User;
use App\Reports\Grouping;
use App\Reports\ReportType;
use App\Support\Format;
use App\Support\Money;
use App\Support\Navigation;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| The reports screen.
|
| One claim carries this screen and it is the first test here: the table
| somebody reads and the file they then download are the same sheet, so
| they cannot disagree. Everything else follows from that — the seven
| reports are seven sheets, the figures in them are the analytics' own,
| and a report nobody wrote is answered with the first one rather than
| with an error (D-067).
|
| The two reports that have no period are the other thing worth holding:
| a subscription is a rate and the limits are a reading of today, so a
| period field over either of them would be a control that does nothing,
| and the screen does not draw one.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);

    flushCaches();
});

/**
 * A period with spending in it, spread so that every grouping has
 * something to group: two categories, two months, two beneficiaries, and
 * expenses that name nobody at all.
 */
function spendingToReportOn(): array
{
    $salaries = ExpenseCategory::factory()->create(['name_ar' => 'الرواتب', 'name_en' => 'Salaries']);
    $advances = ExpenseCategory::factory()->create(['name_ar' => 'السلف', 'name_en' => 'Advances']);

    $month = today()->copy()->startOfMonth();

    Expense::factory()->for_($salaries)->on($month)->of(10000)->create();
    Expense::factory()->for_($salaries)->on($month->copy()->addDays(3))->of(5000)->create();

    Expense::factory()->for_($advances)->on($month->copy()->addDay())->of(3000)
        ->paidTo('أحمد أشرف')->create();
    Expense::factory()->for_($advances)->on($month->copy()->addDays(2))->of(1500)
        ->paidTo('حسام')->create();

    return ['salaries' => $salaries, 'advances' => $advances];
}

/**
 * The file a report's export action handed to the browser.
 */
function downloadedReport(Testable $component): string
{
    $download = data_get($component->effects, 'download');

    expect($download)->not->toBeNull();

    return str_replace(CsvWriter::BOM, '', base64_decode($download['content']));
}

test('the sidebar no longer promises a screen that is not there', function () {
    $reports = collect(Navigation::items())->firstWhere('key', 'reports');

    expect($reports['available'])->toBeTrue()
        ->and($reports['url'])->toBe(route('reports.index'));

    // And it is reachable by name from the command palette, which only
    // ever offers the destinations that exist.
    expect(collect(Navigation::commands())->pluck('url'))
        ->toContain(route('reports.index'));
});

test('the screen answers, and so does every one of the seven reports', function () {
    spendingToReportOn();

    $this->get(route('reports.index'))
        ->assertOk()
        ->assertSee(__('reports.title'));

    foreach (ReportType::cases() as $report) {
        Livewire::test(Builder::class)
            ->set('type', $report->value)
            ->assertOk()
            ->assertSee($report->label());
    }
});

test('the table on screen is the sheet the file is written from', function () {
    $categories = spendingToReportOn();

    $component = Livewire::test(Builder::class)
        ->set('type', ReportType::Expenses->value)
        ->set('group', Grouping::Category->value);

    $sheet = (new GroupedSheet(
        DateRange::preset(DatePreset::ThisMonth),
        Grouping::Category,
    ))->sheet();

    // What the reader sees: the sheet's own rows, through Format.
    foreach ($sheet->rows as $row) {
        $component->assertSee($row[0])
            ->assertSee(Format::money($row[2]));
    }

    // What the file holds: the same rows, raw.
    $csv = downloadedReport($component->call('export', 'csv'));

    expect($csv)->toContain($categories['salaries']->name)
        ->and($csv)->toContain('15000.00')
        ->and($csv)->toContain($sheet->headings()[0]);
});

test('how many rows is said the way the language says it', function () {
    spendingToReportOn();

    Livewire::test(Builder::class)
        ->set('type', ReportType::Expenses->value)
        ->assertSee(trans_choice('reports.totals.rows', 2, ['count' => Format::number(2)]))
        // The choice itself, left unmade, is the thing to watch for: a
        // count alone cannot pick between one row and fourteen in Arabic.
        ->assertDontSee('[2,*]');
});

test('a grouping of the period adds up to the period', function () {
    spendingToReportOn();

    $range = DateRange::preset(DatePreset::ThisMonth);
    $period = app(AnalyticsService::class)->sum($range);

    // The three groupings that cover every expense in the period. The
    // beneficiaries are deliberately not among them — see below.
    foreach ([Grouping::Category, Grouping::Month, Grouping::Account] as $grouping) {
        $sheet = (new GroupedSheet($range, $grouping))->sheet();

        $column = array_search('total', $sheet->keys(), true);

        expect(Money::sum(array_column($sheet->rows, $column)))->toBe($period);
    }
});

test('the beneficiaries come to less than the period, because some expenses name nobody', function () {
    spendingToReportOn();

    $range = DateRange::preset(DatePreset::ThisMonth);
    $sheet = (new GroupedSheet($range, Grouping::Beneficiary))->sheet();

    $column = array_search('total', $sheet->keys(), true);
    $rows = Money::sum(array_column($sheet->rows, $column));
    $period = app(AnalyticsService::class)->sum($range);

    expect($rows)->toBe('4500.00')
        ->and(Money::greaterThan($period, $rows))->toBeTrue();

    // And the footer is the period's own total rather than the sum of the
    // column, so the difference is visible instead of being hidden by a
    // footer that agrees with rows that do not cover everything.
    expect($sheet->totals[array_search('total', $sheet->keys(), true)])->toBe($period);
});

test('the yearly report is the monthly report gathered up', function () {
    spendingToReportOn();

    $range = DateRange::preset(DatePreset::ThisYear);

    $months = (new GroupedSheet($range, Grouping::Month))->sheet();
    $years = (new GroupedSheet($range, Grouping::Year))->sheet();

    $monthTotal = array_search('total', $months->keys(), true);
    $yearTotal = array_search('total', $years->keys(), true);

    expect($years->rows)->toHaveCount(1)
        ->and($years->rows[0][$yearTotal])
        ->toBe(Money::sum(array_column($months->rows, $monthTotal)));
});

test('a report nobody wrote is answered with the first one', function () {
    Livewire::withQueryParams(['report' => 'nonsense', 'group' => 'nonsense'])
        ->test(Builder::class)
        ->assertOk()
        ->assertSee(ReportType::Expenses->label())
        ->assertSee(Grouping::Category->label());
});

test('the period the form shows is the period the report is read over', function () {
    Livewire::withQueryParams(['period' => 'nonsense'])
        ->test(Builder::class)
        ->assertSet('preset', DatePreset::ThisMonth->value)
        ->assertSet('from', '')
        ->assertSet('to', '');

    // And typing a date is choosing the custom period, whichever was
    // showing before it.
    Livewire::test(Builder::class)
        ->set('from', today()->copy()->subDays(10)->toDateString())
        ->assertSet('preset', DatePreset::Custom->value);
});

test('every period the form offers is a period the report is read over', function () {
    // The dashboard's filter refuses a preset its chips do not offer, and
    // this screen offers them all — so each one has to survive the round
    // trip rather than being quietly answered with this month.
    foreach (DatePreset::cases() as $preset) {
        if ($preset === DatePreset::Custom) {
            continue;
        }

        Livewire::test(Builder::class)
            ->set('preset', $preset->value)
            ->assertSet('preset', $preset->value);
    }

    // And the custom period, which has no meaning without its two ends,
    // opens on the period that was showing rather than refusing to be
    // chosen at all.
    Livewire::test(Builder::class)
        ->set('preset', DatePreset::LastMonth->value)
        ->set('preset', DatePreset::Custom->value)
        ->assertSet('preset', DatePreset::Custom->value)
        ->assertSet('from', today()->copy()->subMonthNoOverflow()->startOfMonth()->toDateString())
        ->assertSet('to', today()->copy()->subMonthNoOverflow()->endOfMonth()->toDateString());
});

test('the dashboard still refuses a period its own chips do not offer', function () {
    // The list is a parameter now, and the default is the one the
    // dashboard has always been read with.
    expect(DateRange::fromQuery('all_time')->preset)->toBe(DatePreset::ThisMonth)
        ->and(DateRange::fromQuery('all_time', null, null, DatePreset::cases())->preset)
        ->toBe(DatePreset::AllTime);
});

test('the two reports that have no period are not given a period field', function () {
    foreach ([ReportType::Subscriptions, ReportType::Limits] as $report) {
        Livewire::test(Builder::class)
            ->set('type', $report->value)
            ->assertDontSee('report-period')
            ->assertSee($report->note());
    }

    Livewire::test(Builder::class)
        ->set('type', ReportType::Monthly->value)
        ->assertSee('report-period');
});

test('every report prints as the table that is on screen', function () {
    spendingToReportOn();

    foreach (ReportType::cases() as $report) {
        $download = data_get(
            Livewire::test(Builder::class)
                ->set('type', $report->value)
                ->assertSee(__('reports.document.menu'))
                ->call('printReport')
                ->effects,
            'download',
        );

        expect($download['name'])->toEndWith('.pdf')
            ->and(base64_decode($download['content']))->toStartWith('%PDF-');
    }
});

test('an empty period says so instead of showing an empty table', function () {
    Livewire::withQueryParams(['period' => DatePreset::Today->value])
        ->test(Builder::class)
        ->set('type', ReportType::Beneficiaries->value)
        ->assertSee(__('reports.no_data'));
});
