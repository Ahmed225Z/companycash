/*
| The engine. Two functions, and between them they are the only things in
| the project allowed to start an animation: `play()`, which moves a
| property, and `clock()`, which moves nothing and is only consulted for
| the time.
|
| It is Motion's `mini` build on purpose: the browser's own Web Animations
| API with a few hundred bytes of wrapper, so an `opacity` or a `transform`
| it starts runs on the compositor and keeps running while the main thread
| is busy answering a Livewire round trip. The full build carries a
| JavaScript animation loop this interface has no use for.
|
| `play()` takes the name of a preset and whatever it should play on, and
| everything about how it moves comes from that preset and the tokens it
| names. There is no duration argument, because a caller that could pass
| one would be a caller that could disagree with the rest of the site.
|
| Two things happen around the motion rather than in it. `will-change` is
| set for the life of the animation and taken off at the end, which is the
| only honest reading of "only where it is needed" — a layer promoted for
| good is a layer the browser keeps paying for. And the inline styles the
| animation leaves on the element are removed, because the last keyframe
| of every preset is the element's resting state and the stylesheet
| already says so: left behind, a committed `transform: none` would
| quietly beat the next `hover:` rule that tried to lift the thing.
|
| That clearing happens at both ends, and the one on the way in is the
| important one. An animation that is interrupted — and Motion interrupts
| the running one whenever a second starts on the same property — commits
| the value it had reached and never reports finishing, so its cleanup
| never runs. Half an entrance committed that way is an element left at
| `opacity: 0`, which is to say an invisible one. Clearing before every
| motion means the worst an interruption can leave behind is picked up by
| the next motion rather than by somebody reading the page.
*/

import { animate } from 'motion/mini';
import { animatable, presets } from './presets';
import { curve, duration, easing, reduced, stagger } from './tokens';

/** Whatever was handed over — a node, a list, a selector — as an array. */
function resolve(target) {
    if (typeof target === 'string') {
        return [...document.querySelectorAll(target)];
    }

    if (target instanceof Element) {
        return [target];
    }

    return [...(target ?? [])].filter((node) => node instanceof Element);
}

function clear(elements, properties) {
    elements.forEach((element) => {
        properties.forEach((property) => element.style.removeProperty(property));

        element.style.removeProperty('will-change');
    });
}

/**
 * Play a preset on one element or on many.
 *
 * Returns the running animation, or null when nothing ran: an unknown
 * preset, no elements, a duration the stylesheet never defined, or a
 * browser that asked for less movement. Nothing is left half-applied in
 * any of those cases — the resting state is the end state.
 */
export function play(name, target, { stagger: step, easing: curve } = {}) {
    const preset = presets[name];

    if (! preset || reduced()) {
        return null;
    }

    const elements = resolve(target);
    const seconds = duration(preset.duration) / 1000;

    if (elements.length === 0 || seconds <= 0) {
        return null;
    }

    const keyframes = {};

    animatable.forEach((property) => {
        if (property in preset) {
            keyframes[property] = preset[property];
        }
    });

    const properties = Object.keys(keyframes);
    const gap = stagger(step ?? preset.stagger ?? '') / 1000;

    clear(elements, animatable);

    elements.forEach((element) => {
        element.style.setProperty('will-change', properties.join(', '));
    });

    const animation = animate(elements, keyframes, {
        duration: seconds,
        ease: easing(curve ?? preset.easing ?? 'entrance'),
        delay: (index) => index * gap,
    });

    animation.then(() => clear(elements, properties));

    return animation;
}

/*
| And a clock, for the one motion in this interface that is not a property
| of an element: a figure counting up to itself (P9.3).
|
| A counter needs exactly two things from this layer — how long it has,
| and how far along it is — and what it does with them is write text,
| which is nothing the compositor can help with. Writing a loop for that
| would mean writing the curve out as arithmetic here, which is the one
| number this folder is not allowed to keep a copy of.
|
| So the browser is asked to keep the time instead. An effect with no
| target is a real animation on the document's own timeline, timed and
| eased by the tokens like everything else, that moves nothing at all;
| whoever started it reads the progress off it frame by frame. There is
| nothing attached to it to leave behind and nothing to clean up.
*/

/**
 * Start a clock of this duration on this curve, or null where there is
 * none to start: a browser asking for less movement, a browser without
 * the constructors, or a duration the stylesheet never defined.
 *
 * A caller that gets null has not been slowed down, it has been told
 * there is no motion — and for a figure already written on the page, the
 * right answer to that is to leave it alone.
 */
export function clock(name, ease = 'standard') {
    const length = duration(name);

    if (reduced() || length <= 0 || typeof Animation !== 'function' || typeof KeyframeEffect !== 'function') {
        return null;
    }

    const timer = new Animation(
        new KeyframeEffect(null, null, { duration: length, easing: curve(ease) }),
        document.timeline,
    );

    timer.play();

    return timer;
}

/**
 * How far along a clock is, from 0 to 1, with its curve applied.
 *
 * The browser does the easing: it is already holding the curve the clock
 * was started with, and the alternative is a second implementation of
 * `cubic-bezier` in a folder whose whole rule is that it does not keep
 * numbers. Where it declines to report a progress — outside the active
 * phase there is none — the straight line through the same duration is
 * the honest second answer.
 */
export function progress(timer) {
    const timing = timer.effect?.getComputedTiming() ?? {};

    if (typeof timing.progress === 'number') {
        return timing.progress;
    }

    const length = Number(timing.activeDuration) || 0;

    return length > 0 ? Math.min(Number(timer.currentTime) / length, 1) : 1;
}
