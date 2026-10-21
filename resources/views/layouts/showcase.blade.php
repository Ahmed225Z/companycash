{{--
    The shell for /ui-kit. It is deliberately not layouts.app: the kit is a
    development page with no account behind it, and it needs two controls
    the product does not have — the direction flip and the language flip —
    so every component can be checked the four ways it has to work.
--}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}"
      class="lang-{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'UI Kit') — {{ __('common.app_name') }}</title>

    @include('partials.fonts')

    @include('partials.theme-script')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <header class="sticky top-0 z-30 border-b border-line surface-glass">
        <div class="mx-auto flex h-topbar max-w-app items-center justify-between gap-4 px-gutter">
            <div class="flex items-baseline gap-3">
                <span class="text-h4">UI Kit</span>
                <span class="text-caption text-ink-subtle">{{ __('common.app_name') }}</span>
            </div>

            <div class="flex items-center gap-2">
                <button type="button"
                        data-flip-direction
                        class="inline-flex h-9 items-center gap-1.5 rounded-pill border border-line bg-surface px-3 text-caption font-medium text-ink-muted transition hover:text-ink">
                    <x-ui.icon name="arrow-down-up" :size="14" class="rotate-90" />
                    <span data-direction-label>RTL</span>
                </button>

                <x-theme-switcher />
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-app space-y-section px-gutter py-section">
        @yield('content')
    </main>

    <x-ui.toast />

    <x-ui.command-palette :commands="[
        ['label' => 'لوحة التحكم', 'icon' => 'layout-dashboard', 'url' => '/dashboard', 'group' => 'تنقّل', 'keywords' => 'dashboard home'],
        ['label' => 'المصروفات', 'icon' => 'receipt', 'url' => '#', 'group' => 'تنقّل', 'keywords' => 'expenses spending'],
        ['label' => 'البنود', 'icon' => 'folder-tree', 'url' => '#', 'group' => 'تنقّل', 'keywords' => 'categories tree'],
        ['label' => 'التقارير', 'icon' => 'chart-column', 'url' => '#', 'group' => 'تنقّل', 'keywords' => 'reports analytics'],
        ['label' => 'تصدير إلى Excel', 'icon' => 'file-spreadsheet', 'url' => '#', 'group' => 'إجراء', 'keywords' => 'export excel csv'],
        ['label' => 'مصروف جديد', 'icon' => 'plus', 'url' => '#', 'group' => 'إجراء', 'keywords' => 'new expense add'],
        ['label' => 'الإعدادات', 'icon' => 'settings', 'url' => '#', 'group' => 'تنقّل', 'keywords' => 'settings preferences'],
    ]" />

    <script>
        // Review affordance only: flips the page so every component can be
        // seen both ways without changing the application's locale.
        document.querySelector('[data-flip-direction]').addEventListener('click', () => {
            const root = document.documentElement;
            const rtl = root.getAttribute('dir') === 'rtl';

            root.setAttribute('dir', rtl ? 'ltr' : 'rtl');
            root.classList.toggle('lang-ar', !rtl);
            root.classList.toggle('lang-en', rtl);
            document.querySelector('[data-direction-label]').textContent = rtl ? 'LTR' : 'RTL';

            // Charts cannot pick this up from CSS; they move their value axis.
            document.dispatchEvent(new CustomEvent('direction:changed', {
                detail: { direction: root.getAttribute('dir') },
            }));
        });
    </script>
</body>
</html>
