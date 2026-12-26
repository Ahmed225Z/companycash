<?php

namespace App\Http\Controllers;

use App\Imports\Batches;
use App\Imports\ErrorReport;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The rejected rows of one import, as a file to work from.
 *
 * Scoped to the account that ran the import, like the exports in their
 * per-account directory: an id in a URL is not a permission, and a
 * reasons file is read next to the rows it is about.
 *
 * A batch that exists but has nothing wrong with it still answers — with
 * a file holding only its heading row. That is a true answer, and the
 * screen only offers the link when there is something in it.
 */
class ImportErrorsController extends Controller
{
    public function show(Batches $batches, ErrorReport $report, int $batch): StreamedResponse
    {
        $record = $batches->readable($batch);

        abort_if($record === null, 404);

        return $report->download($record);
    }
}
