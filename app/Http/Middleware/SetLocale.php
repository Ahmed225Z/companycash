<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which language a request is answered in.
 *
 * Three sources, in the order P5 fixes: what this browser chose, then the
 * system default someone set in Settings, then the one in config. Each is
 * checked for being a language we actually have — a stale session or a
 * mistyped setting falls through to the next rather than throwing.
 */
class SetLocale
{
    public const SESSION_KEY = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->resolve($request));

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $candidates = [
            $request->session()->get(self::SESSION_KEY),
            // Only what someone actually stored. Settings::get() would hand
            // back its own documented default here, and that would shadow
            // app.locale — leaving the third source unreachable.
            Settings::all()['default_locale'] ?? null,
            config('app.locale'),
        ];

        foreach ($candidates as $candidate) {
            if (Locale::isSupported($candidate)) {
                return $candidate;
            }
        }

        // Only reachable if app.locale itself names a language we do not
        // have; answering in the first one we do beats answering in none.
        return Locale::supported()[0];
    }
}
