<?php

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Support\Facades\File;

/*
| P9.4 — how the interface answers being used.
|
| Everything in the three phases before this one was about arriving: a
| screen, a card, a section, a figure. This one is about reacting — a
| table that has just been sorted, a dialog somebody opened, a button
| under the pointer, a tab that was pressed, a warning that was not there
| a moment ago — and the acceptance criterion is a negative one again:
| nothing flickers and nothing jumps when Livewire answers.
|
| Which is why so much of what follows is about geometry rather than
| timing. The timings are the tokens' and the phase before last proved
| there are no others; what can still go wrong is a motion that asks the
| page to be laid out again, or two motions playing the same row. So the
| tests read the rules and the layer and check that each thing that moves
| has exactly one owner, and that what it moves is out of the flow.
*/

/** The stylesheet with its comments taken out, which is what the rules are. */
function reactionCss(): string
{
    return preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('css/app.css')));
}

/** A file of the interface, by its path from `resources/`. */
function reacted(string $path): string
{
    return File::get(resource_path($path));
}

/*
| The same file with its comments taken out — which is what the browser
| gets to act on, and the only honest thing to go looking for a decision
| in. Every file in this layer explains itself at length, and a test that
| searched the prose would be a test the prose alone could pass.
*/
function reactedScript(string $path): string
{
    return preg_replace('#^\s*//.*$#m', '', preg_replace('#/\*.*?\*/#s', '', reacted($path)));
}

/** The screens that carry a table, as the browser gets them. */
function reacting(): array
{
    $user = User::factory()->create();

    $category = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 100)->create();

    Expense::factory()->for_($category)->of(500)->on(today())->create();
    Expense::factory()->for_($category)->of(250)->on(today()->startOfMonth())->create();

    $pages = [];

    foreach (['dashboard', 'expenses.index', 'categories.index', 'limits.index', 'trash.index'] as $name) {
        $pages[$name] = test()->actingAs($user)->get(route($name))->assertOk()->getContent();
    }

    return $pages;
}

/** The rendered HTML as a tree, for the questions only a tree can answer. */
function reactionTree(string $html): DOMXPath
{
    $document = new DOMDocument;

    libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();

    return new DOMXPath($document);
}

/** Every declaration under the selectors that start with this one. */
function declarationsUnder(string $selector): array
{
    preg_match_all('/([^{}]*)\{([^{}]*)\}/', reactionCss(), $rules, PREG_SET_ORDER);

    $properties = [];

    foreach ($rules as $rule) {
        if (! str_contains(trim($rule[1]), $selector)) {
            continue;
        }

        preg_match_all('/([a-z-]+)\s*:/', $rule[2], $declared);

        $properties = array_merge($properties, $declared[1]);
    }

    return array_values(array_unique($properties));
}

test('every table body is a list that rearranges itself, and says so once', function () {
    foreach (reacting() as $name => $html) {
        $tree = reactionTree($html);

        expect($tree->query('//tbody[@data-animate-list]')->length)
            ->toBeGreaterThan(0, $name.' has a table whose body is not a list');

        // Said in the component, so a screen cannot have a table without
        // it — and a body that named a `data-motion` as well would be an
        // arrival inside an arrival, which is the one thing the entrance
        // does not allow (D-063).
        expect($tree->query('//tbody[@data-motion]')->length)
            ->toBe(0, $name.' plays an entrance on a table body');
    }
});

test('what is rearranged is a row of data, and nothing else in the body', function () {
    $tree = reactionTree(reacting()['expenses.index']);

    expect($tree->query('//tbody[@data-animate-list]/tr[@data-row]')->length)
        ->toBeGreaterThan(0);

    // The quick entry is a Livewire component with live inputs in it and
    // the empty state is one cell spanning the table. Neither is a row of
    // data, so neither is marked as one — which is what keeps the
    // skeleton off a form somebody is typing into.
    expect(reacted('views/livewire/expenses/quick-add-row.blade.php'))->not->toContain('data-row');

    expect(reacted('views/components/ui/table/row.blade.php'))->toContain('<tr data-row');
});

test('a row new to the page is played in by the preset, one after the next', function () {
    $lists = reactedScript('js/motion/lists.js');

    // The keyframes are the preset's, read through the same filter the
    // engine uses, so a row moves what every other motion on this site
    // moves and nothing more.
    expect($lists)
        ->toContain("import { animatable, presets } from './presets';")
        ->toContain("import { curve, duration, stagger } from './tokens';")
        ->toContain('keyframes(preset)');

    // Twenty-five milliseconds between one row and the next — the gap is
    // the preset's, declared once, in the stylesheet.
    expect(reactedScript('js/motion/presets.js'))->toMatch("/row: \{.*?stagger: 'row',/s");
    expect(reactionCss())->toMatch('/--stagger-row:\s*25ms;/');
    expect($lists)->toContain("stagger(preset.stagger ?? '')");

    // And the gap it leaves is an empty one: a row waiting its turn holds
    // the first keyframe instead of sitting there at full opacity.
    expect($lists)->toContain("fill: 'backwards'");
});

test('the library plays the layer rather than its own three motions', function () {
    $lists = reactedScript('js/motion/lists.js');

    // A plugin, which is the only way the three motions are this site's:
    // its defaults are 250ms on `ease-in-out`, an entrance of one and a
    // half times that on `ease-in`, and an exit on `ease-out` — four
    // numbers and three curves that are in no token.
    expect($lists)
        ->toContain('autoAnimate(parent, (element, action, from, to) => {')
        ->toContain("if (action === 'add') {")
        ->toContain("if (action === 'remain') {")
        ->toContain('return leaving(element);');

    // Three actions, three functions, and exactly one of them plays on
    // any one row: a row is new, or it moved, or it has gone.
    foreach (['arriving', 'moving', 'leaving'] as $motion) {
        expect($lists)->toMatch('/function '.$motion.'\(/');
    }
});

test('a row that moved is carried by transform alone', function () {
    $lists = reactedScript('js/motion/lists.js');

    preg_match('/function moving\(.*?\n\}/s', $lists, $moving);

    expect($moving)->not->toBeEmpty()
        ->and($moving[0])->toContain('transform: [`translate(');

    // Not the width and the height the library's own version animates: a
    // row's width is the table's business, and a list closing a gap
    // should not be asking for a layout sixty times a second (P9.5).
    foreach (['width', 'height', 'inline-size', 'block-size'] as $property) {
        expect($moving[0])->not->toContain($property);
    }
});

test('a row that has gone takes nothing with it', function () {
    $lists = reactedScript('js/motion/lists.js');

    preg_match('/function leaving\(.*?\n\}/s', $lists, $leaving);

    // Held at nothing rather than faded out, because to animate a row out
    // of a list the library has to take it out of the flow — and an
    // absolutely positioned <tr> is no longer a table row: the cells lose
    // the widths the table was giving them and the thing squashes in
    // front of the reader. What is seen is the rows under it closing up.
    expect($leaving)->not->toBeEmpty()
        ->and($leaving[0])->toContain('opacity: [0, 0]')
        ->and($leaving[0])->toContain("duration('instant')");
});

test('what opens over the page pops, and its backdrop arrives on the same token', function () {
    // The dialog itself: the preset the phase describes, played through
    // the layer by the file that opens dialogs — which starts no
    // animation of its own.
    expect(reactedScript('js/motion/presets.js'))
        ->toMatch("/pop: \{\s*opacity: \[0, 1\],\s*transform: \['scale\(0\.96\)', 'none'\],\s*duration: 'base',/");

    expect(reactedScript('js/ui/dialogs.js'))
        ->toContain("import { play } from '../motion/animate';")
        ->toContain("play('pop', dialog);")
        ->not->toContain('.animate(');

    // Two hundred and sixty milliseconds, written once, for the box and
    // for the backdrop both.
    expect(reactionCss())
        ->toMatch('/--duration-base:\s*260ms;/')
        ->toMatch('/dialog\[data-dialog\]\[open\]::backdrop \{\s*animation: backdrop-arrive var\(--duration-base\) var\(--ease-entrance\);/');

    // The backdrop is a pseudo-element, so the stylesheet is the only
    // thing that can reach it — and what it fades is the whole backdrop,
    // dim and blur together, rather than the blur radius: `opacity` is
    // the compositor's and `backdrop-filter` is not.
    preg_match('/@keyframes backdrop-arrive \{(.*?)\n\}/s', reactionCss(), $arrive);

    expect($arrive)->not->toBeEmpty();

    preg_match_all('/([a-z-]+)\s*:/', $arrive[1], $moved);

    expect(array_values(array_unique($moved[1])))->toBe(['opacity']);

    // And every dialog on the site carries the attribute that rule is
    // keyed to, because the rule is about dialogs rather than about one.
    foreach (['views/components/ui/modal.blade.php', 'views/components/ui/drawer.blade.php'] as $path) {
        expect(reacted($path))->toContain('data-dialog');
    }
});

test('a button lifts under the pointer and presses in, and a dead one does neither', function () {
    $button = reacted('views/components/ui/button.blade.php');

    // Two pixels up, and back down and slightly in when pressed. Both are
    // the compositor's properties, and the `transition` on the base class
    // is timed by the tokens like every other transition in the markup.
    expect($button)
        ->toContain('hover:-translate-y-0.5')
        ->toContain('active:translate-y-0')
        ->toContain('active:scale-[0.97]')
        ->toContain('$inert ? \'\' : $pressable');

    // A control that cannot be pressed never reaches either state: it has
    // no pointer events at all.
    expect($button)->toContain("\$inert ? 'pointer-events-none opacity-50' : ''");

    // The glow is the primary button's resting state — a pointer adds the
    // lift and the brightness to it — and the quiet one borrows the glow
    // itself while it is being pointed at.
    expect($button)
        ->toContain("'primary' => 'bg-brand-gradient text-white shadow-glow hover:brightness-110")
        ->toContain('hover:bg-surface-sunken hover:shadow-glow');

    // And it is on the component, so it is on every button on the site.
    expect(reactionTree(reacting()['expenses.index'])->query('//*[contains(@class, "active:scale-[0.97]")]')->length)
        ->toBeGreaterThan(0);
});

test('the tab indicator is one element, placed by measurement and timed by the tokens', function () {
    $tabs = reacted('views/components/ui/tabs.blade.php');

    expect($tabs)
        ->toContain('data-tabs-indicator')
        // The background that used to be on the open tab is gone: it is
        // the fallback now, and it lives in the stylesheet.
        ->not->toContain('aria-selected:bg-surface-raised');

    expect(reactionCss())
        ->toMatch('/\[data-tabs-indicator\]\[data-tabs-ready\] \{\s*transition:\s*translate var\(--duration-fast\) var\(--ease-standard\),\s*inline-size var\(--duration-fast\) var\(--ease-standard\);/')
        // Nothing is marked until it has been measured, and until then the
        // open tab says which one it is by itself.
        ->toContain('[data-tabs-indicator]:not([data-tabs-ready])')
        ->toContain(":not(:has([data-tabs-indicator][data-tabs-ready])) [role='tab'][aria-selected='true']");

    $script = reactedScript('js/ui/tabs.js');

    expect($script)
        // Measured, and as a difference of two boxes, so whatever the page
        // as a whole is doing cancels out — and measured at the edge the
        // list has pinned, which is the one thing here that reads the
        // direction of the page.
        ->toContain('tab.getBoundingClientRect()')
        ->toContain('indicator.getBoundingClientRect()')
        ->toContain("getComputedStyle(list).direction === 'rtl'")
        // A tabset inside a closed drawer has no size yet; this is how it
        // gets one.
        ->toContain('new ResizeObserver(() => indicate(list)).observe(list)')
        // And the moments that move it: a press, a morph that answers one,
        // a page that arrived without a reload, and the first load.
        ->toContain("hook('morphed'")
        ->toContain("document.addEventListener('livewire:navigated'")
        // It writes two numbers and starts nothing: the motion is the
        // stylesheet's rule.
        ->not->toMatch('/\d+\s*ms\b|cubic-bezier\(|\.animate\(/');

    // One indicator per tablist on the screen that has tabs, and its two
    // numbers are the only state it has — so a morph that re-renders the
    // tabs around it must not be allowed to take them away mid-slide.
    $html = reacting()['trash.index'];

    expect($html)->toMatch('/data-tabs-indicator\s+wire:ignore/');

    $tree = reactionTree($html);

    expect($tree->query('//*[@role="tablist"]')->length)->toBeGreaterThan(0);

    foreach ($tree->query('//*[@role="tablist"]') as $list) {
        expect($tree->query('.//*[@data-tabs-indicator]', $list)->length)->toBe(1);
    }
});

test('a table waiting on the server keeps its shape', function () {
    // The wait is announced by Livewire, after its own delay — so an
    // answer that comes back quickly shows nothing at all, which is half
    // of "no flicker" on its own.
    expect(reacted('views/components/ui/table.blade.php'))
        ->toContain('@if ($wire) wire:loading.delay.class="table-busy" @endif');

    // And it is in the rendered screen rather than only in the component:
    // an attribute with a colon in its name is more than XPath admits to
    // knowing, so this one is read off the HTML as it stands.
    expect(reacting()['expenses.index'])->toContain('wire:loading.delay.class="table-busy"');

    // And what it does is replace the text inside each cell with a bar of
    // the same height. Everything it declares is either out of the flow
    // or invisible: no width, no padding, no display, nothing that could
    // change a single box in the table.
    expect(declarationsUnder('.table-busy'))
        ->each->toBeIn([
            'position', 'visibility',
            'content', 'top', 'translate', 'border-radius', 'background-color',
            'inset-inline-start', 'inset-inline-end', 'inline-size', 'block-size',
        ]);

    // The bar is drawn on the cell rather than put inside it, which is
    // what keeps it out of the flow.
    expect(reactionCss())->toContain('.table-busy [data-row] > td:not([colspan])::after');
});

test('the warning beats once, when somebody is there to see it', function () {
    expect(reacted('views/livewire/limits/warnings.blade.php'))->toContain('data-motion-pulse');

    $directives = reactedScript('js/motion/directives.js');

    expect($directives)
        ->toContain("import { whenReached } from './arrival';")
        // Once per element, and the banner is keyed — so a round trip
        // about something else leaves both the element and this alone.
        ->toContain('const beaten = new WeakSet()')
        ->toContain('beaten.add(element)')
        // Seen, not rendered: a warning below the fold beats when the
        // reader gets to it, and never if nobody comes.
        ->toContain("whenReached(element, () => play('pulse', element))");

    // One beat and back to where it was, like every preset.
    expect(reactedScript('js/motion/presets.js'))
        ->toMatch("/pulse: \{\s*transform: \['none', 'scale\(1\.03\)', 'none'\],/");

    // And it is reached by the one scan the layer already does after every
    // morph, which is how a limit passed just now gets to beat at all.
    expect($directives)->toContain("root.querySelectorAll('[data-motion-pulse]').forEach(beat)");
});

test('the warning that is there to be seen carries the beat', function () {
    // Five hundred spent against a hundred, so the dashboard really does
    // render a banner rather than the empty wrapper it keeps for Livewire.
    $tree = reactionTree(reacting()['dashboard']);

    expect($tree->query('//*[@data-motion-pulse]')->length)->toBeGreaterThan(0);

    // A beat is not an arrival, so it is not a motion inside the group
    // that is already playing one: the attribute is its own.
    expect($tree->query('//*[@data-motion-pulse][@data-motion]')->length)->toBe(0);
});
