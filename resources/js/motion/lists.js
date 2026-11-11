/*
| Lists that rearrange themselves — which is every table on this site
| (P9.4).
|
| A preset can play a row in, but it cannot play the gap a deleted row
| leaves behind or carry a sorted row to its new place: by the time the
| markup has changed, the old positions are gone. Measuring them before
| and filling in the difference after is the one job
| `@formkit/auto-animate` does, and it is wired here so the markup only
| has to say which parent is a list.
|
|   data-animate-list          the rows of this parent are a list
|   data-animate-list="card"   ... played by a preset other than `row`
|
| A list is wired once and the library watches it from then on, which is
| what makes it survive a Livewire morph that replaces every row inside.
|
| What it is NOT is a second engine. The library brings the measuring and
| the observer; every keyframe it plays is built here, out of the same
| presets and the same tokens as the rest of the layer — which is what the
| plugin below is for. Its own defaults would have been three motions this
| site never agreed to: a quarter of a second on `ease-in-out`, which is
| in no token here, an entrance half again as long as that with no stagger
| at all, and an `ease-in` and an `ease-out` written into the library.
|
| Passing a plugin also takes over the reduced-motion preference, which
| the library only reads for itself when it is given plain options. It
| costs nothing to honour: every duration here is a token, and the
| stylesheet empties the tokens, so a browser asking for less movement
| gets three motions of a hundredth of a millisecond.
|
| And one motion per row, always. A row that is new to the page is played
| in by the preset; a row that moved is carried; a row that left is gone.
| Two of those overlapping on the same row is the flicker this phase's
| acceptance criterion is about, so the three are one decision, made in
| one place, by the function the library asks.
*/

import autoAnimate from '@formkit/auto-animate';
import { animatable, presets } from './presets';
import { curve, duration, stagger } from './tokens';

const wired = new WeakSet();

/*
| The order a row takes in the queue.
|
| The stagger is a fact about the group, as it is in the entrance (D-063),
| but the library asks about one row at a time and says nothing about how
| many others arrived with it. So they are counted: every row added in the
| same batch gets the next place in the queue, and the count is dropped as
| soon as the batch is over.
|
| It can be dropped on a microtask because the library handles a whole
| mutation list in one synchronous pass — so the rows of one morph are one
| batch by construction, and the next morph starts again from the front.
*/
const queue = new Map();

function place(parent) {
    if (! queue.has(parent)) {
        queue.set(parent, 0);

        queueMicrotask(() => queue.delete(parent));
    }

    const index = queue.get(parent);

    queue.set(parent, index + 1);

    return index;
}

/** The properties a preset moves, in the shape a keyframe effect takes. */
function keyframes(preset) {
    const moved = {};

    animatable.forEach((property) => {
        if (property in preset) {
            moved[property] = preset[property];
        }
    });

    return moved;
}

/**
 * A row that is new to the page: the preset, with the row's place in the
 * queue in front of it.
 *
 * `fill: 'backwards'` is what makes the gap a stagger leaves an empty one
 * — the row holds the first keyframe while it waits its turn instead of
 * sitting at full opacity until it starts. It is deliberately not
 * `'both'`: a filled end state is a `transform: none` committed for good,
 * which would quietly beat the next `hover:` rule that tried to move the
 * row (D-062).
 */
function arriving(element, preset) {
    return new KeyframeEffect(element, keyframes(preset), {
        duration: duration(preset.duration),
        easing: curve(preset.easing),
        delay: place(element.parentElement) * stagger(preset.stagger ?? ''),
        fill: 'backwards',
    });
}

/**
 * A row that is still here but somewhere else: carried from where it was
 * to where it now is.
 *
 * `transform` and nothing else — not the width and height the library's
 * own version animates. A row's width is the table's business, and a list
 * closing a gap should not be asking the page to be laid out again sixty
 * times a second (P9.5).
 */
function moving(element, preset, from, to) {
    const x = from.left - to.left;
    const y = from.top - to.top;

    return new KeyframeEffect(element, {
        transform: [`translate(${x}px, ${y}px)`, 'none'],
    }, {
        duration: duration(preset.duration),
        easing: curve(preset.easing),
    });
}

/**
 * Not a motion: the element is left exactly where it is.
 *
 * The library hands the list itself over along with its rows — it has to,
 * because a list can be a row of another one — and a `<tbody>` carried
 * bodily across the screen while the rows inside it arrive is the one
 * motion nobody asked for. It still gets an animation rather than
 * nothing, because the library measures the list again when this
 * finishes, and that bookkeeping is what the next rearrangement is
 * measured against.
 */
function still(element) {
    return new KeyframeEffect(element, { transform: ['none', 'none'] }, {
        duration: duration('instant'),
    });
}

/**
 * A row that has gone: taken away at once, and what is seen is the rows
 * under it closing the gap.
 *
 * There is no fade here on purpose. To animate something out of a list
 * the library has to put it back in the document and take it out of the
 * flow — and an absolutely positioned `<tr>` is not a table row any more:
 * the browser blockifies it, the cells lose the widths the table was
 * giving them, and the row squashes in front of the reader. That is the
 * jump this phase is measured against, so the row is held at nothing for
 * the length of a motion nobody watches and then dropped.
 */
function leaving(element) {
    return new KeyframeEffect(element, { opacity: [0, 0] }, {
        duration: duration('instant'),
    });
}

/** Wire up every list on the page that is not wired yet. */
export function lists(root = document) {
    const parents = root instanceof Element && root.hasAttribute('data-animate-list')
        ? [root, ...root.querySelectorAll('[data-animate-list]')]
        : [...root.querySelectorAll('[data-animate-list]')];

    parents.forEach((parent) => {
        if (wired.has(parent)) {
            return;
        }

        wired.add(parent);

        const preset = presets[parent.dataset.animateList || 'row'] ?? presets.row;

        autoAnimate(parent, (element, action, from, to) => {
            if (element === parent) {
                return still(element);
            }

            if (action === 'add') {
                return arriving(element, preset);
            }

            if (action === 'remain') {
                return moving(element, preset, from, to);
            }

            return leaving(element);
        });
    });
}
