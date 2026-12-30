<?php

use Illuminate\Support\Facades\File;

/*
| P4.1 — every colour, radius and shadow the interface paints with comes from
| a token in app.css. These tests guard both ends of that rule: the tokens
| hold the values the brand sheet fixes, and no Blade file carries a hex.
*/

$tokens = fn (): string => File::get(resource_path('css/app.css'));

test('the brand and semantic hues are the ones D-094 fixes, in both modes', function () use ($tokens) {
    [$light, $dark] = explode("\n.dark {", $tokens());

    expect($light)
        ->toContain('--color-brand-500: #0b7a61;')
        ->toContain('--color-accent-500: #c2553c;')
        ->toContain('--color-success: #0b7a61;')
        ->toContain('--color-warning: #b57a10;')
        ->toContain('--color-danger: #a43c27;')
        ->toContain('--color-info: #2f5d78;');

    expect($dark)
        ->toContain('--color-brand-500: #75dac0;')
        ->toContain('--color-accent-500: #ff9177;')
        ->toContain('--color-success: #75dac0;')
        ->toContain('--color-warning: #f1be58;')
        ->toContain('--color-danger: #ff9177;')
        ->toContain('--color-info: #a9c9dc;');
});

test('the brand gradient is the pine of the featured card', function () use ($tokens) {
    expect($tokens())
        ->toContain('--gradient-brand: linear-gradient(145deg, #1e7461, #08443a);');
});

test('both sets of glass are defined, light as the default and dark on .dark', function () use ($tokens) {
    [$light, $dark] = explode("\n.dark {", $tokens());

    foreach (['canvas', 'surface', 'surface-raised', 'pane', 'stage', 'rail', 'rim', 'line', 'ink', 'primary'] as $name) {
        expect($light)->toContain("--color-{$name}:")
            ->and($dark)->toContain("--color-{$name}:");
    }

    // What opens over the page has text underneath it, so it is solid.
    foreach ([$light, $dark] as $set) {
        expect($set)->toMatch('/--color-surface: #[0-9a-f]{6};/')
            ->toMatch('/--color-surface-raised: #[0-9a-f]{6};/');
    }
});

test('the photograph behind the page is served from here, one for each mode', function () use ($tokens) {
    foreach (['light', 'dark'] as $mode) {
        expect($tokens())->toContain("url('../images/backdrop-{$mode}.webp')")
            ->and(File::exists(resource_path("images/backdrop-{$mode}.webp")))->toBeTrue()
            ->and(File::size(resource_path("images/backdrop-{$mode}.webp")))->toBeLessThan(80 * 1024);
    }
});

test('a card does not blur what is behind it', function () use ($tokens) {
    $pane = Str::before(Str::after($tokens(), '@utility surface-pane {'), "\n}");

    expect($pane)->toContain('background-color: var(--color-pane);')
        ->not->toContain('backdrop-filter');
});

test('the corners are 12, 20 and 28', function () use ($tokens) {
    expect($tokens())
        ->toContain('--radius-control: 12px;')
        ->toContain('--radius-card: 20px;')
        ->toContain('--radius-modal: 28px;');
});

test('the mode is driven by a class so the user can pick it', function () use ($tokens) {
    expect($tokens())->toContain('@custom-variant dark (&:where(.dark, .dark *));');
});

test('shadows and spacing rhythms are tokens too', function () use ($tokens) {
    expect($tokens())
        ->toContain('--shadow-md:')
        ->toContain('--shadow-glow:')
        ->toContain('--spacing-gutter:')
        ->toContain('--container-app: 1600px;');
});

test('no blade file hard-codes a colour', function () {
    $offenders = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        foreach (file($file->getPathname()) as $number => $line) {
            if (preg_match('/#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})\b/', $line, $match)) {
                $relative = Str::after($file->getPathname(), resource_path('views').DIRECTORY_SEPARATOR);

                $offenders[] = $relative.':'.($number + 1).' → '.$match[0];
            }
        }
    }

    expect($offenders)->toBe([]);
});
