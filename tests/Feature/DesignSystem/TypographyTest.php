<?php

use Illuminate\Support\Facades\File;

/*
| P4.2 — the two typefaces are served from public/fonts, never from a CDN,
| and the page picks one from the locale. These tests hold the acceptance
| criterion (no external font request can exist, because no external font
| URL is written anywhere) and the switch itself.
*/

$faces = fn (): string => File::get(resource_path('css/fonts.css'));
$tokens = fn (): string => File::get(resource_path('css/app.css'));

test('every face is a local woff2 that is actually on disk', function () use ($faces) {
    preg_match_all('/src:\s*url\(\'([^\']+)\'\)/', $faces(), $matches);

    expect($matches[1])->toHaveCount(9);

    foreach ($matches[1] as $url) {
        expect($url)->toStartWith('/fonts/')
            ->and($url)->toEndWith('.woff2')
            ->and(File::exists(public_path(ltrim($url, '/'))))->toBeTrue("missing font file: {$url}");
    }
});

test('every face swaps instead of blocking the first paint', function () use ($faces) {
    $declarations = substr_count($faces(), '@font-face');

    expect(substr_count($faces(), 'font-display: swap;'))->toBe($declarations);
});

test('the faces are split by unicode range so a page downloads only its own script', function () use ($faces) {
    // Four Arabic weights, four Latin weights of the same family, one variable Latin file.
    expect(substr_count($faces(), 'unicode-range:'))->toBe(9)
        ->and($faces())->toContain('U+0600-06FF');
});

test('nothing anywhere asks a font host for anything', function () {
    $hosts = ['fonts.googleapis.com', 'fonts.gstatic.com', 'use.typekit', 'fonts.bunny.net', 'cdn.jsdelivr.net', 'unpkg.com'];

    $offenders = [];

    $files = array_merge(
        File::allFiles(resource_path('css')),
        File::allFiles(resource_path('js')),
        File::allFiles(resource_path('views')),
    );

    foreach ($files as $file) {
        $contents = $file->getContents();

        foreach ($hosts as $host) {
            if (str_contains($contents, $host)) {
                $offenders[] = $file->getFilename().' → '.$host;
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('the two families are tokens and Arabic wins when the page is Arabic', function () use ($tokens) {
    expect($tokens())
        ->toContain("--font-latin: 'Plus Jakarta Sans'")
        ->toContain("--font-arabic: 'IBM Plex Sans Arabic'")
        ->toContain('--font-sans: var(--font-latin);')
        ->toContain('--font-sans: var(--font-arabic);');
});

test('the scale has its seven steps, each with its own leading', function () use ($tokens) {
    foreach (['display', 'h1', 'h2', 'h3', 'h4', 'body', 'caption'] as $step) {
        expect($tokens())
            ->toContain("--text-{$step}:")
            ->toContain("--text-{$step}--line-height:");
    }
});

test('figures are tabular so columns of money stay aligned', function () use ($tokens) {
    expect($tokens())
        ->toContain(':where(table, [data-numeric])')
        ->toContain('font-variant-numeric: tabular-nums;');
});

test('the page carries its locale, its direction and the matching preload', function (
    string $locale,
    string $direction,
    string $font,
) {
    // Driven through the session, which is where the language actually
    // comes from once SetLocale is in the stack (P5.2).
    $this->withSession(['locale' => $locale])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('class="lang-'.$locale.'"', false)
        ->assertSee('dir="'.$direction.'"', false)
        ->assertSee('fonts/'.$font.'.woff2', false);
})->with([
    ['ar', 'rtl', 'ibm-plex-sans-arabic-arabic-400'],
    ['en', 'ltr', 'plus-jakarta-sans-latin-variable'],
]);
