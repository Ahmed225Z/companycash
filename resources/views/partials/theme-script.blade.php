{{--
    Resolves the mode before the first paint so nothing flashes. The full
    light/dark/system switcher and its persistence land in P4.3; this only
    reads what is already stored and falls back to the operating system.
--}}
<script>
    (function () {
        try {
            var stored = localStorage.getItem('theme');
            var dark = stored === 'dark'
                || (stored !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        } catch (e) {
            // Storage can be blocked; the light theme is a safe default.
        }
    })();
</script>
