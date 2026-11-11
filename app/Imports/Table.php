<?php

namespace App\Imports;

/**
 * An uploaded file, read: a row of headings and the rows under it.
 *
 * Every format becomes this and nothing past this point knows which one
 * it came from. That is the whole reason it exists — the mapping, the
 * parser, the preview and the import are written once, and adding a
 * fourth format later means writing a reader and nothing else (D-056).
 *
 * The cells are strings and they are the file's own strings, untouched.
 * Reading them is `Value`'s job and doing it row by row is the parser's;
 * a Table says what the file holds, not what it means. A short row is
 * padded and a long one is kept whole, because a heading row that is
 * narrower than its data is a real file and not an error — the reader
 * simply never maps the columns past it.
 */
final readonly class Table
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows
     * @param  list<int>  $numbers  the line each row came from, parallel to $rows
     */
    public function __construct(
        public array $headings,
        public array $rows,
        public array $numbers = [],
    ) {}

    public function count(): int
    {
        return count($this->rows);
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /**
     * The number this row carries in the file.
     *
     * Rows are reported by their line in the file and never by their
     * index in an array: the reader is going to open the file and look,
     * and "row 14" has to be the fourteenth line they see. Which is also
     * why the readers carry the numbers here rather than letting them be
     * counted — a sheet with three blank lines in the middle of it would
     * otherwise name every row after them wrongly, and a spreadsheet with
     * blank lines in it is the commonest file there is.
     */
    public function rowNumber(int $index): int
    {
        return $this->numbers[$index] ?? $index + 2;
    }

    /**
     * Every column as the mapping screen offers it: its index, and the
     * heading to show for it.
     *
     * A column whose heading cell is empty still has to be choosable —
     * the data under it may be the one the file forgot to label — so it
     * is offered by position instead.
     *
     * @return array<int, string>
     */
    public function columns(): array
    {
        $columns = [];

        foreach ($this->headings as $index => $heading) {
            $columns[$index] = $heading === ''
                ? __('imports.map.column', ['number' => $index + 1])
                : $heading;
        }

        return $columns;
    }

    /**
     * The first few rows, for the preview.
     *
     * @return list<list<string>>
     */
    public function head(int $limit): array
    {
        return array_slice($this->rows, 0, $limit);
    }
}
