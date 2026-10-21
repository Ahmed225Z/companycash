/*
| Dropdowns are popovers, so Escape, click-away and the top layer are the
| browser's problem. Ours is placing one under its trigger — anchor
| positioning is not something we can rely on everywhere yet — and keeping
| aria-expanded honest on the button.
*/

const GAP = 6;

function place(menu) {
    const trigger = document.querySelector(`[data-dropdown-trigger="${menu.id}"]`);

    if (!trigger) {
        return;
    }

    const anchor = trigger.getBoundingClientRect();
    const menuBox = menu.getBoundingClientRect();
    const alignEnd = (menu.dataset.align ?? 'end') === 'end';
    const rtl = document.documentElement.dir === 'rtl';

    // "end" means the menu's trailing edge lines up with the trigger's,
    // which is the left in Arabic and the right in English.
    const alignRight = alignEnd !== rtl;

    let left = alignRight ? anchor.right - menuBox.width : anchor.left;
    left = Math.min(Math.max(GAP, left), window.innerWidth - menuBox.width - GAP);

    // Flip above the trigger when there is no room beneath it.
    const below = anchor.bottom + GAP;
    const top = below + menuBox.height > window.innerHeight
        ? Math.max(GAP, anchor.top - menuBox.height - GAP)
        : below;

    menu.style.position = 'fixed';
    menu.style.margin = '0';

    // The popover UA stylesheet sets `inset: 0`, which over-constrains the
    // box: with a width as well, the browser has to drop one edge, and in
    // RTL the one it drops is `left` — so a menu placed by `left` alone
    // silently snapped to the right of the screen. Clear the inset first.
    menu.style.inset = 'auto';
    menu.style.left = `${Math.round(left)}px`;
    menu.style.top = `${Math.round(top)}px`;
}

document.addEventListener('toggle', (event) => {
    const menu = event.target;

    if (!menu.matches?.('[data-dropdown]')) {
        return;
    }

    const open = event.newState === 'open';

    document.querySelector(`[data-dropdown-trigger="${menu.id}"]`)
        ?.setAttribute('aria-expanded', open ? 'true' : 'false');

    if (open) {
        place(menu);
        menu.querySelector('[role="menuitem"]')?.focus();
    }
}, true);

// A menu pinned to a trigger that has since moved is worse than no menu.
window.addEventListener('resize', () => {
    document.querySelectorAll('[data-dropdown]:popover-open').forEach(place);
});
