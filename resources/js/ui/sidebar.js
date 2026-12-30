/*
| The sidebar: wide or icons-only on a desktop, a drawer on a phone.
|
| Both states live on <html> as data attributes, because the inline script
| in the head sets the collapsed one before the page is painted and the
| stylesheet reads it from there. This file owns everything after that
| first paint, and the markup needs no wiring: any button carrying
| data-sidebar-toggle collapses the sidebar, any button carrying
| data-sidebar-drawer-toggle opens the drawer, and the backdrop closes it.
|
| Only the collapsed preference is remembered. A drawer that was open when
| somebody left a page should not be open when they come back to it — it
| covers the page it was opened from.
*/

import { play } from '../motion/animate';

const STORAGE_KEY = 'sidebar';

const root = document.documentElement;

function collapsed() {
    return root.dataset.sidebar === 'collapsed';
}

function announce() {
    const open = !collapsed();

    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.querySelectorAll('[data-sidebar-drawer-toggle]').forEach((button) => {
        button.setAttribute('aria-expanded', drawerOpen() ? 'true' : 'false');
    });

    document.dispatchEvent(new CustomEvent('sidebar:changed', {
        detail: { collapsed: collapsed(), drawer: drawerOpen() },
    }));
}

/*
| Opening the sidebar back up, as a motion.
|
| The width itself is not one. A column changing width is layout, and
| layout cannot be animated at sixty frames a second on a page the size of
| the dashboard — measured, not assumed (D-066) — so the collapse happens
| at once and the page is laid out once.
|
| What can be a motion is the thing the wide sidebar has that the narrow
| one does not: the labels. They fade in on `opacity`, which the compositor
| owns, so opening still reads as something arriving rather than a snap —
| and it arrives into a width that has already settled. Collapsing gets
| nothing, because what would be animated is on its way to `display: none`.
*/
function labels() {
    if (! collapsed()) {
        play('fade', document.querySelectorAll('.shell-label'));
    }
}

/** Collapse the sidebar to icons, or open it back up. */
export function collapse(next = !collapsed()) {
    root.dataset.sidebar = next ? 'collapsed' : 'expanded';

    try {
        localStorage.setItem(STORAGE_KEY, next ? 'collapsed' : 'expanded');
    } catch (error) {
        // Storage can be blocked; the choice still holds for this page.
    }

    announce();
    labels();
}

function drawerOpen() {
    return root.dataset.sidebarDrawer === 'open';
}

/** Slide the sidebar in over the page, or send it back off-canvas. */
export function drawer(next = !drawerOpen()) {
    if (next) {
        root.dataset.sidebarDrawer = 'open';
    } else {
        delete root.dataset.sidebarDrawer;
    }

    announce();
}

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-sidebar-toggle]')) {
        collapse();

        return;
    }

    if (event.target.closest('[data-sidebar-drawer-toggle]')) {
        drawer();

        return;
    }

    if (event.target.closest('[data-sidebar-backdrop]')) {
        drawer(false);

        return;
    }

    // Following a link from the drawer leaves it covering the page it just
    // took you to on anything that renders without a reload.
    if (drawerOpen() && event.target.closest('[data-sidebar-panel] a[href]')) {
        drawer(false);
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && drawerOpen()) {
        drawer(false);

        document.querySelector('[data-sidebar-drawer-toggle]')?.focus();
    }
});

// A window wide enough for the sidebar to be furniture again has no drawer.
window.matchMedia('(width >= 48rem)').addEventListener('change', (event) => {
    if (event.matches && drawerOpen()) {
        drawer(false);
    }
});

/*
| The list is taller than the screen, so a page opened from the bottom of
| it would otherwise come back with the list at the top and its own name
| out of sight. Set rather than animated: nobody asked for a movement.
*/
function reveal() {
    const list = document.querySelector('[data-sidebar-nav]');
    const here = list?.querySelector('[aria-current="page"]');

    if (here) {
        list.scrollTop += here.getBoundingClientRect().top
            - list.getBoundingClientRect().top
            - (list.clientHeight - here.offsetHeight) / 2;
    }
}

reveal();

window.sidebar = { collapse, drawer };

announce();
