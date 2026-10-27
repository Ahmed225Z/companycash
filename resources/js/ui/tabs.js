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

    group.dispatchEvent(new CustomEvent('tabs:changed', { detail: { tab: key }, bubbles: true }));
}

document.addEventListener('click', (event) => {
    const tab = event.target.closest('[role="tab"][data-tab]');
    const group = tab?.closest('[data-tabs]');

    if (group) {
        select(group, tab.dataset.tab);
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

window.tabs = { select };
