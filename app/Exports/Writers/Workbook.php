<?php

namespace App\Exports\Writers;

use App\Exports\Column;
use App\Exports\Sheet;
use App\Support\Format;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A sheet as a workbook: the document half of an export.
 *
 * Everything the task asks for in the formatted file is here, and all of
 * it is applied from what the sheet already knows rather than from
 * instructions a dataset has to repeat:
 *
 *  - the heading row in the brand's violet with white type, frozen, so
 *    it stays put when somebody scrolls two thousand rows;
 *  - columns sized to their contents;
 *  - amounts in a currency format and dates as real dates, so Excel
 *    sorts and sums them instead of treating them as text. A cell is
 *    converted here and only here: a sheet keeps `1200.00` and
 *    `2026-10-28`, and the column's type says what they are;
 *  - a totals row at the foot, in the brand's palest tint — in the
 *    workbook alone, because the CSV is the data (D-050);
 *  - the sheet laid out right to left when the file was asked for in
 *    Arabic, which is the one place in an export where the language
 *    changes more than the words.
 */
class Workbook implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithStyles, WithTitle
{
    /** brand-600: the violet the sidebar and the buttons are. */
    private const HEADING_FILL = 'FF5844E6';

    /** brand-50: the tint a totals row sits on. */
    private const TOTALS_FILL = 'FFF2F0FF';

    public function __construct(private readonly Sheet $sheet) {}

    public function title(): string
    {
        /*
         * Excel refuses a handful of characters in a worksheet name and
         * truncates at 31, and the dataset labels are translated — so the
         * name is cleaned rather than trusted.
         */
        return mb_substr(str_replace(['\\', '/', '?', '*', ':', '[', ']'], ' ', $this->sheet->name), 0, 31);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->sheet->headings();
    }

    /**
     * @return list<list<string|int|float|null>>
     */
    public function array(): array
    {
        $rows = array_map(fn (array $row) => $this->cells($row), $this->sheet->rows);

        if ($this->sheet->hasTotals()) {
            $rows[] = $this->cells($this->sheet->totals);
        }

        return $rows;
    }

    /**
     * What each column holds, in Excel's own vocabulary.
     *
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->sheet->columns as $index => $column) {
            $format = match ($column->type) {
                // The currency goes in the format rather than in the
                // value, so the cell stays a number that can be summed.
                Column::MONEY => '#,##0.00 "'.Format::currencySymbol().'"',
                Column::DATE => 'yyyy-mm-dd',
                Column::NUMBER => '#,##0',
                Column::PERCENT => '0.0"%"',
                default => null,
            };

            if ($format !== null) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] = $format;
            }
        }

        return $formats;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEADING_FILL]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];

        if ($this->sheet->hasTotals()) {
            // The heading row and the rows themselves, then this one.
            $styles[$this->sheet->count() + 2] = [
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::TOTALS_FILL]],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN]],
            ];
        }

        return $styles;
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                $sheet->freezePane('A2');
                $sheet->getRowDimension(1)->setRowHeight(22);
                $sheet->setRightToLeft(app()->getLocale() === 'ar');
            },
        ];
    }

    /**
     * One row, with every cell turned into what Excel should hold.
     *
     * @param  list<string|int|float|null>  $row
     * @return list<string|int|float|null>
     */
    private function cells(array $row): array
    {
        $cells = [];

        foreach ($row as $index => $value) {
            $cells[] = $this->cell($value, $this->sheet->columns[$index]->type ?? Column::TEXT);
        }

        return $cells;
    }

    private function cell(string|int|float|null $value, string $type): string|int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($type) {
            Column::MONEY, Column::PERCENT => (float) $value,
            Column::NUMBER => (int) $value,
            // A date arrives as `2026-10-28` and has to become Excel's own
            // serial number, or the column format has nothing to format.
            Column::DATE => ExcelDate::stringToExcel((string) $value) ?: (string) $value,
            default => (string) $value,
        };
    }
}
