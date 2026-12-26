<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
| P10.4 — what the code is not allowed to carry.
|
| A debug call, a marker left for later, and a line of code hidden behind a
| comment all read the same way in a diff: somebody was in the middle of
| something. None of the three fails a feature test and none of them shows
| on a screen, so each one is a test here instead.
|
| The formatter is in the same place. `pint --test` is the phase's
| acceptance criterion, and a test is what keeps it from being a command
| that was run once.
*/

/**
 * Every file the project itself owns, with the given extensions.
 *
 * @param  array<int, string>  $extensions
 * @return array<string, string> relative path => contents
 */
function projectSources(array $extensions, array $directories = [
    'app', 'bootstrap', 'config', 'database', 'routes', 'resources/views', 'resources/js', 'tests',
]): array
{
    $sources = [];

    foreach ($directories as $directory) {
        foreach (File::allFiles(base_path($directory)) as $file) {
            $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
            $name = $file->getFilename();

            // This file names every pattern it looks for, so it is the one
            // file that cannot be read by its own tests.
            if ($file->getPathname() === __FILE__) {
                continue;
            }

            foreach ($extensions as $extension) {
                if (str_ends_with($name, $extension)) {
                    $sources[$directory.'/'.$path] = $file->getContents();
                }
            }
        }
    }

    return $sources;
}

/**
 * Report each line of each file that matches, as "path:line → the line".
 *
 * @param  array<string, string>  $sources
 * @return array<int, string>
 */
function linesMatching(array $sources, string $pattern): array
{
    $hits = [];

    foreach ($sources as $path => $contents) {
        foreach (explode("\n", $contents) as $number => $line) {
            if (preg_match($pattern, $line)) {
                $hits[] = $path.':'.($number + 1).' → '.trim($line);
            }
        }
    }

    return $hits;
}

test('nothing in the project prints to the screen to be read by a developer', function () {
    // The preceding character matters: `add(` is not `dd(`, and `array(`
    // is not `ray(`.
    $debugging = '/(?<![\w$>:\-])(dd|dump|var_dump|print_r|ray|dprint)\s*\(|@(dd|dump)\b/';

    expect(linesMatching(projectSources(['.php']), $debugging))->toBe([]);
});

test('no browser console call is left in the front end', function () {
    $sources = projectSources(['.js'], ['resources/js']) + projectSources(['.blade.php'], ['resources/views']);

    expect(linesMatching($sources, '/\bconsole\s*\.\s*(log|debug|info|warn|error|table|trace)\s*\(|^\s*debugger\s*;?\s*$/'))->toBe([]);
});

test('nothing is marked as being finished later', function () {
    // A marker is a note to self that survives into the repository. What is
    // genuinely left undone belongs on the board, where it is scheduled,
    // or in docs/DECISIONS.md, where the reason for leaving it is written.
    $markers = '/(?:\/\/|#|\*|\{\{--)\s*\b(TODO|FIXME|XXX|HACK|WIP)\b/i';

    expect(linesMatching(projectSources(['.php', '.js']), $markers))->toBe([]);
});

test('no code is kept behind a comment', function () {
    // Narrow on purpose: a commented-out statement, import or declaration,
    // not a sentence of prose that happens to mention one. The project
    // comments heavily, and that is the point — prose is kept, code is not.
    $commented = '/^\s*(?:\/\/|#(?!\[))\s*(?:use\s+[A-Z]|return\b|if\s*\(|foreach\s*\(|function\s|public\s|private\s|protected\s|\$[a-zA-Z_]|[A-Za-z_]+(?:::|->)[a-zA-Z_]*\s*\()/';

    expect(linesMatching(projectSources(['.php']), $commented))->toBe([]);

    // The same thing in JavaScript: a commented line that ends in a
    // statement's own punctuation.
    expect(linesMatching(projectSources(['.js'], ['resources/js']), '/^\s*\/\/.*[;{}]\s*$/'))->toBe([]);
});

test('the formatter has nothing to say', function () {
    // The build rather than vendor/bin, which is a shell script on one
    // platform and a .bat on another.
    $pint = base_path('vendor/laravel/pint/builds/pint');

    expect($pint)->toBeReadableFile();

    // Fifteen seconds alone, and several times that when the whole suite
    // is running beside it with nothing cached.
    $result = Process::path(base_path())->timeout(240)->run([PHP_BINARY, $pint, '--test']);

    expect($result->successful())->toBeTrue($result->output().$result->errorOutput());
});
