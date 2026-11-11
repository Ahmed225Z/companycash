<?php

namespace App\Http\Controllers;

use App\Exports\Exporter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A finished export, collected from the tray.
 *
 * The same rule the expense attachments follow: the file sits on the
 * private disk and this route is the only way to it, behind the auth
 * middleware, out of one account's own directory. An export holds the
 * whole company's spending — it has no business being on a public URL
 * anybody who guesses the name can read.
 */
class ExportDownloadController extends Controller
{
    public function show(Exporter $exporter, string $name): StreamedResponse
    {
        $path = $exporter->path((int) auth()->id(), $name);

        abort_if($path === null, 404);

        return Storage::disk($exporter->disk())->download($path);
    }
}
