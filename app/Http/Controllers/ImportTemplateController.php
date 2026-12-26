<?php

namespace App\Http\Controllers;

use App\Exports\Exporter;
use App\Exports\ExportFormat;
use App\Imports\ImportKind;
use App\Imports\TemplateSheet;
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
    public function show(Exporter $exporter, string $format, string $kind = 'expenses'): Response
    {
        $chosen = ExportFormat::tryFrom($format);

        $template = ImportKind::tryFrom($kind);

        abort_if($chosen === null || $template === null, 404);
        abort_unless((bool) auth()->user()?->allows($template->ability()), 403);

        return $exporter->download(new TemplateSheet($template), $chosen);
    }
}
