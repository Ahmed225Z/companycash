<?php

namespace App\Imports;

/**
 * Which column of the file is which field.
 *
 * The one piece of state the reader edits, and the only thing standing
 * between a file and the parser. The file itself is never rewritten and
 * never reordered: the Table stays exactly as it was read, and remapping
 * a column changes this and nothing else (D-056).
 *
 * It is guessed first and corrected second. A file this system exported
 * maps itself completely; a file somebody wrote by hand usually maps most
 * of the way and leaves one or two selects empty. What is never guessed
 * is a required field onto a column that merely looks plausible — a
 * wrongly guessed amount column is a worse outcome than an empty select,
 * because the reader is going to confirm the preview and move on.
 */
final readonly class Mapping
{
    /**
     * @param  array<string, int>  $columns  field value => column index
     */
    private function __construct(public array $columns) {}

    /**
     * The mapping as the screen holds it: a select per field, empty for
     * the ones not mapped.
     *
     * The indexes arrive as strings because they came out of a `<select>`,
     * and a column that is not in the file is dropped rather than trusted
     * — a mapping is read against the file it belongs to.
     *
     * @param  array<string, mixed>  $columns
     */
    public static function of(array $columns, Table $table): self
    {
        $width = count($table->headings);
        $mapped = [];

        foreach (Field::cases() as $field) {
            $index = $columns[$field->value] ?? null;

            if ($index === null || $index === '' || ! is_numeric($index)) {
                continue;
            }

            $index = (int) $index;

            if ($index >= 0 && $index < $width) {
                $mapped[$field->value] = $index;
            }
        }

        return new self($mapped);
    }

    /**
     * What the headings say the columns are.
     *
     * Two passes, and the order matters. The first asks for an exact
     * match on a heading reduced to its comparable form, which is what
     * recognises `Date spent`, `تاريخ الصرف` and `spent_at` as one
     * column. The second allows a heading to merely *contain* an alias,
     * which is what recognises `تاريخ الصرف الفعلي` and `Amount (EGP)` —
     * and it runs second so that a file carrying both `amount` and
     * `amount in words` gives the exact one the field.
     *
     * A column is claimed once. Two headings that both mean the amount
     * leave the second one unmapped rather than overwriting the first,
     * because the file is read left to right and so is the person
     * checking it.
     */
    public static function guess(Table $table): self
    {
        $headings = array_map(fn (string $heading) => Value::key($heading), $table->headings);

        $mapped = [];
        $taken = [];

        foreach ([true, false] as $exact) {
            foreach (Field::cases() as $field) {
                if (isset($mapped[$field->value])) {
                    continue;
                }

                $index = self::find($headings, $field->aliases(), $taken, $exact);

                if ($index !== null) {
                    $mapped[$field->value] = $index;
                    $taken[$index] = true;
                }
            }
        }

        return new self($mapped);
    }

    public function column(Field $field): ?int
    {
        return $this->columns[$field->value] ?? null;
    }

    public function has(Field $field): bool
    {
        return isset($this->columns[$field->value]);
    }

    /**
     * This row's value for this field, as text, or null when the field is
     * not mapped at all or the cell under it is empty.
     *
     * @param  list<string>  $row
     */
    public function value(array $row, Field $field): ?string
    {
        $index = $this->column($field);

        return $index === null ? null : Value::text($row[$index] ?? null);
    }

    /**
     * The required fields no column has been chosen for.
     *
     * @return list<Field>
     */
    public function missing(): array
    {
        return array_values(array_filter(
            Field::cases(),
            fn (Field $field) => $field->required() && ! $this->has($field),
        ));
    }

    public function complete(): bool
    {
        return $this->missing() === [];
    }

    /**
     * Back in the shape the screen's selects hold.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $columns = [];

        foreach (Field::cases() as $field) {
            $index = $this->column($field);

            $columns[$field->value] = $index === null ? '' : (string) $index;
        }

        return $columns;
    }

    /**
     * @param  list<string>  $headings
     * @param  list<string>  $aliases
     * @param  array<int, bool>  $taken
     */
    private static function find(array $headings, array $aliases, array $taken, bool $exact): ?int
    {
        foreach ($headings as $index => $heading) {
            if ($heading === '' || isset($taken[$index])) {
                continue;
            }

            foreach ($aliases as $alias) {
                if ($alias === '') {
                    continue;
                }

                if ($exact ? $heading === $alias : str_contains($heading, $alias)) {
                    return $index;
                }
            }
        }

        return null;
    }
}
