<?php

namespace App\Exports\Sheets\Concerns;

use App\Exports\Column;
use App\Support\Format;

/**
 * The row at the foot of a sheet, built from the columns it belongs to.
 *
 * There are two kinds, and the difference matters enough to have been
 * worth two methods. `sumRow` is for a sheet whose money column adds up:
 * every expense in a filtered table is a separate amount, so the sum of
 * the column is a real figure. `periodRow` is for a sheet where it does
 * not — a list of categories carrying rollup totals holds the same money
 * several times over, once for the child and again for every parent above
 * it, so adding the column up would report spending that never happened.
 * Those sheets carry the period's own total instead, and say so.
 *
 * Both put their label in the first column and leave the others empty
 * unless a figure was passed for them by key, so a sheet never has to
 * count its own columns to line a footer up.
 */
trait WritesTotals
{
    /**
     * @param  list<Column>  $columns
     * @param  array<string, string|int|float|null>  $figures  by column key
     * @return list<string|int|float|null>
     */
    protected function sumRow(array $columns, int $rows, array $figures): array
    {
        return $this->row($columns, __('exports.totals.rows', [
            'count' => Format::number($rows),
        ]), $figures);
    }

    /**
     * @param  list<Column>  $columns
     * @param  array<string, string|int|float|null>  $figures  by column key
     * @return list<string|int|float|null>
     */
    protected function periodRow(array $columns, array $figures): array
    {
        return $this->row($columns, __('exports.totals.period'), $figures);
    }

    /**
     * @param  list<Column>  $columns
     * @param  array<string, string|int|float|null>  $figures
     * @return list<string|int|float|null>
     */
    private function row(array $columns, string $label, array $figures): array
    {
        $cells = [];

        foreach ($columns as $index => $column) {
            $cells[] = $index === 0
                ? $label
                : ($figures[$column->key] ?? null);
        }

        return $cells;
    }
}
