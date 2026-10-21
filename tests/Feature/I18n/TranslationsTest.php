<?php

use Illuminate\Support\Facades\File;

/*
| P5.1 — the two language files are one file in two voices.
|
| Translations rot in a particular way: a key is added to one language and
| forgotten in the other, a placeholder is dropped so a message renders with
| ":name" in it, or a string is written straight into a Blade file and then
| only ever appears in one language. Each of those is a test here, because
| none of them is visible when you look at the screen in the language you
| happen to be working in.
*/

/**
 * Flatten a nested translation array into "a.b.c" => value pairs.
 */
function flattenTranslations(array $items, string $prefix = ''): array
{
    $flat = [];

    foreach ($items as $key => $value) {
        $flat = is_array($value)
            ? $flat + flattenTranslations($value, $prefix.$key.'.')
            : $flat + [$prefix.$key => $value];
    }

    return $flat;
}

/**
 * Every group name present in both languages.
 *
 * @return array<int, string>
 */
function translationGroups(): array
{
    // Globbed rather than read through lang_path(): Pest collects datasets
    // before the application is booted.
    $groups = array_map(
        fn (string $path) => basename($path, '.php'),
        glob(dirname(__DIR__, 3).'/lang/ar/*.php'),
    );

    sort($groups);

    return $groups;
}

test('the groups the system is built around exist in both languages', function () {
    // Named in P5.1. Anything else is free to come and go; these are not.
    $required = [
        'common', 'dashboard', 'categories', 'expenses',
        'reports', 'settings', 'validation', 'limits',
    ];

    foreach ($required as $group) {
        expect(lang_path("ar/{$group}.php"))->toBeReadableFile()
            ->and(lang_path("en/{$group}.php"))->toBeReadableFile();
    }
});

test('neither language has a group the other one lacks', function () {
    $arabic = array_map(fn ($path) => basename($path), File::files(lang_path('ar')));
    $english = array_map(fn ($path) => basename($path), File::files(lang_path('en')));

    sort($arabic);
    sort($english);

    expect($arabic)->toBe($english);
});

test('every group holds exactly the same keys in both languages', function (string $group) {
    $arabic = flattenTranslations(require lang_path("ar/{$group}.php"));
    $english = flattenTranslations(require lang_path("en/{$group}.php"));

    // Reported as two lists rather than key by key, so one run names every
    // key that needs writing instead of only the first.
    expect(array_keys(array_diff_key($arabic, $english)))->toBe([])
        ->and(array_keys(array_diff_key($english, $arabic)))->toBe([]);
})->with(translationGroups());

test('a placeholder in one language is a placeholder in the other', function (string $group) {
    $arabic = flattenTranslations(require lang_path("ar/{$group}.php"));
    $english = flattenTranslations(require lang_path("en/{$group}.php"));

    $placeholders = function (string $line): array {
        preg_match_all('/:([a-z][a-z_]*)/', $line, $matches);

        $names = array_unique($matches[1]);
        sort($names);

        return $names;
    };

    $mismatched = [];

    foreach (array_intersect_key($arabic, $english) as $key => $line) {
        $ours = $placeholders((string) $line);
        $theirs = $placeholders((string) $english[$key]);

        if ($ours !== $theirs) {
            $mismatched[] = $group.'.'.$key.' → ar: '.implode(', ', $ours).' / en: '.implode(', ', $theirs);
        }
    }

    expect($mismatched)->toBe([]);
})->with(translationGroups());

test('the Arabic side is actually written in Arabic', function (string $group) {
    $arabic = flattenTranslations(require lang_path("ar/{$group}.php"));
    $english = flattenTranslations(require lang_path("en/{$group}.php"));

    $untranslated = [];

    foreach (array_intersect_key($arabic, $english) as $key => $line) {
        // A line left identical is a deliberate one: a brand name, a file
        // format, or a language's own name. A line that was *changed* but
        // carries no Arabic letter is a mistake.
        if ($line === $english[$key] || preg_match('/\p{Arabic}/u', (string) $line)) {
            continue;
        }

        $untranslated[] = $group.'.'.$key.' → '.$line;
    }

    expect($untranslated)->toBe([]);
})->with(translationGroups());

test('the validation group covers every rule the framework ships', function () {
    $framework = flattenTranslations(require base_path(
        'vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'
    ));

    foreach (['ar', 'en'] as $locale) {
        $ours = flattenTranslations(require lang_path("{$locale}/validation.php"));

        $missing = array_keys(array_diff_key(
            // 'custom' and 'attributes' are ours to fill, not the framework's.
            array_filter($framework, fn ($value, string $key) => ! str_starts_with($key, 'custom.')
                && ! str_starts_with($key, 'attributes.'), ARRAY_FILTER_USE_BOTH),
            $ours,
        ));

        expect($missing)->toBe([], "{$locale}/validation.php is missing rules");
    }
});

test('no Blade file shows text of its own', function () {
    $offenders = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $relative = Str::after($file->getPathname(), resource_path('views').DIRECTORY_SEPARATOR);
        $source = $file->getContents();

        // Everything that is not a rendered text node. Tags go before the
        // echoes and directives inside them, and swallow their own
        // attributes, quoted values and echoes alike — otherwise an `=>` in
        // an attribute, or a tag whose name is an echo, ends the tag early
        // and its attributes get read as if they were text.
        $stripped = preg_replace([
            '/\{\{--.*?--\}\}/s',
            '/@php\b.*?@endphp/s',
            '/<script\b[^>]*>.*?<\/script>/s',
            '/<style\b[^>]*>.*?<\/style>/s',
            '/<!--.*?-->/s',
            '/<![^>]*>/s',
            '/<\/?(?:\{\{.*?\}\}|[A-Za-z])[^\s>\/]*(?:\{\{.*?\}\}|\{!!.*?!!\}|"[^"]*"|\'[^\']*\'|=>|->|>=|[^>"\'])*\/?>/s',
            '/\{\{.*?\}\}/s',
            '/\{!!.*?!!\}/s',
            '/@\w+\s*\((?:[^()]|\([^()]*\))*\)/s',
            '/@\w+/',
            '/&(?:#\d+|[a-z]+);/i',
        ], ' ', $source);

        // What is left and carries a letter is a word a reader would see.
        if (preg_match_all('/\S*[\p{Arabic}a-zA-Z]\S*/u', $stripped, $matches)) {
            $offenders[] = $relative.' → '.implode(' ', array_slice($matches[0], 0, 6));
        }

        // Attributes that are read out or read off the screen. A value with
        // no Blade in it is hard-coded; an identifier (one word, no Arabic)
        // is a token name rather than language, so it is left alone.
        preg_match_all(
            '/\b(?:placeholder|title|aria-label|alt)\s*=\s*"([^"]*)"/',
            $source,
            $attributes,
        );

        foreach ($attributes[1] as $value) {
            $isBlade = str_contains($value, '{{') || str_contains($value, '{!!') || str_contains($value, '$');
            $isLanguage = preg_match('/\p{Arabic}/u', $value) || preg_match('/[a-zA-Z]\s+\S*[a-zA-Z]/', $value);

            if (! $isBlade && $isLanguage) {
                $offenders[] = $relative.' → '.$value;
            }
        }
    }

    expect($offenders)->toBe([]);
});
