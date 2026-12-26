<?php

namespace App\Livewire\Reports;

use App\Domain\Catalog\Models\Service;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Organization\Models\Employee;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\ClientCostsSheet;
use App\Livewire\Concerns\ExportsData;
use App\Livewire\Concerns\PrintsReport;
use App\Reports\Grouping;
use App\Reports\PeriodReport;
use App\Reports\Printable;
use App\Reports\ReadableTable;
use App\Reports\ReportType;
use App\Reports\SheetReport;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The reports screen: a report assembled from three answers, read before
 * it is downloaded.
 *
 * What makes this screen honest is that there is no second version of the
 * figures on it. The report is a Sheet — the same object the workbook,
 * the CSV and the PDF are written from — and the table on screen is that
 * sheet read out loud by ReadableTable. Nothing here queries, sums or
 * rounds anything: the only difference between what is on screen and what
 * lands in the downloads folder is that one of them went through Format
 * (D-067).
 *
 * The filters are a form rather than the dashboard's row of chips, and
 * that is a reading of what the two screens are for. The dashboard is one
 * period looked at twelve ways, so its period is the control you reach
 * for most and it earns a row of one-press chips. A report is assembled:
 * which report, over what, grouped how — three fields, answered once,
 * then taken away as a file.
 *
 * All three live in the query string, so a report is a link somebody can
 * send and it opens showing exactly what the sender saw. Which fields are
 * on the form is the report's own business (see ReportType): a period
 * field over the subscriptions, which are a rate and not a period, would
 * be a control that quietly does nothing.
 */
class Builder extends Component
{
    use ExportsData;
    use PrintsReport;

    #[Url(as: 'report', except: 'expenses')]
    public string $type = 'expenses';

    #[Url(as: 'group', except: 'category')]
    public string $group = 'category';

    #[Url(as: 'period', except: 'this_month')]
    public string $preset = 'this_month';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** The clients report is read by service and by salesperson too. */
    #[Url(except: '')]
    public string $service = '';

    #[Url(except: '')]
    public string $seller = '';

    public function mount(): void
    {
        $this->settle();
    }

    /**
     * Typing a date is choosing the custom period, whichever was chosen.
     */
    public function updatedFrom(): void
    {
        $this->typed();
    }

    public function updatedTo(): void
    {
        $this->typed();
    }

    /**
     * Choosing the custom period opens it on the period that was showing.
     *
     * A custom period with neither end is not a custom period
     * (DateRange::fromQuery), so choosing it from a list and being handed
     * back the month would be the control refusing to be chosen. It opens
     * on the two dates of whatever was on screen instead, which is also
     * the right place to start from: a reader reaches for it to widen or
     * narrow what they are already looking at.
     */
    public function updatingPreset(string $value): void
    {
        if ($value !== DatePreset::Custom->value) {
            return;
        }

        $showing = $this->range();

        $this->from = $showing->start?->toDateString() ?? today()->copy()->startOfMonth()->toDateString();
        $this->to = $showing->end?->toDateString() ?? today()->toDateString();
    }

    /**
     * Picking a period from the list leaves no custom range behind it:
     * "this month" and "this month, after I had typed two dates" have to
     * be the same link.
     */
    public function updatedPreset(): void
    {
        if ($this->preset !== DatePreset::Custom->value) {
            $this->from = '';
            $this->to = '';
        }

        $this->settle();
    }

    /**
     * The report being read, as chosen.
     */
    public function report(): ReportType
    {
        return ReportType::read($this->type);
    }

    /**
     * The period as it stands.
     *
     * Every period the system knows is on offer here and not the eight
     * the dashboard's chips have room for: a yearly report is read over
     * "last year" or over everything far more often than it is read over
     * today, and a screen's filter is only honest if what it offers is
     * what the reading accepts.
     */
    public function range(): DateRange
    {
        return DateRange::fromQuery($this->preset, $this->from, $this->to, DatePreset::cases());
    }

    public function render(): View
    {
        $report = $this->report();

        // The sheet, read out for somebody rather than for a machine.
        $table = new ReadableTable($this->exportBuilder()->sheet());
        $costs = $this->clientCosts();

        return view('livewire.reports.builder', [
            'report' => $report,
            'reports' => ReportType::offered(),
            'services' => $report->filtersIncome() ? Service::query()->ordered()->get()->pluck('name', 'id')->all() : [],
            'sellers' => $report->filtersIncome() ? Employee::query()->sales()->ordered()->pluck('name', 'id')->all() : [],
            'groupings' => Grouping::offered(),
            'presets' => DatePreset::cases(),
            'custom' => $this->range()->preset === DatePreset::Custom,
            'period' => $this->periodLine(),
            'table' => $table,
            'costs' => $costs === null || $costs->isEmpty() ? null : $costs,
            // How many rows, said the way the language says it — one row,
            // two rows and fourteen rows are three different sentences in
            // Arabic and the count alone cannot choose between them.
            'rows' => $table->isEmpty() ? null : trans_choice(
                'reports.totals.rows',
                $table->sheet->count(),
                ['count' => Format::number($table->sheet->count())],
            ),
        ]);
    }

    /**
     * What period the report covers, written out.
     *
     * A report that gets printed, filed or sent on has to say what it
     * covers on its own face — the filter above it is not part of the
     * page once the page has left the screen.
     */
    private function periodLine(): string
    {
        $range = $this->range();

        return $range->isUnbounded()
            ? $range->label()
            : __('reports.period_line', [
                'from' => Format::date($range->start),
                'to' => Format::date($range->end),
            ]);
    }

    /**
     * The report as a file — which is the report, since the sheet on
     * screen and the sheet in the file are one object.
     */
    protected function exportBuilder(): SheetBuilder
    {
        return $this->report()->builder(
            $this->range(),
            Grouping::read($this->group),
            // Read back out of a link, so checked against the tables.
            Service::query()->whereKey((int) $this->service)->value('id'),
            Employee::query()->whereKey((int) $this->seller)->value('id'),
        );
    }

    /**
     * The document of the report on screen, and not of the period: what
     * is printed is the table somebody was looking at.
     */
    protected function printable(): Printable
    {
        return $this->report() === ReportType::Categories
            ? PeriodReport::for($this->range())
            : new SheetReport($this->report(), $this->exportBuilder()->sheet(), $this->range(), $this->clientCosts());
    }

    /**
     * What was spent on clients, under the reports of the company's own
     * spending (§3-4). Its own table, so it is in none of their totals.
     */
    private function clientCosts(): ?ReadableTable
    {
        return $this->report()->carriesClientCosts()
            ? new ReadableTable((new ClientCostsSheet($this->range()))->sheet())
            : null;
    }

    protected function reportRange(): DateRange
    {
        return $this->range();
    }

    /**
     * Make the period the form shows agree with the period being read.
     *
     * Without this a link carrying ?period=nonsense would show the first
     * item in the list while the report below it was read over this
     * month, and the screen would be lying about its own filter.
     */
    private function settle(): void
    {
        $range = $this->range();

        $this->preset = $range->preset->value;

        if ($range->preset !== DatePreset::Custom) {
            $this->from = '';
            $this->to = '';

            return;
        }

        $this->from = $range->start?->toDateString() ?? '';
        $this->to = $range->end?->toDateString() ?? '';
    }

    private function typed(): void
    {
        $this->preset = DatePreset::Custom->value;

        $this->settle();
    }
}
