<?php

namespace App\Exports\Writers;

use App\Exports\Sheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * Something that can turn a sheet into a file.
 *
 * Two ways out, because an export is answered in two ways: handed to the
 * browser now, or written to the private disk by a worker and collected
 * from the tray afterwards. Everything else about a sheet — what is in
 * it, which filters it came from, what language its headings are in — is
 * settled before a writer sees it.
 */
interface Writer
{
    public function download(Sheet $sheet): Response;

    /**
     * Write the sheet to a path on a disk, for collection later.
     */
    public function store(Sheet $sheet, string $path, string $disk): void;
}
