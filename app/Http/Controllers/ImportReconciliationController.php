<?php

namespace App\Http\Controllers;

use App\Exports\Exporter;
use App\Exports\ExportFormat;
use App\Imports\Batches;
use App\Imports\ReconciliationSheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * An import's reconciliation, as a file (§11). For whoever imported it,
 * and for the general manager, who is the one §11 asks to read it.
 */
class ImportReconciliationController extends Controller
{
    public function show(Batches $batches, Exporter $exporter, int $batch, string $format): Response
    {
        $record = $batches->readable($batch);
        $chosen = ExportFormat::tryFrom($format);
        $reconciliation = $record === null ? null : $batches->reconciliation($record);

        abort_if($reconciliation === null || $chosen === null, 404);

        return $exporter->download(new ReconciliationSheet($reconciliation, $batch), $chosen);
    }
}
