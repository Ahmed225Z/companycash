<?php

namespace App\Imports\Readers;

use App\Exports\Writers\CsvWriter;
use App\Imports\Reader;
use App\Imports\Table;
use App\Imports\UnreadableFile;
use App\Imports\Value;

/**
 * A comma-separated file, read back.
 *
 * The three things that go wrong with a CSV in this part of the world are
 * all handled here and none of them is the parsing:
 *
 *  - the byte-order mark. `CsvWriter` writes one so that Excel reads the
 *    file as UTF-8, and every other exporter that cares does the same —
 *    so the first heading of almost every file handed to this importer
 *    begins with three bytes nobody typed. Left in place it would make
 *    the first column's heading unrecognisable to the mapping, which is
 *    the one column most likely to be the date;
 *  - the separator. Excel on an Arabic or a European Windows writes
 *    semicolons, because the comma is the decimal separator there. A file
 *    saved from the same machine that opened ours comes back with
 *    semicolons, and refusing it would be refusing our own file;
 *  - the escape character. PHP's default is a backslash, which is not in
 *    the CSV convention — the same reason the writer turns it off.
 *
 * Rows that are entirely empty are dropped rather than carried as errors.
 * A spreadsheet saved with a few blank lines at the bottom is the
 * commonest file in the world, and a preview whose error list is thirty
 * blank rows tells the reader nothing about the three that are wrong.
 */
class CsvReader implements Reader
{
    /** What the separator could be, most likely first. */
    private const DELIMITERS = [',', ';', "\t", '|'];

    /** What almost every file written for Excel begins with. */
    private const BOM = "\xEF\xBB\xBF";

    public function read(string $path): Table
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw UnreadableFile::unreadable();
        }

        try {
            $first = fgets($handle);

            if ($first === false) {
                throw UnreadableFile::empty();
            }

            $delimiter = $this->delimiter($first);

            // Past the byte-order mark rather than over it. Taking it off
            // the parsed cell afterwards is not the same thing: a first
            // field of `<mark>"تاريخ الصرف"` does not begin with the
            // quote any more, so fgetcsv reads it as an unquoted field and
            // hands back the quotes as part of the heading.
            fseek($handle, str_starts_with($first, CsvWriter::BOM) ? strlen(CsvWriter::BOM) : 0);

            return $this->table($handle, $delimiter);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Which separator this file uses, decided on its heading row: the one
     * that splits it into the most pieces.
     */
    private function delimiter(string $line): string
    {
        $counts = [];

        foreach (self::DELIMITERS as $delimiter) {
            $counts[$delimiter] = substr_count($line, $delimiter);
        }

        arsort($counts);

        $best = array_key_first($counts);

        return $counts[$best] > 0 ? (string) $best : ',';
    }

    /**
     * @param  resource  $handle
     */
    private function table($handle, string $delimiter): Table
    {
        $headings = null;
        $rows = [];
        $numbers = [];
        $line = 0;

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;

            if ($cells === [null]) {
                // fgetcsv's way of saying "a blank line".
                continue;
            }

            $cells = array_map(fn (?string $cell) => Value::text($cell) ?? '', $cells);

            if ($headings === null) {
                // The byte-order mark is already off: it is one of the
                // invisible characters Value::text drops, so the first
                // heading of a file written for Excel is comparable
                // without being special-cased here.
                $headings = $cells;

                continue;
            }

            if (implode('', $cells) === '') {
                continue;
            }

            $rows[] = $this->pad($cells, count($headings));
            $numbers[] = $line;
        }

        if ($headings === null || $rows === []) {
            throw UnreadableFile::empty();
        }

        return new Table($headings, $rows, $numbers);
    }

    /**
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function pad(array $cells, int $width): array
    {
        return count($cells) >= $width ? $cells : array_pad($cells, $width, '');
    }
}
