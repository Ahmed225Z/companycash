<?php

namespace App\Http\Controllers;

use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;

/**
 * The front door.
 *
 * It used to be a redirect to the dashboard written into the route file,
 * which was true while every account could read the financial reports.
 * With the matrix in place it no longer is: the dashboard is the first
 * screen for a manager and an office manager, and a 403 for a salesperson.
 *
 * So the destination is asked for rather than assumed — the first place
 * on the map this person may actually open (Navigation::landing). This is
 * also where a sign-in lands, so nobody is sent to a door that is shut to
 * them the moment they arrive.
 */
class HomeController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return redirect(Navigation::landing());
    }
}
