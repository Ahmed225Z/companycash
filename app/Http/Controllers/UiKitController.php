<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The component gallery.
 *
 * It takes its language from the query string, which is how the kit can be
 * read in both without the application's locale middleware existing yet
 * (that arrives with P5). Everything downstream — the direction, the
 * typeface, the preloaded font — follows from the locale alone, so this one
 * line is the whole language switch.
 */
class UiKitController extends Controller
{
    public const LOCALES = ['ar', 'en'];

    public function __invoke(Request $request): View
    {
        $locale = $request->query('lang');

        if (in_array($locale, self::LOCALES, true)) {
            app()->setLocale($locale);
        }

        return view('ui-kit');
    }
}
