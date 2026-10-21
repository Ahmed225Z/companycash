{{--
    Runs before anything is painted, and deliberately stays inline: a
    separate file would be a second request and the page would flash white
    while it was in flight.

    Order of truth: what this browser last chose, then the preference saved
    on the account, then `system`. `system` is resolved here rather than
    left to a media query in CSS, so there is exactly one place that decides
    which mode is on and the switcher can override it without a reload.
--}}
@php($saved = \App\Support\Settings::get('default_theme', 'system'))

<script>
    (function () {
        var choices = ['light', 'dark', 'system'];
        var stored = null;

        try {
            stored = localStorage.getItem('theme');
        } catch (error) {
            // Storage can be blocked; the account's preference still applies.
        }

        var preference = choices.indexOf(stored) === -1 ? @json($saved) : stored;
        var dark = preference === 'dark'
            || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.dataset.themePreference = preference;

        // Tells the browser itself — its default canvas, its scrollbars and
        // its form controls — before the stylesheet has even arrived.
        document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
    })();
</script>
