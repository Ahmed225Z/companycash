<?php

namespace App\Exports;

/**
 * A table on its way out of the system.
 *
 * This is the one shape every dataset produces and every writer accepts,
 * and it is deliberately dull: a name, a file name, columns, rows, and a
 * row of totals. There is no title block, no "generated on", no filter
 * summary above the headings — the first row of a sheet is the headings
 * and the second row is data, so a file that comes out of here can go
 * straight back in (D-050). What period the file covers is in its name,
 * and the branded header with the logo and the report dates is what the
 * PDF in P8.2 is for.
 */
final readonly class Sheet
{
    /**
     * @param  list<Column>  $columns
     * @param  list<list<string|int|float|null>>  $rows  values in column order, kept as they are
     * @param  list<string|int|float|null>  $totals  one value per column, or empty for no totals row
     */
    public function __construct(
        public Dataset $dataset,
        public string $name,
        public string $fileName,
        public array $columns,
        public array $rows,
        public array $totals = [],
    ) {}

    /**
     * The heading row, in the language being read.
     *
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(fn (Column $column) => $column->label, $this->columns);
    }

    /**
     * The machine-readable name of each column, in the same order.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(fn (Column $column) => $column->key, $this->columns);
    }

    public function hasTotals(): bool
    {
        return $this->totals !== [];
    }

    public function count(): int
    {
        return count($this->rows);
    }
}
