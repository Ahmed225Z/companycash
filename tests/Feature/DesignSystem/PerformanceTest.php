<?php

use Illuminate\Support\Facades\File;

/*
| P9.5 — what a motion is allowed to cost, and what it does when somebody
| asks for less of it.
|
| The phase has two criteria and they pull in opposite directions. One is
| a number nobody can assert from a test file: sixty frames a second on the
| dashboard. The other is a promise: `prefers-reduced-motion: reduce` and
| every motion on the site stops, without anything breaking.
|
| What is checkable here is the rule the number rests on. A frame is
| dropped when the main thread has to lay the page out again in the middle
| of a motion, so no motion on this site may move a property that has a
| box: not a width, not an inset, not a margin. There is exactly one
| exception, it is named below, and it was measured rather than argued.
|
| The second criterion is checked at both ends: the tokens that every
| motion this project wrote reads its duration from, and the net under
| everything this project did not write.
*/

/** The stylesheet with its comments taken out, which is what the rules are. */
function costCss(): string
{
    return preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('css/app.css')));
}

/** Every Blade file, keyed by the path a failure should name. */
function costBlades(): array
{
    $files = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $files['resources/views/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
    }

    return $files;
}

/**
 * The properties that cannot be moved without the page being laid out
 * again — which is to say, the ones no motion here may touch.
 *
 * `all` is on the list because a transition that names no property names
 * every one of them, and a hover rule written that way will animate a
 * width the day somebody adds one.
 */
function layoutProperties(): array
{
    return [
        'all',
        'width', 'height', 'inline-size', 'block-size',
        'min-width', 'max-width', 'min-height', 'max-height',
        'min-inline-size', 'max-inline-size', 'min-block-size', 'max-block-size',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'margin-inline', 'margin-inline-start', 'margin-inline-end',
        'margin-block', 'margin-block-start', 'margin-block-end',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'padding-inline', 'padding-inline-start', 'padding-inline-end',
        'padding-block', 'padding-block-start', 'padding-block-end',
        'top', 'right', 'bottom', 'left',
        'inset', 'inset-inline', 'inset-inline-start', 'inset-inline-end',
        'inset-block', 'inset-block-start', 'inset-block-end',
        'border-width', 'border-inline-start-width', 'border-inline-end-width',
        'font-size', 'line-height', 'letter-spacing',
        'flex-basis', 'flex-grow', 'flex-shrink',
        'gap', 'row-gap', 'column-gap',
        'grid-template-columns', 'grid-template-rows',
    ];
}

/**
 * Every `transition` declared in the stylesheet, as the selector it was
 * written under and the properties it moves.
 *
 * The selector is wanted because of the one exception: knowing that an
 * `inline-size` is animated somewhere is no use without knowing where.
 */
function declaredTransitions(): array
{
    $css = costCss();
    $found = [];

    preg_match_all('/(?<![-\w])transition(?:-property)?\s*:\s*([^;}]+)/i', $css, $matches, PREG_OFFSET_CAPTURE);

    foreach ($matches[1] as [$value, $offset]) {
        $head = substr($css, 0, $offset);
        $brace = strrpos($head, '{');
        $before = $brace === false ? '' : substr($head, 0, $brace);
        $cut = max(strrpos($before, '{'), strrpos($before, '}'), strrpos($before, ';'));
        $selector = $brace === false
            ? '(top level)'
            : trim(preg_replace('/\s+/', ' ', $cut === false ? $before : substr($before, $cut + 1)));

        $properties = array_values(array_filter(array_map(
            fn (string $part) => strtolower(trim(explode(' ', trim($part))[0])),
            explode(',', $value),
        )));

        $found[] = ['selector' => $selector, 'properties' => $properties];
    }

    return $found;
}

test('nothing that moves asks the page to be laid out again', function () {
    /*
    | The one exception, and the whole of it.
    |
    | The pill behind the open tab is absolutely positioned: nothing's box
    | depends on its box, so what the browser lays out again is one element
    | out of the flow. Measured in the browser over four tab changes in a
    | row, every frame came in under 17ms. The alternative — a `scaleX` on
    | a pill — distorts its two round ends and leaves them distorted.
    */
    $allowed = ['[data-tabs-indicator][data-tabs-ready]' => ['inline-size']];

    $offenders = [];

    foreach (declaredTransitions() as $transition) {
        foreach ($transition['properties'] as $property) {
            if (! in_array($property, layoutProperties(), true)) {
                continue;
            }

            if (in_array($property, $allowed[$transition['selector']] ?? [], true)) {
                continue;
            }

            $offenders[] = "{$transition['selector']} animates {$property}";
        }
    }

    expect($offenders)->toBe([]);
});

test('the markup never writes a motion of its own', function () {
    $offenders = [];

    foreach (costBlades() as $path => $contents) {
        // `transition-all` is every property, which is every layout
        // property the element has now or is given later.
        if (str_contains($contents, 'transition-all')) {
            $offenders[] = $path.' transitions every property';
        }

        // An arbitrary transition names exactly what it moves, so it can
        // be read against the list.
        preg_match_all('/transition-\[([a-z,_-]+)\]/i', $contents, $matches);

        foreach ($matches[1] as $value) {
            foreach (explode(',', str_replace('_', '', $value)) as $property) {
                if (in_array(strtolower(trim($property)), layoutProperties(), true)) {
                    $offenders[] = $path.' transitions '.trim($property);
                }
            }
        }

        // And nothing is timed from a style attribute, where no token
        // could reach it and the reduced-motion block could only clamp it.
        if (preg_match('/style="[^"]*(transition|animation)\s*:/i', $contents)) {
            $offenders[] = $path.' writes a motion into a style attribute';
        }
    }

    expect($offenders)->toBe([]);
});

test('the presets move the two properties the compositor owns, and no others', function () {
    $presets = File::get(resource_path('js/motion/presets.js'));

    expect($presets)->toContain("export const animatable = ['opacity', 'transform'];");
});

test('the sidebar changes width without animating it', function () {
    $css = costCss();

    /*
    | Both halves of a collapse are layout — the sidebar's own width, and
    | the inset holding the content column clear of it — and on a page as
    | tall as the dashboard that cost eight to ten dropped frames every
    | time, and half the frame rate outright while the charts were
    | listening for a resize. So the state changes once (D-066).
    */
    foreach (declaredTransitions() as $transition) {
        expect($transition['selector'])
            ->not->toContain('.shell-body')
            ->and($transition['properties'])
            ->not->toContain('inline-size', 'padding-inline-start', 'margin-inline-start');
    }

    // What the drawer does instead, which the compositor can carry.
    expect($css)
        ->toContain('translate: calc(var(--flow) * (-100% - var(--shell-gap) * 2));')
        ->toContain('transition: translate var(--duration-base) var(--ease-entrance);')
        // And the label fade, which is the only motion left in a collapse.
        ->and(File::get(resource_path('js/ui/sidebar.js')))
        ->toContain("play('fade', document.querySelectorAll('.shell-label'))");
});

test('a transform knows which way the page reads', function () {
    $css = costCss();

    // A logical property mirrors itself; a transform does not, so the
    // direction is a number anything moving sideways multiplies by.
    expect($css)
        ->toMatch('/:root\s*\{\s*--flow:\s*1;\s*\}/')
        ->toMatch('/:root\[dir=\'rtl\'\]\s*\{\s*--flow:\s*-1;\s*\}/');
});

test('a bar carries a number in the markup and a transform in the stylesheet', function () {
    expect(costCss())->toMatch('/\.bar-fill\s*\{[^}]*translate:\s*calc\(var\(--flow\)[^}]*transition:\s*translate\s/s');

    $offenders = [];

    foreach (costBlades() as $path => $contents) {
        if (! str_contains($contents, 'bar-fill')) {
            continue;
        }

        if (! str_contains($contents, '--bar-value')) {
            $offenders[] = $path.' draws a bar without giving it a value';
        }

        // A skeleton is sized by a width too, and is welcome to be: it
        // is drawn at that width once and never moves off it. What this
        // is looking for is a bar that was given both.
        if (preg_match('/style="width:/i', $contents)) {
            $offenders[] = $path.' still sizes a bar by its width';
        }
    }

    expect($offenders)->toBe([]);
});

test('will-change is put on for a motion and taken off after it', function () {
    $offenders = [];

    foreach (costBlades() as $path => $contents) {
        if (str_contains($contents, 'will-change')) {
            $offenders[] = $path.' promotes a layer for good';
        }
    }

    if (str_contains(costCss(), 'will-change')) {
        $offenders[] = 'resources/css/app.css promotes a layer for good';
    }

    expect($offenders)->toBe([]);

    // The engine is the only thing that asks for one, and it asks only for
    // the length of the motion: a layer promoted for good is a layer the
    // browser keeps paying for.
    $engine = File::get(resource_path('js/motion/animate.js'));

    expect($engine)
        ->toContain("element.style.setProperty('will-change', properties.join(', '))")
        ->toContain("element.style.removeProperty('will-change')");
});

test('asking for less movement also stops what the tokens cannot reach', function () {
    $css = costCss();

    $start = strpos($css, '@media (prefers-reduced-motion: reduce)');

    expect($start)->not->toBeFalse();

    $block = substr($css, $start);

    // The tokens, which is how everything this project wrote is stopped,
    // are MotionTest's business. This is the net under everything it did
    // not write — a charting library's own transitions, Tailwind's own
    // animations, both of which carry their timing inside themselves.
    expect($block)
        ->toContain('transition-duration: var(--duration-instant) !important;')
        ->toContain('animation-duration: var(--duration-instant) !important;')
        ->toContain('animation-iteration-count: 1 !important;')
        ->toContain('transition-delay: 0ms !important;')
        ->toContain('animation-delay: 0ms !important;')
        ->toContain('scroll-behavior: auto !important;')
        // A backdrop descends from nothing, so `*` never reaches it.
        ->toContain('::backdrop')
        // And the one thing left moving, because a still spinner says the
        // page has stopped working.
        ->toContain(':not(.animate-spin)');
});

test('every door into the layer asks whether to open', function () {
    $doors = [
        'js/motion/animate.js' => ['if (! preset || reduced())', 'if (reduced() || length <= 0'],
        'js/motion/reveal.js' => ['if (! observer || reduced())'],
        'js/ui/charts.js' => ['enabled: !reduced()'],
    ];

    foreach ($doors as $path => $guards) {
        $contents = File::get(resource_path($path));

        foreach ($guards as $guard) {
            expect($contents)->toContain($guard);
        }
    }

    // The lists are guarded by their keyframes rather than by a branch:
    // every duration they play is a token, and the tokens are empty.
    expect(File::get(resource_path('js/motion/lists.js')))
        ->toContain("from './tokens'")
        ->not->toContain('duration: 2');
});
