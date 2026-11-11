<?php

namespace App\Imports;

use App\Exports\Column;
use App\Exports\Dataset;
use App\Exports\Sheet;
use App\Exports\SheetBuilder;

/**
 * The empty file to fill in.
 *
 * It is a `SheetBuilder`, so it goes out through the same writers as
 * every export: the workbook arrives with coloured headings, a frozen
 * first row and the amount column already formatted as money, and the CSV
 * arrives with the byte-order mark that stops Excel turning the Arabic
 * headings into rubbish. Writing a template by hand would have meant a
 * second place where a heading row is produced — and the heading row is
 * the one thing the import reads automatically (D-056).
 *
 * It carries the headings and nothing else. Not a sample row: a template
 * that comes with a row of example data in it is a template somebody
 * imports a fake expense from, and the one thing it would be explaining —
 * how a category path is written — is said on the screen instead, where
 * it cannot be imported by accident.
 *
 * The columns are the import's fields in the import's order, which is the
 * expenses sheet's order, which is why a filled-in template maps itself.
 */
final readonly class Template implements SheetBuilder
{
    public function rowCount(): int
    {
        return 0;
    }

    public function sheet(): Sheet
    {
        return new Sheet(
            dataset: Dataset::Expenses,
            name: __('imports.template.sheet'),
            fileName: Dataset::Expenses->stem('template'),
            columns: $this->columns(),
            rows: [],
        );
    }

    /**
     * @return list<Column>
     */
    private function columns(): array
    {
        return array_map(fn (Field $field) => match ($field) {
            Field::SpentAt => Column::date($field->value, $field->label()),
            Field::Amount => Column::money($field->value, $field->label()),
            default => Column::text($field->value, $field->label()),
        }, Field::cases());
    }
}
