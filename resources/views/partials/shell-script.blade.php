{{--
    The sidebar's width, decided before the first paint.

    Same reasoning as the theme script next to it: a collapsed sidebar that
    arrives one frame late is a visible jump of thirteen rems across the
    whole page. The state is a browser preference, not an account setting —
    it follows the screen somebody is sitting at, not the person.

    Icons until somebody opens it: the bar is a rail (D-094), and the names
    are on the icons' titles and in the palette.
--}}
<script>
    (function () {
        var collapsed = true;

        try {
            collapsed = localStorage.getItem('sidebar') !== 'expanded';
        } catch (error) {
            // Storage can be blocked; the sidebar simply stays icons.
        }

        document.documentElement.dataset.sidebar = collapsed ? 'collapsed' : 'expanded';
    })();
</script>
