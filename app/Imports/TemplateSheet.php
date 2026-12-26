<?php

namespace App\Imports;

use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;

/**
 * The blank file of one template: Annex C's English headings, on one
 * sheet called `data`, and nothing under them.
 *
 * The example row is on the screen and not in the file. A row in the file
 * is a row somebody imports by forgetting to delete it.
 */
final readonly class TemplateSheet implements SheetBuilder
{
    private const FIGURES = ['amount', 'direct_cost_amount', 'net_amount', 'salary', 'bonus', 'deduction'];

    public function __construct(private ImportKind $kind) {}

    public function rowCount(): int
    {
        return 0;
    }

    public function sheet(): Sheet
    {
        return new Sheet(
            dataset: Dataset::Expenses,
            name: 'data',
            fileName: $this->kind->value,
            columns: array_map(fn (string $column) => match (true) {
                $column === 'date' => Column::date($column, $column),
                in_array($column, self::FIGURES, true) => Column::money($column, $column),
                default => Column::text($column, $column),
            }, array_keys($this->kind->columns())),
            rows: [],
        );
    }
}
