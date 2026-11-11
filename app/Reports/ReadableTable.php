<?php

namespace App\Reports;

use App\Exports\Column;
use App\Exports\Sheet;
use App\Support\Format;

/**
 * An export sheet with its figures written out for somebody to read.
 *
 * The sheet itself is deliberately unformatted — `1200.00`, `2026-10-28`,
 * raw and reimportable, because the workbook and the CSV are files that go
 * back into a machine (D-050). The PDF is the one export that does not:
 * nobody reads a printed report back in, they read it. So this is where
 * the same rows meet `Format`, the one owner of how a figure or a date is
 * written in this system.
 *
 * The reports screen is the second reader, and it arrived later: a report
 * shown on screen before it is downloaded is the same sheet with the same
 * rows written out the same way, so the table somebody looked at and the
 * file they then asked for cannot differ by a rounding (D-067).
 *
 * Nothing is recalculated on the way through. The numbers are the period
 * report's own numbers, down to the totals row, so the table in the PDF
 * and the table in the spreadsheet can never disagree about what a month
 * cost — they are the same sheet, said twice.
 */
final readonly class ReadableTable
{
    public function __construct(public Sheet $sheet) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->sheet->headings();
    }

    /**
     * Which way each column's contents lean.
     *
     * Figures line up under each other and words run with the page, which
     * is a reading decision rather than a direction one — the document
     * itself is laid out right to left in Arabic and left to right in
     * English, and the numbers stay in their own column either way.
     *
     * @return list<string>
     */
    public function alignments(): array
    {
        return array_map(fn (Column $column) => match ($column->type) {
            Column::TEXT => 'text',
            default => 'figure',
        }, $this->sheet->columns);
    }

    /**
     * @return list<list<string>>
     */
    public function rows(): array
    {
        return array_map(fn (array $row) => $this->readable($row), $this->sheet->rows);
    }

    /**
     * @return list<string>
     */
    public function totals(): array
    {
        return $this->readable($this->sheet->totals);
    }

    public function hasTotals(): bool
    {
        return $this->sheet->hasTotals();
    }

    public function isEmpty(): bool
    {
        return $this->sheet->count() === 0;
    }

    /**
     * One row, each cell written the way its column says it should be.
     *
     * An empty cell stays empty rather than becoming a zero: the totals
     * row leaves most of its columns blank, and `0` under "level" would
     * be a figure nobody meant.
     *
     * @param  list<string|int|float|null>  $row
     * @return list<string>
     */
    private function readable(array $row): array
    {
        $cells = [];

        foreach ($this->sheet->columns as $index => $column) {
            $value = $row[$index] ?? null;

            $cells[] = $value === null || $value === ''
                ? ''
                : $this->cell($value, $column->type);
        }

        return $cells;
    }

    private function cell(string|int|float $value, string $type): string
    {
        return match ($type) {
            Column::MONEY => Format::money($value),
            Column::PERCENT => Format::percent($value),
            Column::NUMBER => Format::number($value),
            Column::DATE => Format::date($value),
            default => (string) $value,
        };
    }
}
