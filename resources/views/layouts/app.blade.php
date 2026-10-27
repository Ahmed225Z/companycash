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
            <div class="flex min-w-0 items-center gap-6">
                <a href="{{ route('dashboard') }}" class="font-semibold tracking-tight">
                    {{ __('common.app_name') }}
                </a>

                {{--
                    Enough navigation to reach the screens that exist. The
                    collapsible sidebar the design system calls for is its
                    own piece of work; this is not it.
                --}}
                <nav class="flex items-center gap-1" aria-label="{{ __('common.navigation') }}">
                    @foreach ([
                        'dashboard' => ['common.dashboard', 'layout-dashboard'],
                        'categories.index' => ['common.categories', 'folder-tree'],
                        'expenses.index' => ['common.expenses', 'receipt'],
                        'limits.index' => ['common.limits', 'alert-triangle'],
                        'trash.index' => ['common.trash', 'trash-2'],
                    ] as $name => [$label, $icon])
                        @php $current = request()->routeIs($name) @endphp

                        <a href="{{ route($name) }}"
                           @if ($current) aria-current="page" @endif
                           @class([
                               'inline-flex items-center gap-2 rounded-control px-3 py-1.5 text-caption font-medium transition',
                               'bg-surface-sunken text-ink' => $current,
                               'text-ink-muted hover:bg-surface-sunken hover:text-ink' => ! $current,
                           ])>
                            <x-ui.icon :name="$icon" :size="16" />
                            {{ __($label) }}
                        </a>
                    @endforeach
                </nav>
            </div>

            <div class="flex items-center gap-3">
                {{-- How many categories are over their limit, on every
                     screen rather than only the ones with a banner. --}}
                <livewire:limits.bell />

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

    {{-- Where a screen's confirmations land. Without it a save is silent. --}}
    <x-ui.toast />
</body>
</html>
