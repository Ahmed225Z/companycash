<?php

use App\Models\User;
use Illuminate\Support\Facades\File;

/*
| P9.2 — the way a screen arrives.
|
| Three things are asked for: a page that fades up as it arrives, cards
| spaced apart as they do, and sections further down that wait until they
| are reached. The acceptance criterion is the fourth: none of it moves
| the page.
|
| Which is why most of what follows is read off the rendered HTML rather
| than off the Blade files. The question "does every screen arrive" is a
| question about what the browser is handed, and a layout, five screens
| and a login page answer it together — a page that forgot to say so is
| the failure this file exists to catch.
|
| The timings are checked against the stylesheet, where the numbers the
| specification names actually live. Nothing here looks for a duration in
| the markup, because the phase before this one made sure there is none.
*/

/** The screens, as the browser gets them. */
function arriving(): array
{
    $user = User::factory()->create();

    $pages = [];

    foreach (['dashboard', 'expenses.index', 'categories.index', 'limits.index', 'data.index', 'trash.index'] as $name) {
        $pages[$name] = test()->actingAs($user)->get(route($name))->assertOk()->getContent();
    }

    return $pages;
}

/** The rendered HTML as a tree, for the questions only a tree can answer. */
function treeOf(string $html): DOMXPath
{
    $document = new DOMDocument;

    // Livewire's own markup, a <dialog> and a handful of SVG attributes are
    // all more HTML than libxml admits to knowing. It parses them correctly
    // and complains; only the attributes are read here.
    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();

    return new DOMXPath($document);
}

function entranceCss(): string
{
    return File::get(resource_path('css/app.css'));
}

function entrancePresets(): string
{
    return File::get(resource_path('js/motion/presets.js'));
}

test('every screen arrives rather than appearing', function () {
    // One attribute, in the layout, so a screen cannot be added without
    // the entrance — and the chrome around it is left out of the motion
    // on purpose: the sidebar and the topbar do not arrive again.
    foreach (arriving() as $name => $html) {
        $tree = treeOf($html);

        expect($tree->query('//main[@data-motion="page"]')->length)
            ->toBe(1, $name.' does not name the page entrance on its <main>');

        expect($tree->query('//aside[@data-motion] | //header[@data-motion]')->length)
            ->toBe(0, $name.' animates the chrome around the screen');
    }

});

test('the screen nobody is signed in for arrives the same way', function () {
    $login = treeOf($this->get(route('login'))->assertOk()->getContent());

    expect($login->query('//main[@data-motion="page"]')->length)->toBe(1);
});

test('the page fades up over the distance and the time the phase asks for', function () {
    expect(entrancePresets())->toMatch("/page: \{\s*opacity: \[0, 1\],\s*transform: \['translateY\(12px\)', 'none'\],\s*duration: 'slow',/");

    // Four hundred and twenty milliseconds, written once, where every
    // other reading of `slow` on this site comes from.
    expect(entranceCss())->toMatch('/--duration-slow: 420ms;/');
});

test('the cards are spaced by the gap the phase asks for', function () {
    expect(entrancePresets())->toMatch("/card: \{.*?stagger: 'card',/s");

    expect(entranceCss())->toMatch('/--stagger-card: 60ms;/');
});

test('a screen is a group of sections, and the group is named once', function () {
    foreach (arriving() as $name => $html) {
        $tree = treeOf($html);

        expect($tree->query('//*[@data-motion-children]')->length)
            ->toBeGreaterThan(0, $name.' has no group of sections');

        // A group inside a group would animate the same pixels twice: the
        // outer motion fades the card while the inner one fades its
        // contents, and the two together are neither motion.
        expect($tree->query('//*[@data-motion-children]//*[@data-motion]')->length)
            ->toBe(0, $name.' names a motion inside a group that already plays one');
    }
});

test('the sections below the fold wait until they are reached', function () {
    foreach (arriving() as $name => $html) {
        $tree = treeOf($html);

        expect($tree->query('//*[@data-motion-scroll]')->length)
            ->toBeGreaterThan(0, $name.' plays its whole height at once');

        // The attribute on its own says nothing: the preset is what the
        // reveal plays, and it reads it off the element that holds it.
        expect($tree->query('//*[@data-motion-scroll and not(@data-motion)]')->length)
            ->toBe(0, $name.' waits for a scroll to play a motion it never named');
    }
});

test('nothing that opens over the screen is held back by it', function () {
    // A dialog has no place on the page to be scrolled to: it is in the
    // flow as a wrapper with no box until the moment it opens over the
    // top of everything. Held back, it would open invisible and stay that
    // way, so the reveal refuses to hold anything without a box.
    //
    // The screens do keep their dialogs out of the groups where they can
    // — a dialog is not a section — but three of the six carry one inside
    // a Livewire component, and a rule the markup has to remember is a
    // rule that gets forgotten. This one is in the layer.
    expect(File::get(resource_path('js/motion/reveal.js')))
        ->toContain('if (box.height === 0) {');

    foreach (arriving() as $name => $html) {
        $tree = treeOf($html);

        // And every dialog on every screen is one of those wrappers:
        // closed, in the flow, with nothing of its own to lay out.
        foreach ($tree->query('//dialog') as $dialog) {
            expect($dialog->hasAttribute('open'))
                ->toBeFalse($name.' renders a dialog that is already open');
        }
    }
});

test('holding a section back cannot move the page', function () {
    $reveal = File::get(resource_path('js/motion/reveal.js'));

    // The criterion for the phase, and it comes down to one property. A
    // held section keeps the box the stylesheet gave it, so the page
    // under it is laid out exactly where it will stay.
    preg_match_all('/style\.(setProperty|removeProperty)\(\s*.([a-z-]+)./', $reveal, $touched);

    expect(array_values(array_unique($touched[2])))->toBe(['opacity']);

    foreach (['display', 'visibility', 'height', 'position', 'margin'] as $property) {
        expect($reveal)->not->toContain("'".$property."'");
    }
});

test('a section that is held is let go, whether or not the motion plays', function () {
    $reveal = File::get(resource_path('js/motion/reveal.js'));

    expect($reveal)
        // Only what is off screen is hidden, and the question is asked of
        // the element rather than assumed.
        ->toContain('getBoundingClientRect()')
        // play() declines on a browser asking for less movement. Nothing
        // else would take the hold off, so the reveal does it itself.
        ->toContain('if (! play(owner.dataset.motion, group)) {')
        ->toContain('release(group);')
        // And a browser without an observer is handed the whole group at
        // once rather than a page of invisible sections.
        ->toContain("'IntersectionObserver' in window")
        // Nothing stays held: an observer cannot report an element that
        // was never in view, so what is held is asked again whenever the
        // page has moved.
        ->toContain('function sweep()')
        ->toContain("window.addEventListener('scrollend', sweep");
});

test('the reveal is part of the layer, and plays through the one function', function () {
    expect(File::get(resource_path('js/motion/directives.js')))
        ->toContain("import { reveal } from './reveal';")
        ->toContain("if (element.hasAttribute('data-motion-scroll')) {");

    expect(File::get(resource_path('js/motion/index.js')))->toContain('reveal');

    // It names a preset and lets the layer time it, like everything else.
    $reveal = File::get(resource_path('js/motion/reveal.js'));

    expect($reveal)
        ->toContain("import { play } from './animate';")
        ->and($reveal)->not->toMatch('/\d+\s*ms\b|cubic-bezier\(|\.animate\(/');
});
