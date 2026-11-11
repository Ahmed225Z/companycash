<?php

namespace App\Exports\Writers;

use App\Exports\Sheet;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The data, as a comma-separated file Excel opens in Arabic.
 *
 * Three decisions, and all three are about somebody else reading the
 * file rather than about us writing it:
 *
 *  - it opens with the byte-order mark. Excel on Windows reads a UTF-8
 *    file without one as the local code page, which turns every Arabic
 *    name into rubbish — the single most common complaint about exported
 *    data in this part of the world, and the acceptance criterion for
 *    this task;
 *  - it is streamed. The rows go out as they are written, so the memory
 *    the response takes does not grow with the number of rows;
 *  - it carries no totals row. A CSV is the machine's copy, and a row
 *    holding a sum in the amount column is a row the importer would have
 *    to be told to ignore (D-050). The workbook is where the totals are.
 *
 * The escape character is turned off deliberately: PHP's default is a
 * backslash, which is not in the CSV convention and would come back from
 * a round trip as text nobody wrote.
 */
class CsvWriter implements Writer
{
    /** What tells Excel the file is UTF-8. */
    public const BOM = "\xEF\xBB\xBF";

    public function download(Sheet $sheet): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->write(fopen('php://output', 'wb'), $sheet),
            $sheet->fileName.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function store(Sheet $sheet, string $path, string $disk): void
    {
        Storage::disk($disk)->put($path, $this->contents($sheet));
    }

    /**
     * The whole file as a string — what the worker writes to the disk.
     */
    public function contents(Sheet $sheet): string
    {
        $handle = fopen('php://temp', 'r+b');

        $this->write($handle, $sheet, close: false);

        rewind($handle);
        $contents = (string) stream_get_contents($handle);
        fclose($handle);

        return $contents;
    }

    /**
     * @param  resource  $handle
     */
    private function write($handle, Sheet $sheet, bool $close = true): void
    {
        fwrite($handle, self::BOM);

        $this->row($handle, $sheet->headings());

        foreach ($sheet->rows as $row) {
            $this->row($handle, $row);
        }

        if ($close) {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @param  list<string|int|float|null>  $values
     */
    private function row($handle, array $values): void
    {
        fputcsv($handle, array_map(
            fn (string|int|float|null $value) => $value === null ? '' : (string) $value,
            $values,
        ), ',', '"', '');
    }
}
