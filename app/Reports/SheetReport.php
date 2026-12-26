<?php

namespace App\Reports;

use App\Domain\Expenses\DTOs\DateRange;
use App\Exports\Sheet;
use App\Support\Format;

/**
 * Any report on the screen, printed: the masthead and the sheet.
 *
 * The categories report has a document of its own (PeriodReport), with a
 * summary and a chart around the table. Every other report is its table,
 * so its document is that table with the company's name above it.
 */
final readonly class SheetReport implements Printable
{
    public ReadableTable $table;

    public function __construct(
        public ReportType $type,
        public Sheet $sheet,
        public DateRange $range,
        public ?ReadableTable $clientCosts = null,
    ) {
        $this->table = new ReadableTable($sheet);
    }

    public function title(): string
    {
        return $this->type->label();
    }

    public function period(): string
    {
        return $this->type->usesPeriod() ? $this->range->preset->label() : Format::date(today());
    }

    public function dates(): ?string
    {
        if (! $this->type->usesPeriod() || $this->range->isUnbounded()) {
            return null;
        }

        return __('dashboard.range.applied', [
            'from' => Format::date($this->range->start),
            'to' => Format::date($this->range->end),
        ]);
    }

    public function printedAt(): string
    {
        return Format::dateTime(now());
    }

    public function fileName(): string
    {
        return $this->sheet->fileName;
    }

    public function view(): string
    {
        return 'reports.sheet';
    }
}
