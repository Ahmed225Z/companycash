<?php

namespace App\Exports;

use App\Exports\Writers\CsvWriter;
use App\Exports\Writers\Writer;
use App\Exports\Writers\XlsxWriter;

/**
 * The two shapes a sheet can leave in, and what each one is for.
 *
 * They are not two renderings of the same thing. The workbook is the
 * document: coloured headings, a frozen first row, columns sized to
 * their contents, amounts in a currency format and a totals row at the
 * foot — something to read, print or send on. The CSV is the data:
 * headings and rows and nothing else, every figure and date written
 * plainly, so the file Excel opens is also the file the importer in P8.4
 * can read back without being told to skip anything (D-050).
 *
 * The one thing the CSV does carry that the data does not need is the
 * byte-order mark. Without it Excel reads a UTF-8 file as the local
 * code page and every Arabic name in it turns to rubbish — which is the
 * acceptance criterion for this task, and the reason the mark is written
 * here rather than left to a setting in somebody else's config file.
 */
enum ExportFormat: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';

    public function label(): string
    {
        return __('exports.formats.'.$this->value);
    }

    public function icon(): string
    {
        return $this === self::Xlsx ? 'file-spreadsheet' : 'file-text';
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function writer(): Writer
    {
        return match ($this) {
            self::Xlsx => app(XlsxWriter::class),
            self::Csv => app(CsvWriter::class),
        };
    }
}
