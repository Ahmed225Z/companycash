<!DOCTYPE html>
<html lang="{{ \App\Support\Locale::tag() }}"
      dir="{{ \App\Support\Locale::direction() }}"
      class="lang-{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-endpoint" content="{{ route('theme.update') }}">
    <title>@yield('title', __('common.app_name')) — {{ __('common.app_name') }}</title>

    @include('partials.fonts')

    @include('partials.theme-script')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <header class="border-b border-line bg-surface">
        <div class="mx-auto flex h-topbar max-w-app items-center justify-between px-gutter">
            <a href="{{ route('dashboard') }}" class="font-semibold tracking-tight">
                {{ __('common.app_name') }}
            </a>

            <div class="flex items-center gap-3">
                <x-language-switcher />

                <x-theme-switcher />

                <span class="text-caption text-ink-subtle">{{ auth()->user()->name }}</span>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                            class="rounded-control px-3 py-1.5 text-sm font-medium text-ink-muted transition hover:bg-surface-sunken hover:text-ink">
                        {{ __('common.logout') }}
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-app px-gutter py-section">
        @yield('content')
    </main>
</body>
</html>
