/*
| The motion layer.
|
| Nine files and one rule: nothing outside this folder decides how long
| something takes. A Blade file names a motion, this layer looks the name
| up in `presets.js`, and `tokens.js` reads the timing off the stylesheet
| — which is why the acceptance criterion for this phase is a negative
| one. There is no duration written in the markup to find.
|
|   tokens.js      the durations and curves, read from the stylesheet
|   presets.js     the named motions, in terms of those tokens
|   animate.js     play() and clock() — all the project starts
|   lists.js       auto-animate, for a list that rearranges itself
|   arrival.js     has anybody seen this yet, asked once and answered once
|   reveal.js      the sections that wait until they are scrolled to
|   count.js       the figures that count up to themselves
|   directives.js  data-motion, and the Livewire lifecycle it hangs on
|   alpine.js      the same play(), reachable from an Alpine component
|
| It is exposed on `window.motion` like the other families, for the
| console and for the one-off case that is not a directive.
*/

import { clock, play, progress } from './animate';
import { whenReached } from './arrival';
import { counters } from './count';
import { lists } from './lists';
import { reveal } from './reveal';
import { scan } from './directives';
import { curve, duration, easing, reduced, stagger } from './tokens';

import './alpine';

window.motion = {
    play, clock, progress, lists, reveal, counters, whenReached, scan,
    duration, stagger, easing, curve, reduced,
};

export {
    play, clock, progress, lists, reveal, counters, whenReached, scan,
    duration, stagger, easing, curve, reduced,
};
