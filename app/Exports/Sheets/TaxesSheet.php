<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Income\Services\IncomeAnalytics;
use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Support\Format;
use App\Support\Money;

/**
 * How much tax is owed (§10): the tax stored on the income movements, a
 * row a month and a row under each quarter with what it comes to.
 *
 * The company's own taxes are not here. Income tax and the register are
 * ordinary expenses in their own category (§2 principle 4).
 */
final readonly class TaxesSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(public DateRange $range) {}

    public function rowCount(): int
    {
        return count(app(IncomeAnalytics::class)->taxes($this->range));
    }

    public function sheet(): Sheet
    {
        $months = app(IncomeAnalytics::class)->taxes($this->range);
        $columns = $this->columns();

        $quarters = [];

        foreach ($months as $key => $figures) {
            // Calendar quarters, which is how the tax is filed, whatever
            // month the company's own year starts in.
            $quarter = intdiv((int) substr($key, 5, 2) - 1, 3) + 1;

            $quarters[substr($key, 0, 4).'-'.$quarter][$key] = $figures;
        }

        $rows = [];

        foreach ($quarters as $quarter => $of) {
            foreach ($of as $key => $figures) {
                $rows[] = [Format::monthYear($key.'-01'), ...array_values($figures)];
            }

            [$year, $number] = explode('-', $quarter);

            $rows[] = [
                __('reports.taxes.quarter', [
                    'quarter' => Format::number((int) $number),
                    'year' => Format::digits($year),
                ]),
                ...array_values($this->total($of)),
            ];
        }

        return new Sheet(
            dataset: Dataset::Taxes,
            name: Dataset::Taxes->label(),
            fileName: Dataset::Taxes->stem($this->range->key()),
            columns: $columns,
            rows: $rows,
            totals: $this->periodRow($columns, $this->total($months)),
        );
    }

    /**
     * @param  array<string, array{count: int, gross: string, tax: string}>  $months
     * @return array{count: int, gross: string, tax: string}
     */
    private function total(array $months): array
    {
        return [
            'count' => array_sum(array_column($months, 'count')),
            'gross' => Money::sum(array_column($months, 'gross')),
            'tax' => Money::sum(array_column($months, 'tax')),
        ];
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return [
            Column::text('month', __('reports.filters.group_by_month')),
            Column::number('count', __('reports.columns.invoices')),
            Column::money('gross', __('reports.columns.gross')),
            Column::money('tax', __('reports.columns.tax')),
        ];
    }
}
