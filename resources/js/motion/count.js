/*
| The figures that count up to themselves.
|
| A card on the dashboard is one big number, and the number is the reason
| the card is there. Counting it up is the one piece of motion on this
| screen that is about the content rather than about the furniture: the
| figure is seen to be arrived at, and a reader who looks away and back
| has not missed anything, because where it lands is where it stays.
|
| Which is the whole design, and it is a short one: **the browser never
| decides what the figure says.** The server has already written it —
| grouped, in the currency, in the digits the setting asks for, shortened
| to `12.5 ألف ج.م` if that is what fits on a card (P5.3) — and that
| string is in the markup before this file runs. So the counter reads the
| number out of what is written, plays the frames in between, and then
| puts the server's own string back, character for character. The
| acceptance criterion for the phase is that the counter ends on exactly
| the right figure; it ends on the one figure nobody here computed.
|
|   <p data-numeric data-count>12,500.00 ج.م</p>
|
| That is the whole surface the markup gets, and it says what the figure
| is rather than how it should move — like `data-motion` next to it.
|
| Three things are worth knowing about the way it behaves.
|
| It waits to be seen. A figure below the fold counts when it is scrolled
| to (`arrival.js`), and one nobody ever scrolls to simply never counts:
| there is nothing hidden here, so never counting is a figure that was
| right the whole time.
|
| It starts again when the figure changes, which is what the phase asks
| for: the dashboard's period filter morphs every widget on the screen,
| and a card whose number has changed counts the new one from zero. A card
| whose number has *not* changed does nothing at all — the comparison is
| against the figure the server sent, not against whatever frame happened
| to be on screen when the morph landed.
|
| And it holds its width while it runs. A figure is counted in a box the
| size of its final self, because the alternative is a card that grows a
| character at a time and a caption beside it that gets pushed along: the
| same acceptance criterion as the entrance (D-063), kept the same way —
| one property, set when the motion starts and taken off when it ends.
*/

import { clock, progress } from './animate';
import { whenReached } from './arrival';
import { latin, number } from '../format';

/**
 * The figure inside the sentence: the first run of digits, with the
 * grouping separators and the decimals that belong to it. Everything
 * before and after it — a currency, a unit, a word — is text this file
 * does not read and does not touch.
 */
const FIGURE = /-?[0-9٠-٩][0-9٠-٩,]*(?:\.[0-9٠-٩]+)?/;

/** What each counted element is counting to, and what it last wrote. */
const counting = new WeakMap();

/** The number written in this text, and the text written around it. */
function figure(text) {
    const match = text.match(FIGURE);

    if (match === null) {
        return null;
    }

    const plain = latin(match[0]).replace(/,/g, '');
    const value = Number(plain);

    if (! Number.isFinite(value)) {
        return null;
    }

    const point = plain.indexOf('.');

    return {
        value,
        // However many the server wrote: a count of operations has none,
        // an amount has two, a shortened amount has one. A frame with a
        // different number of them would make the figure jump about.
        decimals: point === -1 ? 0 : plain.length - point - 1,
        before: text.slice(0, match.index),
        after: text.slice(match.index + match[0].length),
    };
}

/** One frame: the figure at this value, in the sentence it came in. */
function frame(element, state, value) {
    state.wrote = state.shape.before + number(value, state.shape.decimals) + state.shape.after;

    element.textContent = state.wrote;
}

/**
 * The end of a count, however it got there: the server's string back as
 * it was, and the width let go.
 */
function settle(element, state) {
    state.timer = null;
    state.wrote = state.text;

    element.textContent = state.text;
    element.style.removeProperty('min-inline-size');
}

function count(element, state) {
    const timer = clock('count');

    // No clock means no motion — not a faster one. The figure on screen
    // is already the right one, so it is left exactly where it is.
    if (timer === null) {
        return;
    }

    state.timer = timer;

    // Measured while the final figure is still the one in the box, which
    // is the only moment it can be measured.
    element.style.setProperty('min-inline-size', element.offsetWidth + 'px');

    const tick = () => {
        // A figure that has moved on since, or a clock that has been
        // cancelled: whatever is counting now, it is not this.
        if (state.timer !== timer || timer.playState !== 'running') {
            return;
        }

        frame(element, state, state.shape.value * progress(timer));

        requestAnimationFrame(tick);
    };

    // The last word belongs to the clock, not to a frame: an interrupted
    // count is rejected rather than finished, and leaves the settling to
    // whichever count replaced it.
    timer.finished.then(() => state.timer === timer && settle(element, state), () => {});

    tick();
}

/** Count whatever figure has just arrived, or just changed. */
export function counters(root = document) {
    const elements = root instanceof Element && root.hasAttribute('data-count')
        ? [root, ...root.querySelectorAll('[data-count]')]
        : [...root.querySelectorAll('[data-count]')];

    elements.forEach((element) => {
        // A figure is text. Anything with markup inside it is not one,
        // and writing a frame into it would throw its children away.
        if (element.children.length > 0) {
            return;
        }

        const text = element.textContent;
        const state = counting.get(element);

        // Nothing new: either the server sent the same figure again, or
        // what is in there is a frame this counter wrote a moment ago and
        // is about to write over.
        if (state && (text === state.text || text === state.wrote)) {
            return;
        }

        const shape = figure(text);

        if (shape === null) {
            return;
        }

        state?.timer?.cancel();

        const next = { text, shape, wrote: text, timer: null };

        counting.set(element, next);

        whenReached(element, () => {
            // It may have been given a newer figure while it waited to be
            // looked at. That one is counting; this one is history.
            if (counting.get(element) === next) {
                count(element, next);
            }
        });
    });
}
