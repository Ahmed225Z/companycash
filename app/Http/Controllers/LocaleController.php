<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Support\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The language switch.
 *
 * It writes the session and nothing else. The stored setting is the default
 * the system starts everyone on; choosing a language here is this browser
 * saying what it wants to read now, which is why it must not overwrite that
 * default for everybody else.
 *
 * A POST rather than a link, because it changes state, and a redirect back
 * so the page the user was reading simply returns in the other language.
 */
class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(Locale::supported())],
        ]);

        $request->session()->put(SetLocale::SESSION_KEY, $validated['locale']);

        return back();
    }
}
