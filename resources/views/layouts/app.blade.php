<!DOCTYPE html>
{{--
    `data-numerals` is here for the same reason `dir` is: it is a decision
    the server has already made (Format::usesArabicNumerals()), and the
    scripts that write figures of their own — the charts' axis ticks — have
    no other way to read it. Everything else gets its digits from PHP.
--}}
<html lang="{{ \App\Support\Locale::tag() }}"
      dir="{{ \App\Support\Locale::direction() }}"
      data-numerals="{{ \App\Support\Format::usesArabicNumerals() ? 'arabic' : 'latin' }}"
      class="lang-{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-endpoint" content="{{ route('theme.update') }}">
    <title>@yield('title', __('common.app_name')) — {{ __('common.app_name') }}</title>

    @include('partials.fonts')

    @include('partials.theme-script')

    @include('partials.shell-script')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    {{--
        The shell: a pinned sidebar, and beside it a column that carries the
        topbar and the screen. The column's inset follows the sidebar's width
        from the stylesheet — see .shell-body — so collapsing the sidebar is
        one attribute on <html> and nothing here has to know about it.
    --}}
    @include('partials.sidebar')

    <div class="shell-body flex min-h-screen flex-col">
        @include('partials.topbar')

        {{--
            The screen arrives rather than appearing. One name, and the
            motion layer owns everything else about it — see P9.2 and
            D-063. It is on <main> because this is the element a new
            screen replaces: every page gets the entrance without saying
            so, and the chrome around it stays put while the page changes.
        --}}
        <main data-motion="page" class="shell-stage mx-auto max-w-app flex-1 px-gutter py-section">
            @yield('content')
        </main>
    </div>

    {{-- ⌘K, over the same list of destinations the sidebar draws. --}}
    <x-ui.command-palette :commands="\App\Support\Navigation::commands()" />

    {{-- Where a screen's confirmations land. Without it a save is silent. --}}
    <x-ui.toast />
</body>
</html>
