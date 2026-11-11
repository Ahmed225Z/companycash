<?php

use Illuminate\Support\Facades\File;

/*
| P9.1 — the motion layer.
|
| The phase's acceptance criterion is a negative one: no movement is
| written in the markup, all of it comes from the layer. That is only
| checkable by going looking for the thing that should not be there, so
| most of what follows reads the files and reports offenders by name.
|
| The other half is the chain the criterion rests on. A duration is
| declared once as a theme token, Tailwind's own defaults are pointed back
| at it, and the browser half reads it off <html> rather than keeping a
| copy — three links, each of them checked here, because together they are
| what makes one edit in the stylesheet reach the whole site.
*/

/** The stylesheet with its comments taken out, which is what the rules are. */
function motionCss(): string
{
    return preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('css/app.css')));
}

/** Every Blade file in the project, keyed by the path a failure should name. */
function motionBlades(): array
{
    $files = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $files['resources/views/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
    }

    return $files;
}

/** Every JavaScript file, keyed the same way. */
function motionScripts(): array
{
    $files = [];

    foreach (File::allFiles(resource_path('js')) as $file) {
        $files['resources/js/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
    }

    return $files;
}

test('the durations and the curves are declared, once, as tokens', function () {
    $css = motionCss();

    foreach (['instant', 'fast', 'base', 'slow', 'draw', 'count'] as $name) {
        expect($css)->toMatch('/--duration-'.$name.':\s*\d+m?s;/');
    }

    foreach (['entrance', 'exit', 'standard'] as $name) {
        expect($css)->toMatch('/--ease-'.$name.':\s*cubic-bezier\(/');
    }

    foreach (['row', 'card'] as $name) {
        expect($css)->toMatch('/--stagger-'.$name.':\s*\d+m?s;/');
    }

    // And once, which is the word the chain rests on: a second copy of
    // the block somewhere further down the stylesheet would be a number
    // an edit here cannot reach. Two declarations are expected of each —
    // the token, and the reduced-motion override that empties it.
    $declared = [
        // A duration and a gap are declared twice: the token, and the
        // reduced-motion override that empties it.
        'duration-instant' => 2, 'duration-fast' => 2, 'duration-base' => 2,
        'duration-slow' => 2, 'duration-draw' => 2, 'duration-count' => 2,
        'stagger-row' => 2, 'stagger-card' => 2,
        // A curve is declared once and never overridden: there is nothing
        // to slow down about it when the durations are already gone.
        'ease-entrance' => 1, 'ease-exit' => 1, 'ease-standard' => 1,
    ];

    foreach ($declared as $token => $times) {
        expect(substr_count($css, '--'.$token.':'))->toBe($times, '--'.$token.' is declared somewhere it should not be');
    }

    // Every time written anywhere in the stylesheet is one of those
    // declarations, or the reduced-motion override of one.
    $offenders = [];

    foreach (explode("\n", $css) as $number => $line) {
        $line = trim($line);

        // A zero is not a timing. Nothing is made faster or slower by "no
        // delay at all", so there is nothing there for a token to own and
        // nothing an edit to one could ever want to reach (P9.5).
        $timed = preg_replace('/(?<![\d.])0(\.0+)?m?s\b/', '', $line);

        if (! preg_match('/\d+(\.\d+)?m?s\b|cubic-bezier\(/', $timed)) {
            continue;
        }

        if (! preg_match('/^--(duration|stagger|ease)-/', $line)) {
            $offenders[] = 'app.css:'.($number + 1).' — '.$line;
        }
    }

    expect($offenders)->toBe([]);
});

test('a bare transition in the markup is timed by the tokens, not by the framework', function () {
    // Tailwind's `transition` utility compiles to these two, so pointing
    // them at the tokens is what puts the fifty-odd bare transitions in
    // the markup on this layer without one of them naming a duration.
    expect(motionCss())
        ->toContain('--default-transition-duration: var(--duration-fast);')
        ->toContain('--default-transition-timing-function: var(--ease-standard);');
});

test('nothing in the stylesheet moves on a timing of its own', function () {
    // `--default-transition-duration` is a declaration of a token, not a
    // rule that moves something, so the lookbehind steps over it.
    preg_match_all('/(?<![-\w])(transition|animation)(-duration|-timing-function)?\s*:\s*([^;]*);/s', motionCss(), $matches, PREG_SET_ORDER);

    expect($matches)->not->toBeEmpty();

    $offenders = [];

    foreach ($matches as $match) {
        $property = $match[1].($match[2] ?? '');
        $value = trim(preg_replace('/\s+/', ' ', $match[3]));

        // Both halves matter. A rule has to reach for the tokens, and it
        // has to reach for nothing else: a timing written next to a token
        // is still a timing one edit in the token block cannot change.
        $names = str_contains($value, 'var(--duration-') || str_contains($value, 'var(--ease-');
        $literal = preg_match('/\d+(\.\d+)?m?s\b|cubic-bezier\(/', $value);

        if (! $names || $literal) {
            $offenders[] = $property.': '.$value;
        }
    }

    expect($offenders)->toBe([]);
});

test('no Blade file writes a motion of its own', function () {
    $forbidden = [
        '/cubic-bezier\(/' => 'a curve of its own',
        '/transition-(duration|timing-function)/' => 'a timing of its own',
        '/@keyframes|animation:/' => 'an animation of its own',
        '/\b(duration|delay)-(\d|\[|\()/' => 'a duration utility',
        '/\bease-(\[|\()/' => 'an easing utility',
        '/style="[^"]*(transition|animation)/' => 'an inline transition',
        '/x-transition[.\w]*\.duration\./' => 'an Alpine duration',
    ];

    $offenders = [];

    foreach (motionBlades() as $path => $contents) {
        foreach (explode("\n", $contents) as $number => $line) {
            foreach ($forbidden as $pattern => $what) {
                if (preg_match($pattern, $line)) {
                    $offenders[] = $path.':'.($number + 1).' — '.$what;
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('a Blade file names a motion, and the layer knows the name', function () {
    $presets = File::get(resource_path('js/motion/presets.js'));

    $named = [];

    foreach (motionBlades() as $path => $contents) {
        preg_match_all('/(?:data-motion|x-motion[.\w]*)="([a-z]+)"/', $contents, $matches);

        foreach ($matches[1] as $name) {
            $named[$name] = $path;
        }
    }

    $unknown = [];

    foreach ($named as $name => $path) {
        if (! preg_match('/^\s{4}'.$name.': \{/m', $presets)) {
            $unknown[] = $path.' asks for an unknown motion: '.$name;
        }
    }

    expect($unknown)->toBe([]);
});

test('a preset moves only what the compositor can move, and ends where the element rests', function () {
    $presets = File::get(resource_path('js/motion/presets.js'));

    // The keys a preset is allowed to carry: two that move, three that
    // name a token. A fourth kind of key would be a preset deciding
    // something this layer has not agreed on.
    preg_match_all('/^\s{8}([a-z]+):/m', $presets, $keys);

    expect(array_values(array_unique($keys[1])))
        ->each->toBeIn(['opacity', 'transform', 'duration', 'easing', 'stagger']);

    // Every motion ends on the resting state, so nothing has to be hidden
    // for it to start and nothing has to be put back when it is skipped.
    preg_match_all('/opacity: \[([^\]]*)\]/', $presets, $opacity);
    preg_match_all('/transform: \[([^\]]*)\]/', $presets, $transform);

    expect($opacity[1])->not->toBeEmpty()
        ->and($transform[1])->not->toBeEmpty();

    foreach ($opacity[1] as $keyframes) {
        expect(trim(last(explode(',', $keyframes))))->toBe('1');
    }

    foreach ($transform[1] as $keyframes) {
        expect(trim(last(explode(',', $keyframes))))->toBe("'none'");
    }
});

test('the browser half reads the stylesheet rather than keeping a copy of it', function () {
    $tokens = File::get(resource_path('js/motion/tokens.js'));

    expect($tokens)
        ->toContain('getComputedStyle(document.documentElement)')
        ->toContain('--duration-${name}')
        ->toContain('--stagger-${name}')
        ->toContain('--ease-${name}');

    // Not one number in the folder. A token the stylesheet has not
    // defined reads as zero and the motion does not play, which is the
    // only fallback that cannot disagree with the stylesheet.
    $offenders = [];

    foreach (motionScripts() as $path => $contents) {
        if (! str_starts_with($path, 'resources/js/motion/')) {
            continue;
        }

        if (preg_match('/\d+\s*ms\b|cubic-bezier\(/', $contents)) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([])
        ->and($tokens)->toContain('return 0;');
});

test('one function starts an animation, and it is in the layer', function () {
    $offenders = [];

    foreach (motionScripts() as $path => $contents) {
        if (str_starts_with($path, 'resources/js/motion/')) {
            continue;
        }

        if (preg_match("#from '(motion|motion/mini|@formkit/auto-animate)'#", $contents)) {
            $offenders[] = $path.' imports an animation library';
        }

        if (preg_match('/\.animate\(/', $contents)) {
            $offenders[] = $path.' starts an animation of its own';
        }
    }

    expect($offenders)->toBe([]);

    // Both libraries the phase asked for, wired in the one place.
    expect(File::get(resource_path('js/motion/animate.js')))->toContain("from 'motion/mini'");
    expect(File::get(resource_path('js/motion/lists.js')))->toContain("from '@formkit/auto-animate'");
});

test('asking for less movement empties the tokens and stops the engine', function () {
    $css = motionCss();

    $reduce = strpos($css, '@media (prefers-reduced-motion: reduce)');

    expect($reduce)->not->toBeFalse();

    $block = substr($css, $reduce);

    foreach (['instant', 'fast', 'base', 'slow', 'draw', 'count'] as $name) {
        expect($block)->toMatch('/--duration-'.$name.':\s*0\.01ms;/');
    }

    foreach (['row', 'card'] as $name) {
        expect($block)->toMatch('/--stagger-'.$name.':\s*0m?s;/');
    }

    // The stylesheet alone would leave the engine starting animations of
    // no length; it does not get that far.
    expect(File::get(resource_path('js/motion/tokens.js')))
        ->toContain("matchMedia('(prefers-reduced-motion: reduce)')")
        ->and(File::get(resource_path('js/motion/animate.js')))
        ->toContain('if (! preset || reduced())');
});

test('the layer is loaded, and it hangs on the lifecycle that brings new markup', function () {
    expect(File::get(resource_path('js/app.js')))->toContain("import './motion';");

    $directives = File::get(resource_path('js/motion/directives.js'));

    expect($directives)
        // A page that arrived without a reload, and a morphed fragment.
        ->toContain("document.addEventListener('livewire:navigated'")
        ->toContain("hook('morphed'")
        ->toContain("document.addEventListener('DOMContentLoaded'")
        // Played once: a card does not re-introduce itself on every morph.
        ->toContain('new WeakSet()');

    // And the same play() reachable from Alpine, which Livewire ships.
    expect(File::get(resource_path('js/motion/alpine.js')))
        ->toContain("document.addEventListener('alpine:init'")
        ->toContain("alpine.directive('motion'")
        ->toContain("alpine.magic('motion'");
});
