<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides a route anywhere that is not a developer's machine.
 *
 * The check runs per request rather than when routes are registered, so it
 * can be proven: a test can say the environment is production and watch the
 * page disappear. A 404 rather than a 403 — on a real server this page does
 * not exist, and saying "forbidden" would admit that it might.
 */
class DevelopmentOnly
{
    public const ENVIRONMENTS = ['local', 'testing'];

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment(self::ENVIRONMENTS), 404);

        return $next($request);
    }
}
