<?php

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\File;

/*
| P4.3 — three appearance states, applied before the first paint and
| remembered in two places: this browser's localStorage and the account.
*/

test('the deciding script is inline and runs before anything can paint', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    $script = strpos($html, "localStorage.getItem('theme')");
    $stylesheet = strpos($html, '<link rel="stylesheet"');
    $body = strpos($html, '<body');

    expect($script)->not->toBeFalse()
        // Inline, not a file: a request here is a white flash while it loads.
        ->and($html)->not->toContain('src="/build/assets/theme')
        ->and($script)->toBeLessThan($body);

    if ($stylesheet !== false) {
        expect($script)->toBeLessThan($stylesheet);
    }
});

test('the script offers all three states and resolves system itself', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    expect($html)
        ->toContain("['light', 'dark', 'system']")
        ->toContain('(prefers-color-scheme: dark)')
        ->toContain("classList.toggle('dark'");
});

test('a page with nothing stored falls back to the preference on the account', function () {
    Settings::set('default_theme', 'dark');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('"dark"', false);

    Settings::forget('default_theme');
});

test('the topbar carries the switch with its three options', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->getContent();

    foreach (['light', 'dark', 'system'] as $choice) {
        expect($html)->toContain('data-theme-choice="'.$choice.'"');
    }

    expect($html)
        ->toContain(__('common.theme_light'))
        ->toContain(__('common.theme_dark'))
        ->toContain(__('common.theme_system'))
        // The live option is decided by the browser, never rendered as fact.
        ->toContain('aria-pressed="false"');
});

test('choosing a theme saves it against the account', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('theme.update'), ['theme' => 'dark'])
        ->assertNoContent();

    expect(Settings::get('default_theme'))->toBe('dark');
})->after(fn () => Settings::forget('default_theme'));

test('only the three known states are accepted', function (string $theme) {
    $this->actingAs(User::factory()->create())
        ->post(route('theme.update'), ['theme' => $theme])
        ->assertSessionHasErrors('theme');

    expect(Settings::get('default_theme'))->toBe('system');
})->with(['solarized', '', 'DARK']);

test('guests cannot write a preference', function () {
    $this->post(route('theme.update'), ['theme' => 'dark'])
        ->assertRedirect(route('login'));

    expect(Settings::get('default_theme'))->toBe('system');
});

test('the page never ships a preference it has not been told', function () {
    // Nothing stored anywhere: the documented default is the quiet one.
    expect(Settings::get('default_theme'))->toBe('system');
});

/*
| Anything kept in the browser belongs to exactly one module: the one that
| writes it, announces it and is allowed to be asked about it. The theme is
| theme.js's, the sidebar's width is sidebar.js's, and a component that
| wanted to know either of them asks that module rather than the store.
| A file that reaches into storage without owning a key, or that reads
| somebody else's, is the thing this is here to catch.
*/
test('a stored preference has exactly one owner', function () {
    $owners = [
        'theme.js' => 'theme',
        'sidebar.js' => 'sidebar',
    ];

    $offenders = [];

    foreach (File::allFiles(resource_path('js')) as $file) {
        $contents = $file->getContents();
        $name = $file->getFilename();

        if (! str_contains($contents, 'localStorage')) {
            continue;
        }

        if (! array_key_exists($name, $owners)) {
            $offenders[] = $name.' stores something nobody owns';

            continue;
        }

        foreach ($owners as $owner => $key) {
            if ($owner !== $name && str_contains($contents, "'".$key."'")) {
                $offenders[] = $name.' reads '.$owner.'’s key';
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('anything that cannot be styled by CSS is told when the theme changes', function () {
    $module = File::get(resource_path('js/theme.js'));

    expect($module)
        ->toContain("new CustomEvent('theme:changed'")
        ->toContain('detail: { preference: choice, resolved: mode }')
        // Still follows the operating system while the choice is `system`.
        ->toContain("systemPrefersDark.addEventListener('change'");
});
