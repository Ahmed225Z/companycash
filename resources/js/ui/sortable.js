/*
| Dragging a row of a tree table onto another row.
|
| The browser's own drag events do all the carrying; this file only decides
| what a drop *means* and tells the server. A row is read in three bands:
| the top quarter means "put it above this one", the bottom quarter means
| "below", and the middle means "inside this one".
|
| Nothing here judges whether a move is allowed. A category that cannot go
| where it was dropped — into its own branch, or past the deepest level the
| tree permits — is refused on the server, which already has the sentence
| for it. Two copies of those rules would be one copy too many, and the one
| in the browser would be the one that goes stale.
*/

// How much of a row, at each end, means "next to" rather than "inside".
const EDGE = 0.25;

let dragged = null;
let marked = null;

function unmark() {
    marked?.removeAttribute('data-drop');
    marked = null;
}

function rowAt(target) {
    const row = target?.closest?.('[data-category]');

    return row?.closest('[data-sortable-tree]') ? row : null;
}

function intent(row, clientY) {
    const box = row.getBoundingClientRect();
    const offset = (clientY - box.top) / box.height;

    if (offset < EDGE) {
        return 'before';
    }

    return offset > 1 - EDGE ? 'after' : 'inside';
}

document.addEventListener('dragstart', (event) => {
    const row = rowAt(event.target?.closest?.('[data-tree-grip]'));

    if (!row) {
        return;
    }

    dragged = row;
    row.setAttribute('data-dragging', '');

    event.dataTransfer.effectAllowed = 'move';
    // Firefox cancels a drag that carries nothing at all.
    event.dataTransfer.setData('text/plain', row.dataset.category);
    // The row, not the grip: what is being moved is the whole line.
    event.dataTransfer.setDragImage(row, 0, 0);
});

document.addEventListener('dragover', (event) => {
    if (!dragged) {
        return;
    }

    const row = rowAt(event.target);

    if (!row || row === dragged) {
        unmark();

        return;
    }

    // Only a prevented dragover makes a drop possible at all.
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';

    if (marked !== row) {
        unmark();
        marked = row;
    }

    row.setAttribute('data-drop', intent(row, event.clientY));
});

document.addEventListener('drop', (event) => {
    if (!dragged || !marked) {
        return;
    }

    event.preventDefault();

    const category = Number(dragged.dataset.category);
    const target = Number(marked.dataset.category);
    const position = marked.dataset.drop;

    unmark();

    window.Livewire?.dispatch('category-dropped', { category, target, position });
});

// Dropped, cancelled or let go over nothing: the same tidying either way.
document.addEventListener('dragend', () => {
    dragged?.removeAttribute('data-dragging');
    dragged = null;
    unmark();
});
