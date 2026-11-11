/*
| Sections that arrive when they are reached.
|
| A dashboard is taller than a screen, and a motion played on markup
| nobody has scrolled to yet is a motion nobody sees — the page would
| finish moving while the reader is still on its first screenful, and the
| rest would be waiting for them, already arrived. So a group marked
| `data-motion-scroll` is split in two at the moment it is scanned: what
| is on screen plays at once, as part of the page arriving, and what is
| below the fold is held until it comes up.
|
| Holding it means hiding it, and that is the one place in this layer
| where something is hidden before it moves. It is done here, from
| JavaScript, and only to an element that is off screen: a browser that
| never runs this file shows a finished page, and nothing a reader is
| looking at is ever taken away from them to be given back.
|
| `opacity` is all that is set — never a `transform`, never a height. The
| element keeps the size and the place the stylesheet gave it, so a card
| held back leaves exactly the space it will occupy and the page under it
| never moves. That is the phase's acceptance criterion, and it is the
| reason the hold is a single property.
|
| What crosses the edge together is played together. The observer hands
| over every element that crossed since it last reported, so a row of
| cards scrolled into view in one gesture is one group with the preset's
| stagger between them, while a single card reached on its own arrives
| without a delay in front of it.
|
| And nothing stays held. An observer reports an element crossing into
| view, which is the one thing that can fail to happen: a jump down the
| page can carry a section from below the fold to above the viewport
| between two sampled frames, and an element that was never in view has
| nothing to report. A section held at nothing for the rest of the visit
| is the worst thing this file could do, so every time there is reason to
| think the page has moved, whatever is still held is asked again.
*/

import { play } from './animate';
import { reduced } from './tokens';

/*
| How far in an element has to come before it counts as arrived: a tenth
| of the viewport, so nothing plays while it is still a sliver at the
| bottom edge and a tall card does not have to wait for its own middle.
|
| A geometry, not a timing — which is why it is written here rather than
| read from the stylesheet. The rule this layer keeps is that no duration
| and no curve lives outside the token block; where the edge of the
| viewport is is nobody's business but this file's.
*/
const edge = 0.9;

/** The element each held-back node belongs to, and gets its preset from. */
const held = new Map();

const observer = 'IntersectionObserver' in window
    ? new IntersectionObserver(arrive, { rootMargin: `0px 0px -${(1 - edge) * 100}% 0px` })
    : null;

/** Whether this element has already come far enough to count as arrived. */
function reached(element) {
    const box = element.getBoundingClientRect();

    // Something with no height has arrived by default, because it can
    // never arrive any other way: there is no place on the page to scroll
    // it to, and an observer has nothing to measure an element of no area
    // against. A closed dialog's wrapper is the case that matters — it is
    // a block, so it has the width of the column and the height of
    // nothing, and held back it would be a drawer that opens invisible.
    if (box.height === 0) {
        return true;
    }

    return box.top < window.innerHeight * edge;
}

function hold(element) {
    element.style.setProperty('opacity', '0');
}

function release(elements) {
    elements.forEach((element) => element.style.removeProperty('opacity'));
}

/**
 * Let these go, in groups: one group per owner, so the stagger belongs to
 * the cards of one list and not to whatever else happened to arrive in
 * the same gesture.
 */
function arrived(elements) {
    if (elements.length === 0) {
        return;
    }

    const groups = new Map();

    elements.forEach((element) => {
        const owner = held.get(element);

        held.delete(element);
        observer?.unobserve(element);

        groups.set(owner, [...(groups.get(owner) ?? []), element]);
    });

    groups.forEach((group, owner) => {
        // play() clears the hold on its way in. When it declines to run —
        // a browser asking for less movement, a preset that is not there
        // — nothing else will, so the hold comes off here instead.
        if (! play(owner.dataset.motion, group)) {
            release(group);
        }
    });
}

/** Everything still held that has, by now, come far enough. */
function sweep() {
    arrived([...held.keys()].filter(reached));
}

function arrive(entries) {
    arrived(entries.filter((entry) => entry.isIntersecting && held.has(entry.target)).map((entry) => entry.target));

    // Whatever this callback was about, something has moved. The sections
    // a jump skipped over are picked up here, because a jump always
    // brings something else into view.
    sweep();
}

// The two backstops, for the jump that brings nothing into view at all.
// Both are one question asked of a handful of elements — usually none, at
// which point `sweep` is a loop over an empty map — and never while the
// page is moving: `scrollend` fires once a gesture has settled.
window.addEventListener('scrollend', sweep, { passive: true });
window.addEventListener('resize', sweep, { passive: true });

/**
 * Play the part of this group that is already on screen, and hold the
 * rest until it is reached. Without an observer to watch the edge, the
 * whole group simply arrives — late is better than never.
 */
export function reveal(owner, elements) {
    const name = owner.dataset.motion;

    if (! observer || reduced()) {
        play(name, elements);

        return;
    }

    const here = [];
    const later = [];

    // One pass, because asking an element where it is costs the browser a
    // layout and there is no reason to ask twice.
    [...elements].forEach((element) => (reached(element) ? here : later).push(element));

    if (here.length > 0) {
        play(name, here);
    }

    later.forEach((element) => {
        hold(element);
        held.set(element, owner);
        observer.observe(element);
    });
}
