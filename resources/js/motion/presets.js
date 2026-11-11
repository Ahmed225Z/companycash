/*
| The named motions. Markup names one of these — never a duration, never
| a curve — and this file is the only place that knows what the name means.
|
| Three rules hold for every preset here, and the motion test keeps them.
|
| Only `opacity` and `transform` move. Those are the two the compositor
| animates on its own thread; anything else asks the main thread to lay
| the page out again sixty times a second.
|
| The timing is named, not written: `duration` and `easing` are token
| names, resolved against the stylesheet when the motion plays, which is
| what makes one edit in that file reach every motion in this one.
|
| And the last keyframe is always the element's resting state — `1`, or
| `none`. Nothing hides what is about to be animated, so a browser that
| never runs this JS shows a finished page rather than a blank one, and
| a motion that is skipped leaves nothing behind to clean up.
*/

export const presets = {
    /** A page, or a panel the size of one, arriving from just below. */
    page: {
        opacity: [0, 1],
        transform: ['translateY(12px)', 'none'],
        duration: 'slow',
        easing: 'entrance',
    },

    /** A card in a grid of them; `card` is also the gap between two. */
    card: {
        opacity: [0, 1],
        transform: ['translateY(12px)', 'none'],
        duration: 'base',
        easing: 'entrance',
        stagger: 'card',
    },

    /** A row in a table. Shorter travel, tighter gap: there are many. */
    row: {
        opacity: [0, 1],
        transform: ['translateY(4px)', 'none'],
        duration: 'fast',
        easing: 'entrance',
        stagger: 'row',
    },

    /** Something that opens over the page: a modal, a drawer, a menu. */
    pop: {
        opacity: [0, 1],
        transform: ['scale(0.96)', 'none'],
        duration: 'base',
        easing: 'entrance',
    },

    /** The quiet one, for anything that should only appear. */
    fade: {
        opacity: [0, 1],
        duration: 'base',
        easing: 'entrance',
    },

    /** One beat of attention, and one only. */
    pulse: {
        transform: ['none', 'scale(1.03)', 'none'],
        duration: 'base',
        easing: 'standard',
    },
};

/** The properties a preset is allowed to move. */
export const animatable = ['opacity', 'transform'];
