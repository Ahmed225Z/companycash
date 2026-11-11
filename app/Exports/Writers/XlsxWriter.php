<?php

namespace App\Exports\Writers;

use App\Exports\Sheet;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as Exporter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The workbook half, handed to the browser or written to the disk.
 *
 * Nothing but plumbing: Workbook is where the file's shape is decided.
 */
class XlsxWriter implements Writer
{
    public function download(Sheet $sheet): BinaryFileResponse
    {
        return Exporter::download(new Workbook($sheet), $sheet->fileName.'.xlsx', Excel::XLSX);
    }

    public function store(Sheet $sheet, string $path, string $disk): void
    {
        Exporter::store(new Workbook($sheet), $path, $disk, Excel::XLSX);
    }
}
