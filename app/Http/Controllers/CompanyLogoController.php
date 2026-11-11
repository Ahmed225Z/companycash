<?php

namespace App\Http\Controllers;

use App\Support\CompanyMark;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The company's logo, served from the private disk.
 *
 * Same arrangement as a receipt and for a plainer reason: a file under
 * public/storage needs a symlink made on every machine the system is
 * installed on, and forgetting it turns the logo into a broken image in
 * the corner of every screen. Behind the login costs a route instead.
 *
 * There is only ever one, so it takes no parameter. The `?v=` a caller
 * appends is not read here — it is there to make a replaced logo a
 * different address as far as the browser's cache is concerned.
 */
class CompanyLogoController extends Controller
{
    public function show(): StreamedResponse
    {
        $path = CompanyMark::path();

        // No logo, or a setting pointing at a file that is no longer
        // there: either way there is nothing to serve, and the screens
        // fall back to the drawn square on their own.
        abort_if($path === null, 404);

        return CompanyMark::disk()->response($path, headers: [
            'Content-Type' => CompanyMark::mime($path),
        ]);
    }
}
