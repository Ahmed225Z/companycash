<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\CategoryTotal;
use App\Domain\Expenses\DTOs\DateRange;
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
 * What the chosen period went on: every category, biggest first.
 *
 * This is the dashboard's period in a file, and it is the one export
 * reached from the filter itself rather than from a table — because the
 * filter is what the whole dashboard is read over, and "give me this
 * month" is the question the dashboard answers twelve different ways.
 *
 * Rows at every level, with the branch above each one written out, so a
 * reader can tell a 40,000 parent from the 12,000 child inside it. That
 * is also why the footer is the period's own total and not the sum of the
 * column: with the whole tree in the file, the money is in there several
 * times over by design (see WritesTotals).
 *
 * Categories that spent nothing are left out. A period report is about
 * where the money went, and three screens of zeros buries it.
 */
final readonly class ReportSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(public DateRange $range) {}

    public function rowCount(): int
    {
        // Bounded by the tree, never by the expenses — a period report has
        // one row per category however many expenses it covers.
        return app(AnalyticsService::class)->categories()
            ->totals($this->range)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->count();
    }

    public function sheet(): Sheet
    {
        $names = CategoryNames::read(app(CategoryTreeService::class));
        $analytics = app(AnalyticsService::class);

        $rows = $analytics->categories()
            ->totals($this->range)
            ->filter(fn (CategoryTotal $total) => Money::isPositive($total->value))
            ->map(fn (CategoryTotal $total) => [
                $names->name($total->categoryId),
                $names->parents($total->categoryId),
                $total->depth + 1,
                $total->count,
                $total->value,
                round($total->share, 1),
            ])
            ->values()
            ->all();

        return new Sheet(
            dataset: Dataset::Report,
            name: Dataset::Report->label(),
            fileName: Dataset::Report->stem($this->range->key()),
            columns: $this->columns(),
            rows: $rows,
            totals: $this->periodRow($this->columns(), [
                'operations' => $analytics->count($this->range),
                'total' => $analytics->sum($this->range),
            ]),
        );
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('category', __('exports.columns.name')),
            Column::text('parent', __('categories.fields.parent')),
            Column::number('level', __('exports.columns.level')),
            Column::number('operations', __('exports.columns.operations')),
            Column::money('total', __('common.labels.total')),
            Column::percent('share', __('common.labels.percent')),
        ];
    }
}
