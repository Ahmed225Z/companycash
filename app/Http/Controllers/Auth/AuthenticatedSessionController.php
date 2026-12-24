<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // The front door rather than the dashboard: which screen this
        // person starts on depends on what their role may read, and that
        // is HomeController's question to answer.
        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // The chosen language is not part of the session being thrown away:
        // signing out should not hand someone back a page they cannot read.
        $locale = $request->session()->get(SetLocale::SESSION_KEY);

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($locale !== null) {
            $request->session()->put(SetLocale::SESSION_KEY, $locale);
        }

        return redirect()->route('login');
    }
}
