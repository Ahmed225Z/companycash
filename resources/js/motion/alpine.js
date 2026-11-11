/*
| The Alpine door.
|
| Alpine is on the page because Livewire 4 brings it, and nothing in this
| interface is an Alpine component today: the whole thing is rendered on
| the server and wired at the document. So this file is a door, not a
| second engine — `x-motion` and `$motion` reach the same `play()` the
| attribute does, so whatever is written as an Alpine component one day is
| timed by the same tokens as everything that was not.
|
|   <div x-motion="card">              plays the preset on this element
|   <div x-motion.children="card">     plays it on each child
|   $motion.play('pop', $refs.panel)   from anywhere in a component
|
| The expression is read as the preset's name rather than evaluated: there
| is no state here to evaluate it against, and `x-motion="card"` in a
| Blade file should mean the same thing `data-motion="card"` does.
*/

import { play } from './animate';
import { lists } from './lists';

document.addEventListener('alpine:init', () => {
    const alpine = window.Alpine;

    if (! alpine) {
        return;
    }

    alpine.directive('motion', (element, { expression, modifiers }) => {
        const name = (expression || 'fade').replace(/['"]/g, '').trim();

        play(name, modifiers.includes('children') ? element.children : element);
    });

    alpine.magic('motion', () => ({ play, lists }));
});
