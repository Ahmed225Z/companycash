<?php

namespace App\Exports\Sheets;

use App\Domain\Expenses\DTOs\DateRange;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Exports\Sheets\Concerns\WritesTotals;
use App\Reports\DecisionReports;
use App\Reports\ReportType;

/**
 * One of the reports a decision is made from (§10, P14).
 *
 * They are all the same thing to a file — some columns, some rows, and
 * perhaps a total — so there is one sheet, and what differs is in
 * DecisionReports. This holds the choices and nothing else, because a big
 * export is put on the queue and built there.
 */
final readonly class DecisionSheet implements SheetBuilder
{
    use WritesTotals;

    public function __construct(
        public ReportType $report,
        public DateRange $range,
        public ?int $service = null,
        public ?int $seller = null,
    ) {}

    public function rowCount(): int
    {
        return $this->sheet()->count();
    }

    public function sheet(): Sheet
    {
        ['columns' => $columns, 'rows' => $rows, 'totals' => $totals] = app(DecisionReports::class)->read($this);
        $dataset = Dataset::from($this->report->value);

        return new Sheet(
            dataset: $dataset,
            name: $dataset->label(),
            fileName: $dataset->stem($this->report->usesPeriod() ? $this->range->key() : today()->toDateString()),
            columns: $columns,
            rows: $rows,
            totals: $totals === [] || $rows === [] ? [] : $this->periodRow($columns, $totals),
        );
    }
}
