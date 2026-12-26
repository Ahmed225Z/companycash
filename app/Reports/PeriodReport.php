<?php

namespace App\Reports;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\DTOs\LimitDigest;
use App\Domain\Expenses\DTOs\Metric;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Exports\Dataset;
use App\Exports\Sheets\ClientCostsSheet;
use App\Exports\Sheets\ReportSheet;
use App\Support\Format;
use Illuminate\Support\Carbon;

/**
 * A period, as something to print, send or sign off.
 *
 * Everything in it is read, never worked out here: the figures come from
 * AnalyticsService, the table is the period export's own sheet, and the
 * categories that are over are the same digest the banner on the
 * dashboard reads. A report that recalculated anything would be a second
 * answer to a question this system already answers, and the first time
 * the two disagreed nobody would know which to believe.
 *
 * Two things are decided here rather than read, and both are about a
 * document rather than a screen:
 *
 *  - the limits are read **as the period ended**, not as they stand now.
 *    A report of last month, printed in November, is about October; the
 *    categories it says were over are the ones that were over when the
 *    month closed. The screens read them live because a screen is about
 *    now (D-027); a report is about a period that is over — and where it
 *    is not over yet, `asOf()` reads them today rather than at a last day
 *    that has not happened;
 *  - the chart counts in days for a period of a couple of months or less
 *    and in months beyond that, so a monthly report shows its days and a
 *    yearly one shows its months without either being asked for.
 */
final readonly class PeriodReport implements Printable
{
    /** Past this many days the bars stop being days and become months. */
    private const DAILY_LIMIT = 62;

    private function __construct(
        public DateRange $range,
        public Metric $spending,
        public string $dailyAverage,
        public string $averageTransaction,
        public ReadableTable $table,
        public LimitDigest $exceeded,
        public ColumnChart $chart,
        public ReadableTable $clientCosts,
    ) {}

    public static function for(DateRange $range, ?AnalyticsService $analytics = null): self
    {
        $analytics ??= app(AnalyticsService::class);

        return new self(
            range: $range,
            spending: $analytics->spending($range),
            dailyAverage: $analytics->dailyAverage($range),
            averageTransaction: $analytics->averageTransaction($range),
            table: new ReadableTable((new ReportSheet($range))->sheet()),
            exceeded: $analytics->categories()->overLimit(self::asOf($range)),
            chart: ColumnChart::of(self::series($range, $analytics)),
            clientCosts: new ReadableTable((new ClientCostsSheet($range))->sheet()),
        );
    }

    /**
     * What the document is called, on its cover and in its file name.
     */
    public function title(): string
    {
        return __('reports.types.expenses');
    }

    /**
     * The period in words: the chip's own name, or the two dates.
     *
     * The same reading the dashboard's snapshot gives it, because the
     * report is that dashboard printed — a reader holding the file and a
     * reader looking at the screen should be told the same thing.
     */
    public function period(): string
    {
        if ($this->range->isUnbounded()) {
            return __('analytics.presets.all_time');
        }

        if ($this->range->preset !== DatePreset::Custom) {
            return $this->range->preset->label();
        }

        return __('dashboard.range.applied', [
            'from' => Format::date($this->range->start),
            'to' => Format::date($this->range->end),
        ]);
    }

    /**
     * The two dates themselves, under the period's name.
     */
    public function dates(): ?string
    {
        if ($this->range->isUnbounded()) {
            return null;
        }

        return __('dashboard.range.applied', [
            'from' => Format::date($this->range->start),
            'to' => Format::date($this->range->end),
        ]);
    }

    /**
     * The four figures the report opens with.
     *
     * @return list<array{label: string, value: string, note: ?string}>
     */
    public function summary(): array
    {
        return [
            [
                'label' => __('exports.totals.period'),
                'value' => Format::money($this->spending->value),
                'note' => __('reports.document.summary.operations', [
                    'count' => Format::number($this->spending->count ?? 0),
                ]),
            ],
            [
                'label' => __('reports.document.summary.against'),
                'value' => $this->comparison(),
                'note' => $this->spending->previous === null
                    ? null
                    : Format::money($this->spending->previous),
            ],
            [
                'label' => __('reports.document.summary.daily_average'),
                'value' => Format::money($this->dailyAverage),
                'note' => null,
            ],
            [
                'label' => __('reports.document.summary.per_operation'),
                'value' => Format::money($this->averageTransaction),
                'note' => null,
            ],
        ];
    }

    /**
     * The change against the period before, or a dash where there is no
     * period before to measure against.
     *
     * The sign is written rather than left to the colour. A report is
     * printed, photocopied and faxed around an office, and a red figure
     * that says 0.5% is a black figure that says 0.5% by the time it gets
     * where it is going — so the only thing saying which way the month
     * went cannot be the ink it is in.
     */
    public function comparison(): string
    {
        if ($this->spending->changePercent === null) {
            return '—';
        }

        $sign = match ($this->spending->direction) {
            'up' => '+',
            'down' => '-',
            default => '',
        };

        return $sign.Format::percent(abs($this->spending->changePercent));
    }

    /**
     * Which way the change went, for the arrow beside it.
     */
    public function direction(): string
    {
        return $this->spending->changePercent === null ? 'flat' : $this->spending->direction;
    }

    /**
     * The categories that were over their limit when the period ended.
     *
     * @return list<array{name: string, spent: string, max: string, over: string, used: string}>
     */
    public function exceeded(): array
    {
        return $this->exceeded->rows
            ->map(fn ($row) => [
                'name' => $row->name,
                'spent' => Format::money($row->report->spent),
                'max' => Format::money($row->report->max),
                'over' => Format::money($row->report->overAmount),
                'used' => Format::percent($row->report->percentUsed),
            ])
            ->values()
            ->all();
    }

    public function overspend(): string
    {
        return Format::money($this->exceeded->total);
    }

    /**
     * When the document was produced — the footer says so on every page.
     */
    public function printedAt(): string
    {
        return Format::dateTime(now());
    }

    /**
     * Kept to ASCII and carrying its period, the same way every other
     * export's name is (see Dataset::stem).
     */
    public function fileName(): string
    {
        return Dataset::Report->stem($this->range->key());
    }

    public function view(): string
    {
        return 'reports.period';
    }

    /**
     * The day the limits are read on: the period's last, or today.
     *
     * A report of a month that is over is a report of how that month
     * ended, so the limits in it are the ones that stood when it closed.
     * A report of a period still running cannot be — its last day has not
     * happened. Reading it at the end anyway would put the question to an
     * empty December and answer that nothing was over, which is the one
     * answer that is certainly wrong.
     */
    private static function asOf(DateRange $range): Carbon
    {
        return $range->end === null || $range->end->isAfter(today())
            ? today()
            : $range->end;
    }

    /**
     * Days or months, depending on how long the period is.
     */
    private static function series(DateRange $range, AnalyticsService $analytics)
    {
        $days = $range->days();

        return $days !== null && $days <= self::DAILY_LIMIT
            ? $analytics->dailySeries($range)
            : $analytics->monthlySeries($range);
    }
}
