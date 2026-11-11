<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\CategoryLimitRow;
use App\Domain\Expenses\DTOs\LimitDigest;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Exports\CategoryNames;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Money;

/**
 * The categories that are over a limit, close to one, or short of their
 * minimum — the limits page in a file.
 *
 * It carries the same `state` the page does, for the same reason: opened
 * from a banner the page is about one state, and the file somebody
 * downloads from there should hold that state and not the other two.
 * Every state, when nothing narrowed it.
 *
 * Three columns are totalled and the spending is not. An overspend and a
 * shortfall are each a figure of their own, so adding them up says
 * something — while the spending behind them belongs to categories that
 * may sit inside one another, where a column of totals adds the same
 * money twice.
 */
final readonly class LimitsSheet implements SheetBuilder
{
    use WritesTotals;

    /** The three states, in the order they matter. */
    private const STATES = ['exceeded', 'near_max', 'under_min'];

    public function __construct(public ?string $state = null) {}

    public function rowCount(): int
    {
        return collect($this->digests())->sum(fn (LimitDigest $digest) => $digest->count());
    }

    public function sheet(): Sheet
    {
        $names = CategoryNames::read(app(CategoryTreeService::class));

        $rows = [];
        $over = [];
        $short = [];

        foreach ($this->digests() as $digest) {
            foreach ($digest->rows as $row) {
                /** @var CategoryLimitRow $row */
                $report = $row->report;

                $rows[] = [
                    $names->name($row->categoryId),
                    $names->parents($row->categoryId),
                    // Each digest holds one status, so the report's own
                    // status is the section the row came from.
                    $report->status->label(),
                    $report->period->label(),
                    $report->periodStart->toDateString(),
                    $report->periodEnd->toDateString(),
                    $report->spent,
                    $report->min,
                    $report->max,
                    $report->overAmount,
                    $report->shortfall,
                    round($report->percentUsed, 1),
                ];

                $over[] = $report->overAmount;
                $short[] = $report->shortfall;
            }
        }

        return new Sheet(
            dataset: Dataset::Limits,
            name: Dataset::Limits->label(),
            fileName: Dataset::Limits->stem($this->state ?? 'all'),
            columns: $this->columns(),
            rows: $rows,
            totals: $this->sumRow($this->columns(), count($rows), [
                'over_amount' => Money::sum($over),
                'shortfall' => Money::sum($short),
            ]),
        );
    }

    /**
     * The states this file covers, read in one pass over the limits.
     *
     * @return array<string, LimitDigest>
     */
    private function digests(): array
    {
        $states = app(AnalyticsService::class)->categories()->limitStates();

        // The value arrives from the limits page's own query string, so it
        // is checked against the closed list here rather than trusted
        // (D-021): a state nobody wrote a section for is not a state.
        return $this->state !== null && in_array($this->state, self::STATES, true)
            ? [$this->state => $states[$this->state]]
            : $states;
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('category', __('exports.columns.name')),
            Column::text('parent', __('categories.fields.parent')),
            Column::text('state', __('common.labels.status')),
            Column::text('limit_period', __('limits.fields.period')),
            Column::date('period_start', __('common.date_from')),
            Column::date('period_end', __('common.date_to')),
            Column::money('spent', __('limits.fields.spent')),
            Column::money('min', __('limits.fields.min')),
            Column::money('max', __('limits.fields.max')),
            Column::money('over_amount', __('limits.fields.over_amount')),
            Column::money('shortfall', __('limits.fields.shortfall')),
            Column::percent('percent_used', __('limits.fields.percent_used')),
        ];
    }
}
