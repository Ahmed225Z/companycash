/*
| The directive, written the way the rest of this interface writes one: an
| attribute on the element, found at the document, with nothing to mount.
|
|   data-motion="page"              plays the preset on this element
|   data-motion="card" data-motion-children   plays it on each child, in
|                                   order, spaced by the preset's stagger
|   ... data-motion-scroll          and holds back whatever is below the
|                                   fold until it is scrolled to
|
| That is the whole surface a Blade file gets, and it is deliberately a
| name and not a number: markup says what kind of motion this is, the
| preset says what the kind means, and the tokens say how long it takes.
|
| An element is played once. Livewire morphs the page constantly — a
| filter, a sort, a saved row — and a card that re-introduced itself every
| time a figure above it changed would be the most tiring thing on screen.
| So what has already arrived is remembered, and only what is new moves.
|
| `data-motion` is how a thing *arrives*, and that is why a screen is not
| allowed to name one inside a group that is already arriving (D-063). A
| reaction is a different question — something that happens because the
| reader did something, or because the server has just said something new
| — and it has its own attribute, below.
|
|   data-motion-pulse               one beat, the first time it is seen
*/

import { play } from './animate';
import { counters } from './count';
import { lists } from './lists';
import { reveal } from './reveal';
import { whenReached } from './arrival';

const arrived = new WeakSet();
const beaten = new WeakSet();

function start(element) {
    if (arrived.has(element)) {
        return;
    }

    arrived.add(element);

    // The element itself, or each of its children — a grid of cards names
    // the motion once, on the grid, because the stagger is a fact about
    // the group and not about any one card in it.
    const group = element.hasAttribute('data-motion-children')
        ? [...element.children]
        : [element];

    // A child of a group has arrived as far as this is concerned, even
    // though its own motion has not played yet: whatever happens to it
    // next, it happens once.
    group.forEach((node) => arrived.add(node));

    if (element.hasAttribute('data-motion-scroll')) {
        reveal(element, group);

        return;
    }

    play(element.dataset.motion, group);
}

/*
| One beat of attention, and one only (P9.4).
|
| The warning this is for is a banner that stays — the overspend it
| reports is still true after a message would have faded — so the one
| thing it may do is say it is new. Once. A banner that beat again every
| time a figure somewhere on the page changed would be the opposite of a
| warning: something to learn to ignore.
|
| "The first time it is seen", not the first time it is rendered. A
| warning below the fold beats when the reader gets to it, which is the
| same question the figures ask (`arrival.js`) and the same answer: at
| once if it is already on screen, and never if nobody ever comes.
|
| Once per element, like an arrival — and that is exactly right here. A
| morph keeps the banner it already has (it is keyed), so a round trip
| about something else leaves it alone; a limit that has just been passed
| is a banner that was not on the page before, and it beats.
*/
function beat(element) {
    if (beaten.has(element)) {
        return;
    }

    beaten.add(element);

    whenReached(element, () => play('pulse', element));
}

/**
 * Play whatever has just arrived, beat whatever is new and needs saying
 * once, wire up whatever is a list, and count whatever figure is new.
 *
 * One scan for the four of them, because they hang on the same moments:
 * a page that arrived without a reload, and a fragment Livewire morphed.
 * The figures are the one part of this that is *expected* to happen
 * again — a card whose number changed counts the new one, which is how
 * the dashboard's period filter reaches them (P9.3).
 */
export function scan(root = document) {
    if (root instanceof Element && root.hasAttribute('data-motion')) {
        start(root);
    }

    root.querySelectorAll('[data-motion]').forEach(start);

    if (root instanceof Element && root.hasAttribute('data-motion-pulse')) {
        beat(root);
    }

    root.querySelectorAll('[data-motion-pulse]').forEach(beat);

    lists(root);
    counters(root);
}

// Livewire replaces the page without a reload under wire:navigate, and
// morphs parts of it on every round trip. Both bring markup this has
// never seen; neither raises load.
document.addEventListener('livewire:navigated', () => scan());

document.addEventListener('livewire:init', () => {
    window.Livewire?.hook('morphed', (payload) => scan(payload?.el ?? document));
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => scan());
} else {
    scan();
}
