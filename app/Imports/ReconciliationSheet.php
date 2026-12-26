<?php

namespace App\Imports;

use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;
use App\Support\Money;

/**
 * The reconciliation of §11 as a file: every month and service, the
 * file's figure, the system's, and the difference.
 */
final readonly class ReconciliationSheet implements SheetBuilder
{
    public function __construct(private Reconciliation $reconciliation, private int $batch) {}

    public function rowCount(): int
    {
        return count($this->reconciliation->lines);
    }

    public function sheet(): Sheet
    {
        $rows = array_map(
            fn (array $line) => [...array_values($line), Money::subtract($line['system'], $line['file'])],
            $this->reconciliation->lines,
        );

        return new Sheet(
            dataset: Dataset::Report,
            name: __('imports.reconciliation.title'),
            fileName: 'reconciliation-'.$this->batch,
            columns: [
                Column::text('month', __('imports.reconciliation.month')),
                Column::text('group', __('imports.reconciliation.group')),
                Column::money('file', __('imports.reconciliation.file')),
                Column::money('system', __('imports.reconciliation.system')),
                Column::money('difference', __('imports.reconciliation.difference')),
            ],
            rows: $rows,
        );
    }
}
