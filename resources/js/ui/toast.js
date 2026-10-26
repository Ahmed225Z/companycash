/*
| Passing messages. Each variant has its own <template> rendered by the
| toast component, so what a toast looks like is defined once in Blade with
| every other component, and this file only clones the right one.
*/

export function toast(message, { variant = 'info', timeout = 5000 } = {}) {
    const host = document.querySelector('[data-toast-region]');
    const template = document.querySelector(`[data-toast-template="${variant}"]`)
        ?? document.querySelector('[data-toast-template="info"]');

    if (!host || !template) {
        return null;
    }

    const node = template.content.firstElementChild.cloneNode(true);

    node.querySelector('[data-toast-message]').textContent = message;
    host.appendChild(node);

    if (timeout > 0) {
        setTimeout(() => node.remove(), timeout);
    }

    return node;
}

document.addEventListener('click', (event) => {
    const closer = event.target.closest('[data-toast-close]');

    if (closer) {
        closer.closest('[data-toast]').remove();
    }
});

// A banner dismissal is the same gesture, and just as local.
document.addEventListener('click', (event) => {
    const dismiss = event.target.closest('[data-dismiss-banner]');

    if (dismiss) {
        dismiss.closest('[role="alert"], [role="status"]')?.remove();
    }
});

// The server says what happened; the browser is what has a corner to put
// it in. Livewire raises its events on window.
window.addEventListener('toast', (event) => {
    if (event.detail?.message) {
        toast(event.detail.message, { variant: event.detail.variant ?? 'info' });
    }
});

window.toast = toast;
