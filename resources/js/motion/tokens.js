/*
| The numbers — or rather, where to find them.
|
| Not one duration and not one curve is written in this folder. They are
| declared once, as theme tokens in `resources/css/app.css`, and read from
| <html> here. The stylesheet and the browser half of the layer therefore
| cannot drift apart: there is nothing for either of them to drift from.
|
| Reading them off the document buys a second thing worth having. The
| reduced-motion block in that stylesheet empties the tokens, so a browser
| that asked for less movement hands this file zeros without being asked —
| and `reduced()` below means the layer never gets that far anyway.
|
| A token the stylesheet does not define reads as zero, and a motion of
| zero length does not play. That is deliberate: a motion nobody has timed
| should not happen, and inventing a speed for it here would make this
| file the second place a duration lives.
*/

const values = new Map();

function read(property) {
    if (! values.has(property)) {
        values.set(property, getComputedStyle(document.documentElement).getPropertyValue(property).trim());
    }

    return values.get(property);
}

/** A CSS time, in milliseconds, whichever unit it was written in. */
function time(property) {
    const value = read(property);

    if (value.endsWith('ms')) {
        return parseFloat(value);
    }

    if (value.endsWith('s')) {
        return parseFloat(value) * 1000;
    }

    return 0;
}

/** How long `--duration-<name>` says a motion lasts. */
export function duration(name) {
    return time(`--duration-${name}`);
}

/** The gap `--stagger-<name>` leaves between one item and the next. */
export function stagger(name) {
    return time(`--stagger-${name}`);
}

/**
 * The curve `--ease-<name>` names, in the shape Motion wants it: the four
 * numbers out of the declared cubic-bezier. Anything written as a keyword
 * is handed over as it stands.
 */
export function easing(name) {
    const value = read(`--ease-${name}`);
    const numbers = value.match(/-?\d*\.?\d+/g) ?? [];

    if (value.startsWith('cubic-bezier') && numbers.length === 4) {
        return numbers.map(Number);
    }

    return value || 'linear';
}

/** The same curve as the stylesheet wrote it, for APIs that take CSS. */
export function curve(name) {
    return read(`--ease-${name}`) || 'linear';
}

const quieter = window.matchMedia('(prefers-reduced-motion: reduce)');

/** Whether this browser has asked for less movement. */
export function reduced() {
    return quieter.matches;
}

// The tokens are different on the other side of that preference, so the
// cached copies are dropped the moment it changes.
quieter.addEventListener('change', () => values.clear());
