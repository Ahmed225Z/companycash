/*
| The name beside the figure, on a phone.
|
| Below 768px a table is a list of cards — one per row, one line per cell —
| and a line that reads "٣٤٠٠ ر.س" with nothing in front of it has lost the
| only thing the header row was carrying. So each cell is told the name of
| the column it sits under, and the stylesheet prints it: `data-label` here,
| `content: attr(data-label)` there (P10.3).
|
| It is copied rather than written twice. A column's name is already in the
| markup once, in its <th>, and the server has already translated it; any
| second copy in the cells would be a second thing to keep in step — and
| the first time somebody renamed a column, the cards would be lying.
|
| Headers whose text is for screen readers alone — the actions column — name
| nothing: there is no label to print, and the buttons under it say what
| they do.
|
| Nothing here is required for a card to be readable: the figures, the
| category and the date are all still in it. This only puts the names back.
*/

/** The visible name of each column of this table, in order. */
function names(table) {
    return [...table.querySelectorAll(':scope > thead > tr > th')].map((header) => {
        if (header.querySelector(':scope > .sr-only')) {
            return '';
        }

        return header.textContent.trim().replace(/\s+/g, ' ');
    });
}

/** Label every cell of every row with the column it belongs to. */
function label(table) {
    const columns = names(table);

    if (columns.length === 0) {
        return;
    }

    table.querySelectorAll(':scope > tbody > tr[data-row]').forEach((row) => {
        let column = 0;

        [...row.children].forEach((cell) => {
            // A cell that spans columns is under no single name, and the
            // cursor has to step over all of them to keep the rest in line.
            const span = Number.parseInt(cell.getAttribute('colspan') ?? '1', 10) || 1;
            const name = span === 1 ? columns[column] : '';

            if (name) {
                cell.setAttribute('data-label', name);
            } else {
                cell.removeAttribute('data-label');
            }

            // A column that this row has nothing in is a line that would
            // be a name and a blank. In the table it still has to hold the
            // column open; in a card there is no column to hold.
            if (cell.textContent.trim() === '' && cell.children.length === 0) {
                cell.setAttribute('data-empty', '');
            } else {
                cell.removeAttribute('data-empty');
            }

            column += span;
        });
    });
}

/** Label the cards of every table in here that has any. */
export function labels(root = document) {
    const scope = root instanceof Element || root instanceof Document ? root : document;

    scope.querySelectorAll('[data-table-cards] > table').forEach(label);

    // A morph can hand back the table itself rather than a wrapper around it.
    if (scope instanceof Element && scope.matches('[data-table-cards] > table')) {
        label(scope);
    }
}

/*
| The same three moments as the rest of this folder: a page that arrived
| without a reload, a fragment Livewire morphed — which is every filter,
| sort and page of a table — and the first load.
*/
document.addEventListener('livewire:navigated', () => labels());

document.addEventListener('livewire:init', () => {
    window.Livewire?.hook('morphed', (payload) => labels(payload?.el ?? document));
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => labels());
} else {
    labels();
}
