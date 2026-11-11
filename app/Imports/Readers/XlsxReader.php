<?php

namespace App\Imports\Readers;

use App\Imports\Reader;
use App\Imports\Table;
use App\Imports\UnreadableFile;
use App\Imports\Value;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * An Excel workbook, read back.
 *
 * The first worksheet and only the first: a workbook of twelve monthly
 * tabs is a real thing, but which of them to import is a question with no
 * safe default, and importing all twelve because they were in one file is
 * the kind of help nobody asks for twice. The sheet the file opens on is
 * the sheet that gets imported, and the reader can say so plainly.
 *
 * Cells are read **formatted**, which is the one decision in this file
 * worth explaining. A date in a workbook is not a date — it is the number
 * of days since 1900 wearing a date format, and read raw it arrives as
 * `46022`. Read formatted it arrives as whatever the cell shows, which is
 * `2026-03-01` for a file this system wrote (`Workbook` formats dates as
 * `yyyy-mm-dd`) and `01/03/2026` for a file somebody's Excel wrote — and
 * `Value::date` reads all three, the serial included, so the formatted
 * read is a help rather than a dependency.
 *
 * The cost is that styles have to be loaded, so the file cannot be read
 * data-only. That is a memory cost on a very large workbook and it is
 * accepted: the alternative is reading the number formats by hand to
 * decide which columns are dates, which is the same work with our own
 * bugs in it.
 */
class XlsxReader implements Reader
{
    public function read(string $path): Table
    {
        try {
            $spreadsheet = IOFactory::load($path);
        } catch (Throwable) {
            throw UnreadableFile::unreadable();
        }

        $sheet = $spreadsheet->getSheet(0);

        // null for an empty cell, formulas calculated, values formatted,
        // and rows keyed by position rather than by cell reference.
        $grid = $sheet->toArray(null, true, true, false);

        $spreadsheet->disconnectWorksheets();

        return $this->table($grid);
    }

    /**
     * @param  array<int, array<int, mixed>>  $grid
     */
    private function table(array $grid): Table
    {
        $headings = null;
        $rows = [];
        $numbers = [];
        $line = 0;

        foreach ($grid as $cells) {
            $line++;

            $cells = array_map(fn (mixed $cell) => Value::text($cell) ?? '', array_values($cells));

            if (implode('', $cells) === '') {
                continue;
            }

            if ($headings === null) {
                $headings = $cells;

                continue;
            }

            $rows[] = $cells;
            $numbers[] = $line;
        }

        if ($headings === null || $rows === []) {
            throw UnreadableFile::empty();
        }

        return new Table($headings, $rows, $numbers);
    }
}
