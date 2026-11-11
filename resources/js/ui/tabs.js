/*
| The ARIA tab pattern: one tab in the tab order at a time, the arrow keys
| moving between them, and the panels following.
|
| Left and right are read as "previous" and "next" against the direction of
| the page, so the arrows do the expected thing in Arabic too.
|
| A group marked data-tabs-nav is a server-rendered tabset: only the panel
| it came back with exists, so nothing here shows or hides anything. The
| arrows still move the focus along the tabs, and the tab itself says what
| pressing it does.
*/

/*
| The indicator that slides (P9.4).
|
| One element behind the tabs rather than a background on each of them,
| because a background cannot travel: switching tabs would be two state
| changes happening at once in two different places, and what the reader
| follows is a single thing moving to where they just pressed.
|
| Its geometry is measured, never declared — the tab's own width and
| offset, read off the page — which is also what makes it mirror in Arabic
| without a rule of its own: the browser has already laid the tabs out in
| the reading direction, and this only copies the answer.
|
| The timing is the stylesheet's, as always. This file writes two numbers
| and nothing else; the transition that makes them a motion is a rule in
| `app.css` reading the same tokens as everything on this site.
|
| And nothing here is required for a tabset to work. Until the indicator
| has been placed it is invisible and the current tab carries its own
| background, so a browser that never runs this file still says which tab
| is open — which is why the flag that marks it placed lives on the
| indicator (and is read by the fallback through `:has()`), and why the
| indicator is `wire:ignore`: a morph that re-renders the tabs must not
| wipe the only two numbers the stylesheet is transitioning between.
*/

const watched = new WeakSet();

/** Re-place the indicator whenever the tabs are laid out differently. */
function watch(list) {
    if (watched.has(list) || typeof ResizeObserver !== 'function') {
        return;
    }

    watched.add(list);

    // A tabset inside a closed drawer has no size to measure; this is also
    // how it gets one — the observer reports the moment it opens.
    new ResizeObserver(() => indicate(list)).observe(list);
}

/** Put the indicator behind this tab. */
function slide(tab) {
    const list = tab.closest('[role="tablist"]');
    const indicator = list?.querySelector('[data-tabs-indicator]');

    if (! indicator) {
        return;
    }

    watch(list);

    const box = tab.getBoundingClientRect();

    if (box.width === 0) {
        return;
    }

    /*
    | How far it still has to go, measured rather than worked out: the gap
    | between where the indicator is now and where the tab is, added to
    | however far it has already been moved.
    |
    | A difference of two boxes, so whatever the page as a whole is doing
    | — a transform mid-entrance, a scroll — moves both of them by the
    | same amount and cancels out. It needs no arithmetic over borders and
    | padding, and it corrects itself: an answer that was slightly wrong
    | is measured again the next time anything moves.
    |
    | The edge it measures is the one `inset-inline-start: 0` has pinned,
    | which is the left in English and the right in Arabic. That is the
    | only thing here that reads the direction, and it has to be that edge
    | rather than either physical one: the other edge moves while the
    | width is still animating, and the whole point of a difference is
    | that both sides of it are standing still.
    */
    const moved = parseFloat(getComputedStyle(indicator).translate) || 0;
    const here = indicator.getBoundingClientRect();

    const shift = getComputedStyle(list).direction === 'rtl'
        ? box.right - here.right
        : box.left - here.left;

    indicator.style.inlineSize = `${box.width}px`;
    indicator.style.translate = `${moved + shift}px`;

    // On the next frame, so the first placement is not a slide in from the
    // corner: the stylesheet only transitions a placed indicator.
    requestAnimationFrame(() => indicator.setAttribute('data-tabs-ready', ''));
}

/** Put the indicator behind the current tab of every tabset in here. */
export function indicate(root = document) {
    const scope = root instanceof Element || root instanceof Document ? root : document;

    scope.querySelectorAll('[role="tab"][aria-selected="true"]').forEach(slide);
}

function select(group, key, { focus = false } = {}) {
    group.querySelectorAll('[role="tab"]').forEach((tab) => {
        const active = tab.dataset.tab === key;

        tab.setAttribute('aria-selected', active ? 'true' : 'false');
        tab.tabIndex = active ? 0 : -1;

        if (active && focus) {
            tab.focus();
        }
    });

    group.querySelectorAll('[data-tab-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.tabPanel !== key;
    });

    indicate(group);

    group.dispatchEvent(new CustomEvent('tabs:changed', { detail: { tab: key }, bubbles: true }));
}

document.addEventListener('click', (event) => {
    const tab = event.target.closest('[role="tab"][data-tab]');

    if (! tab) {
        return;
    }

    const group = tab.closest('[data-tabs]');

    if (group) {
        select(group, tab.dataset.tab);

        return;
    }

    // A server-rendered tabset answers from the server, and that takes as
    // long as it takes. The indicator does not wait for it: the press is
    // the thing it is reporting, and the render that follows puts it in
    // the same place it has already gone to.
    if (tab.closest('[data-tabs-nav]')) {
        slide(tab);
    }
});

document.addEventListener('keydown', (event) => {
    const tab = event.target.closest?.('[role="tab"][data-tab]');
    const group = tab?.closest('[data-tabs], [data-tabs-nav]');

    if (!group) {
        return;
    }

    const served = group.hasAttribute('data-tabs-nav');

    const tabs = [...group.querySelectorAll('[role="tab"]')];
    const index = tabs.indexOf(tab);
    const rtl = document.documentElement.dir === 'rtl';

    const step = {
        ArrowRight: rtl ? -1 : 1,
        ArrowLeft: rtl ? 1 : -1,
        ArrowDown: 1,
        ArrowUp: -1,
    }[event.key];

    let next = null;

    if (step) {
        next = tabs[(index + step + tabs.length) % tabs.length];
    } else if (event.key === 'Home') {
        next = tabs[0];
    } else if (event.key === 'End') {
        next = tabs[tabs.length - 1];
    }

    if (next) {
        event.preventDefault();

        if (served) {
            next.focus();
        } else {
            select(group, next.dataset.tab, { focus: true });
        }
    }
});

/*
| The moments that bring tabs this file has not seen, or move the ones it
| has: a page that arrived without a reload, a fragment Livewire morphed —
| which is how a server-rendered tabset reports the tab it settled on —
| and the first load.
*/
document.addEventListener('livewire:navigated', () => indicate());

document.addEventListener('livewire:init', () => {
    window.Livewire?.hook('morphed', (payload) => indicate(payload?.el ?? document));
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => indicate());
} else {
    indicate();
}

window.tabs = { select, indicate };
