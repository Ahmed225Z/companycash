<?php

namespace App\Http\Controllers;

use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The appearance choice. The browser applies it instantly from localStorage;
 * this endpoint is what makes it follow the user to another machine, so it
 * only has to record the preference and say nothing back.
 */
class ThemeController extends Controller
{
    public const CHOICES = ['light', 'dark', 'system'];

    public function update(Request $request): Response
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', 'in:'.implode(',', self::CHOICES)],
        ]);

        Settings::set('default_theme', $validated['theme']);

        return response()->noContent();
    }
}
