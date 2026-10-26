/*
| Modals, drawers and the command palette are all native <dialog> elements.
|
| showModal() is what makes them behave: the browser traps focus inside,
| sends Escape to the dialog, returns focus to whatever opened it, and puts
| it in the top layer. So this file only has to decide what opens and what
| closes — nothing here re-implements any of that.
*/

export function open(name) {
    document.getElementById(`dialog-${name}`)?.showModal();
}

export function close(name) {
    document.getElementById(`dialog-${name}`)?.close();
}

document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-dialog-open]');

    if (opener) {
        event.preventDefault();
        open(opener.dataset.dialogOpen);

        return;
    }

    const closer = event.target.closest('[data-dialog-close]');

    if (closer) {
        event.preventDefault();
        closer.closest('dialog')?.close();

        return;
    }

    // A click that lands on the dialog element itself is a click on its
    // backdrop: the content inside is always a child, never the dialog.
    const dialog = event.target.closest('dialog[data-dialog-light-dismiss]');

    if (dialog && event.target === dialog) {
        dialog.close();
    }
});

/*
| Livewire opens and closes these too. A component that has just loaded a
| category into its drawer has no other way to show it — the markup is
| already on the page, and showModal() is a call, not an attribute.
|
| Livewire raises its events on window, so that is where they are heard.
*/
window.addEventListener('dialog-open', (event) => open(event.detail?.name));
window.addEventListener('dialog-close', (event) => close(event.detail?.name));

window.dialog = { open, close };
