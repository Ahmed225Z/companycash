/*
| ⌘K — or Ctrl+K away from a Mac.
|
| The dialog does the opening, closing and focus trapping; this only filters
| the list and moves a highlight through what is left. Matching runs against
| a haystack PHP prepared, so the browser never has to decide how to
| lowercase Arabic.
*/

import { open } from './dialogs.js';

function palette() {
    return document.querySelector('[data-command-palette]');
}

function items(root) {
    return [...root.querySelectorAll('[data-command]')].filter((item) => !item.closest('li').hidden);
}

function highlight(root, index) {
    const visible = items(root);

    visible.forEach((item, position) => {
        const active = position === index;

        item.toggleAttribute('aria-current', active);
        item.closest('li').setAttribute('aria-selected', active ? 'true' : 'false');

        if (active) {
            item.scrollIntoView({ block: 'nearest' });
        }
    });

    root.dataset.active = String(index);
}

function filter(root, term) {
    const needle = term.trim().toLowerCase();

    root.querySelectorAll('[data-command]').forEach((item) => {
        item.closest('li').hidden = needle !== '' && !item.dataset.haystack.includes(needle);
    });

    const empty = root.querySelector('[data-command-empty]');

    if (empty) {
        empty.hidden = items(root).length > 0;
    }

    highlight(root, 0);
}

document.addEventListener('keydown', (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        const root = palette();

        if (!root) {
            return;
        }

        event.preventDefault();

        if (!root.open) {
            open('command-palette');
            root.querySelector('[data-command-input]')?.focus();
        }
    }
});

document.addEventListener('input', (event) => {
    if (event.target.matches('[data-command-input]')) {
        filter(event.target.closest('[data-command-palette]'), event.target.value);
    }
});

document.addEventListener('keydown', (event) => {
    const root = event.target.closest?.('[data-command-palette]');

    if (!root || !['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
        return;
    }

    const visible = items(root);

    if (visible.length === 0) {
        return;
    }

    const current = Number(root.dataset.active ?? 0);

    if (event.key === 'Enter') {
        event.preventDefault();
        visible[current]?.click();

        return;
    }

    event.preventDefault();

    const step = event.key === 'ArrowDown' ? 1 : -1;

    highlight(root, (current + step + visible.length) % visible.length);
});

// Opening always starts from a clean slate rather than the last search.
document.addEventListener('close', (event) => {
    if (event.target.matches?.('[data-command-palette]')) {
        const input = event.target.querySelector('[data-command-input]');

        if (input) {
            input.value = '';
            filter(event.target, '');
        }
    }
}, true);
