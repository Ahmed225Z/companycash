<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\SubscriptionRow;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;

/**
 * Everything the company pays for again next month, and what that comes
 * to over a year.
 *
 * The one report that is not read over the chosen period, because what it
 * reports is not a period: a subscription is a rate, and a rate needs a
 * run of months behind it to be a rate at all. So it carries the same
 * window the dashboard's widget does and says so on the screen, rather
 * than pretending that "today" is a period over which an annual
 * projection means anything (D-067).
 *
 * The column of monthly averages does add up — subscriptions are
 * categories of their own and none of them sits inside another — so this
 * is one of the sheets whose footer is a real sum, and both of its
 * figures are the digest's own.
 */
final readonly class SubscriptionsSheet implements SheetBuilder
{
    use WritesTotals;

    /** The run of months a monthly average is taken over. */
    public const MONTHS = 6;

    public function __construct(public int $months = self::MONTHS) {}

    public function rowCount(): int
    {
        return app(AnalyticsService::class)->patterns()->subscriptions($this->months)->count();
    }

    public function sheet(): Sheet
    {
        $digest = app(AnalyticsService::class)->patterns()->subscriptions($this->months);
        $columns = $this->columns();

        $rows = $digest->rows
            ->map(fn (SubscriptionRow $row) => [
                $row->name,
                $row->payments,
                $row->monthlyAverage,
                $row->projectedAnnual,
                $row->lastPaidAt,
            ])
            ->values()
            ->all();

        return new Sheet(
            dataset: Dataset::Subscriptions,
            name: Dataset::Subscriptions->label(),
            fileName: Dataset::Subscriptions->stem((string) $this->months.'m'),
            columns: $columns,
            rows: $rows,
            totals: $this->sumRow($columns, count($rows), [
                'monthly_average' => $digest->monthlyTotal,
                'projected_annual' => $digest->projectedAnnual,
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
            Column::number('payments', __('exports.columns.operations')),
            Column::money('monthly_average', __('dashboard.metrics.monthly_average')),
            Column::money('projected_annual', __('dashboard.sections.subscriptions_yearly')),
            Column::date('last_paid', __('reports.columns.last_payment')),
        ];
    }
}
