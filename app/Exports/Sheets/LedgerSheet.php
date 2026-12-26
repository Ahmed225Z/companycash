<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Reporting\Services\ProfitLedger;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Format;

/**
 * The profit and loss ledger, in the shape of the yearly sheets: a row a
 * month, and a row at the end of each year with what the year came to.
 *
 * A period inside one year has no year row, because the footer is already
 * that figure.
 */
final readonly class LedgerSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(public DateRange $range) {}

    public function rowCount(): int
    {
        // A row a month: never near the queue's threshold.
        return count(app(ProfitLedger::class)->months($this->range));
    }

    public function sheet(): Sheet
    {
        $months = app(ProfitLedger::class)->months($this->range);
        $columns = $this->columns();

        $years = [];

        foreach ($months as $key => $figures) {
            $years[substr($key, 0, 4)][$key] = $figures;
        }

        $rows = [];

        foreach ($years as $year => $of) {
            foreach ($of as $key => $figures) {
                $rows[] = [Format::monthYear($key.'-01'), ...array_values($figures)];
            }

            if (count($years) > 1) {
                $rows[] = [
                    __('reports.ledger.year', ['year' => Format::digits((string) $year)]),
                    ...array_values(ProfitLedger::total($of)),
                ];
            }
        }

        return new Sheet(
            dataset: Dataset::Ledger,
            name: Dataset::Ledger->label(),
            fileName: Dataset::Ledger->stem($this->range->key()),
            columns: $columns,
            rows: $rows,
            totals: $this->periodRow($columns, ProfitLedger::total($months)),
        );
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('month', __('reports.filters.group_by_month')),
            Column::money('income', __('reports.columns.net_income')),
            Column::money('expenses', __('reports.columns.company_expenses')),
            Column::money('profit', __('reports.columns.net_profit')),
        ];
    }
}
