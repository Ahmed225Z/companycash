/*
| When it is reached.
|
| A figure that counts up to itself and a chart that draws itself are both
| motions somebody has to be looking at: played on markup nobody has
| scrolled to yet, they happen to an empty room and the reader arrives to
| find a finished number and a finished chart. So both of them ask here
| first, and this file answers once — now, if the thing is already on
| screen, or the moment it comes up.
|
| It is the plainest half of what `reveal.js` does for the entrance, and
| it is deliberately not the other half. A reveal has to hide a section to
| be able to play it in, which is a promise to put it back; this makes no
| such promise, because it takes nothing away. The worst a caller gets
| from here is to never be called at all, and for both callers that is a
| figure and a chart sitting there already correct. That is also why the
| two are not one file: the entrance carries the hold, the grouping and
| the stagger that go with having hidden something, and none of that
| belongs in the question "has anybody seen this yet".
|
| The question is asked three ways, for the same reason it is in the
| entrance (D-063): an observer reports an element *crossing* into view,
| and a jump down the page can carry one from below the fold to above the
| viewport between two sampled frames without ever crossing anything. So
| whatever is still waiting is asked again on every report, and again when
| a gesture settles.
*/

/** What each waiting element wants done once it has been reached. */
const waiting = new Map();

const observer = 'IntersectionObserver' in window ? new IntersectionObserver(crossed) : null;

/**
 * Whether this element has come as far as the bottom of the viewport —
 * which is true of everything the reader has already scrolled past, and
 * is what keeps a jumped-over element from waiting for ever.
 *
 * Something with no height counts as reached, because there is no place
 * on the page to scroll it to: a chart inside a closed dialog has nothing
 * to wait for, and waiting would leave it a skeleton for the whole visit.
 */
export function reached(element) {
    const box = element.getBoundingClientRect();

    return box.height === 0 || box.top < window.innerHeight;
}

function fire(elements) {
    elements.forEach((element) => {
        const action = waiting.get(element);

        waiting.delete(element);
        observer?.unobserve(element);

        // Markup that has been morphed away in the meantime: it has no
        // box, so it reads as reached, and this is where it is dropped
        // rather than drawn into.
        if (element.isConnected) {
            action?.();
        }
    });
}

/** Everything still waiting that has, by now, come far enough. */
function sweep() {
    fire([...waiting.keys()].filter(reached));
}

function crossed(entries) {
    fire(entries.filter((entry) => entry.isIntersecting && waiting.has(entry.target)).map((entry) => entry.target));

    // Whatever the report was about, the page has moved: the elements a
    // jump skipped over are picked up here.
    sweep();
}

// The backstop, for the jump that brings nothing into view at all. Both
// are one question asked of a handful of elements — usually none — and
// never while the page is moving.
window.addEventListener('scrollend', sweep, { passive: true });
window.addEventListener('resize', sweep, { passive: true });

/**
 * Do this once the element has been reached, and once only.
 *
 * At once where it already has been, or where the browser has no observer
 * to watch the edge with — late is better than never, and never is a
 * skeleton that stays.
 */
export function whenReached(element, action) {
    if (! observer || reached(element)) {
        action();

        return;
    }

    waiting.set(element, action);
    observer.observe(element);
}
