{{--
    The sidebar's width, decided before the first paint.

    Same reasoning as the theme script next to it: a collapsed sidebar that
    arrives one frame late is a visible jump of thirteen rems across the
    whole page. The state is a browser preference, not an account setting —
    it follows the screen somebody is sitting at, not the person.
--}}
<script>
    (function () {
        var collapsed = false;

        try {
            collapsed = localStorage.getItem('sidebar') === 'collapsed';
        } catch (error) {
            // Storage can be blocked; the sidebar simply opens expanded.
        }

        document.documentElement.dataset.sidebar = collapsed ? 'collapsed' : 'expanded';
    })();
</script>
