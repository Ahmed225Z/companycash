/*
| Appearance — light, dark, or whatever the operating system is doing.
|
| The class is already on <html> before this file loads (the inline script in
| the head does that, so nothing flashes). This module owns everything after
| the first paint: the switch itself, keeping `system` in step when the OS
| changes under us, and telling the rest of the page about it.
|
| Anything that cannot be styled by CSS alone — charts, mostly — listens for
| `theme:changed` on the document and repaints itself from event.detail.
| That is the only contract; no component reads localStorage itself.
*/

const STORAGE_KEY = 'theme';
const CHOICES = ['light', 'dark', 'system'];

const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)');

/** The preference as it stands: 'light', 'dark' or 'system'. */
export function preference() {
    const current = document.documentElement.dataset.themePreference;

    return CHOICES.includes(current) ? current : 'system';
}

/** What that preference actually means right now: 'light' or 'dark'. */
export function resolved(choice = preference()) {
    if (choice === 'system') {
        return systemPrefersDark.matches ? 'dark' : 'light';
    }

    return choice;
}

function paint(choice) {
    const mode = resolved(choice);

    document.documentElement.classList.toggle('dark', mode === 'dark');
    document.documentElement.dataset.themePreference = choice;

    // The head script writes this inline, so it has to be kept in step here
    // rather than left to the stylesheet, which an inline style outranks.
    document.documentElement.style.colorScheme = mode;

    document.dispatchEvent(new CustomEvent('theme:changed', {
        detail: { preference: choice, resolved: mode },
    }));

    return mode;
}

function remember(choice) {
    try {
        localStorage.setItem(STORAGE_KEY, choice);
    } catch (error) {
        // Storage can be blocked; the account still gets the preference below.
    }

    const endpoint = document.querySelector('meta[name="theme-endpoint"]')?.content;
    const token = document.querySelector('meta[name="csrf-token"]')?.content;

    // Absent on the sign-in screen — there is no account to save it against yet.
    if (!endpoint || !token) {
        return;
    }

    fetch(endpoint, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ theme: choice }),
    }).catch(() => {
        // The choice is already applied and stored locally; a failed save is
        // not worth interrupting anyone over.
    });
}

/** Switch to a preference, apply it, and remember it in both places. */
export function set(choice) {
    if (!CHOICES.includes(choice)) {
        return;
    }

    paint(choice);
    remember(choice);
}

// While on `system`, follow the operating system as it changes.
systemPrefersDark.addEventListener('change', () => {
    if (preference() === 'system') {
        paint('system');
    }
});

window.theme = { set, preference, resolved, CHOICES };

/*
| The switcher is plain markup: any button carrying data-theme-choice picks
| that preference, and every one of them shows whether it is the live choice
| through aria-pressed — which is also what styles it.
*/
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-theme-choice]');

    if (button) {
        set(button.dataset.themeChoice);
    }
});

document.addEventListener('theme:changed', (event) => {
    document.querySelectorAll('[data-theme-choice]').forEach((button) => {
        button.setAttribute(
            'aria-pressed',
            button.dataset.themeChoice === event.detail.preference ? 'true' : 'false',
        );
    });
});

// Let the switcher light up its current option as soon as the page is there.
function announce() {
    document.dispatchEvent(new CustomEvent('theme:changed', {
        detail: { preference: preference(), resolved: resolved() },
    }));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', announce);
} else {
    announce();
}
