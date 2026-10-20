<?php

use Illuminate\Support\Facades\File;

/*
| P4.1 — every colour, radius and shadow the interface paints with comes from
| a token in app.css. These tests guard both ends of that rule: the tokens
| hold the values the brand sheet fixes, and no Blade file carries a hex.
*/

$tokens = fn (): string => File::get(resource_path('css/app.css'));

test('the brand and semantic hues are the ones the brand sheet fixes', function () use ($tokens) {
    expect($tokens())
        ->toContain('--color-brand-500: #6d5bff;')
        ->toContain('--color-brand-blue: #3b82f6;')
        ->toContain('--color-accent-500: #00d1b2;')
        ->toContain('--color-success: #10b981;')
        ->toContain('--color-warning: #f59e0b;')
        ->toContain('--color-danger: #ef4444;')
        ->toContain('--color-info: #3b82f6;');
});

test('the brand gradient runs from the violet into the blue', function () use ($tokens) {
    expect($tokens())
        ->toContain('--gradient-brand: linear-gradient(135deg, var(--color-brand-500), var(--color-brand-blue));');
});

test('both surface sets are defined, light as the default and dark on .dark', function () use ($tokens) {
    $css = $tokens();

    // Light.
    expect($css)
        ->toContain('--color-canvas: #f7f8fb;')
        ->toContain('--color-surface: #ffffff;')
        ->toContain('--color-line: #e6e8ef;');

    // Dark, including the translucent lines that replace black shadows.
    $dark = Str::after($css, '.dark {');

    expect($dark)
        ->toContain('--color-canvas: #0b0c10;')
        ->toContain('--color-surface: #13151c;')
        ->toContain('--color-surface-raised: #1c1f2a;')
        ->toContain('--color-line: rgb(255 255 255 / 0.08);');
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
