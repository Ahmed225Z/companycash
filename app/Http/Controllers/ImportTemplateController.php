<?php

namespace App\Http\Controllers;

use App\Exports\Exporter;
use App\Exports\ExportFormat;
use App\Imports\Template;
use Symfony\Component\HttpFoundation\Response;

/**
 * The blank file to fill in and send back.
 *
 * A route and not a Livewire action, for the reason the backup gives: a
 * template carries no state at all — no filters, no period, not even a
 * row — so there is nothing to read off a component, and a link is a link
 * (D-055). The format comes out of the URL and is read against the enum
 * rather than trusted, so a request for `template/exe` is a 404 and not
 * an exception.
 *
 * It goes out through the `Exporter` so the workbook and the CSV are
 * written by the same two writers as every export, which is what makes
 * the template a file this importer recognises (D-056).
 */
class ImportTemplateController extends Controller
{
    public function show(Exporter $exporter, string $format): Response
    {
        $chosen = ExportFormat::tryFrom($format);

        abort_if($chosen === null, 404);

        return $exporter->download(new Template, $chosen);
    }
}
