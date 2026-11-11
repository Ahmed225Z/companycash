<!DOCTYPE html>
<html lang="{{ \App\Support\Locale::tag() }}"
      dir="{{ \App\Support\Locale::direction() }}"
      class="lang-{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', __('common.app_name')) — {{ __('common.app_name') }}</title>

    @include('partials.fonts')

    @include('partials.theme-script')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    {{-- The same entrance the product's screens get: the first thing
         anybody sees of this interface should be it behaving like one. --}}
    <main data-motion="page" class="flex min-h-screen items-center justify-center bg-grid-dots p-4">
        @yield('content')
    </main>
</body>
</html>
