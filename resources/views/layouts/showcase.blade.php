{{--
    The shell for /ui-kit. It is deliberately not layouts.app: the kit is a
    development page with no account behind it, and it needs three controls
    the product does not have — the theme, the language and a direction
    flip — because a component has to be checked all four ways.

    Language and direction are separate on purpose. The language link sets
    the real locale, which brings the direction and the typeface with it;
    the flip then forces the other direction on top, so a layout can be
    stress-tested with English in RTL and Arabic in LTR, which is where
    mirroring bugs actually show up.
--}}
@php
    $locale = app()->getLocale();
    $rtl = $locale === 'ar';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}"
      dir="{{ $rtl ? 'rtl' : 'ltr' }}"
      class="lang-{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('ui_kit.title') }} — {{ __('common.app_name') }}</title>

    @include('partials.fonts')

    @include('partials.theme-script')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <header class="sticky top-0 z-30 border-b border-line surface-glass">
        <div class="mx-auto flex h-topbar max-w-app items-center justify-between gap-4 px-gutter">
            <div class="flex min-w-0 items-baseline gap-3">
                <span class="text-h4">{{ __('ui_kit.title') }}</span>
                <span class="hidden truncate text-caption text-ink-subtle sm:block">{{ __('ui_kit.subtitle') }}</span>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <div class="inline-flex items-center gap-0.5 rounded-pill border border-line bg-surface-sunken p-0.5"
                     role="group"
                     aria-label="{{ __('ui_kit.language') }}">
                    @foreach (['ar' => __('common.language_ar'), 'en' => __('common.language_en')] as $code => $label)
                        <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}"
                           @class([
                               'rounded-pill px-2.5 py-1 text-caption font-medium transition',
                               'bg-surface-raised text-brand-ink shadow-xs' => $locale === $code,
                               'text-ink-subtle hover:text-ink' => $locale !== $code,
                           ])
                           @if ($locale === $code) aria-current="true" @endif>
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                <button type="button"
                        data-flip-direction
                        class="inline-flex h-9 items-center gap-1.5 rounded-pill border border-line bg-surface px-3 text-caption font-medium text-ink-muted transition hover:text-ink"
                        aria-label="{{ __('ui_kit.direction') }}">
                    <x-ui.icon name="arrow-down-up" :size="14" class="rotate-90" />
                    <span data-direction-label>{{ $rtl ? 'RTL' : 'LTR' }}</span>
                </button>

                <x-theme-switcher />
            </div>
        </div>
    </header>

    <div class="mx-auto flex max-w-app gap-8 px-gutter py-section">
        <nav class="sticky top-[calc(var(--spacing-topbar)+1.5rem)] hidden h-fit w-56 shrink-0 xl:block"
             aria-label="{{ __('ui_kit.contents') }}">
            <p class="px-3 pb-2 text-caption font-medium text-ink-subtle">{{ __('ui_kit.contents') }}</p>

            <ol class="space-y-0.5">
                @foreach (__('ui_kit.sections') as $anchor => $label)
                    <li>
                        <a href="#{{ $anchor }}"
                           class="block rounded-control px-3 py-1.5 text-caption text-ink-muted transition hover:bg-surface-sunken hover:text-ink">
                            {{ $label }}
                        </a>
                    </li>
                @endforeach
            </ol>
        </nav>

        <main class="min-w-0 flex-1 space-y-section">
            @yield('content')
        </main>
    </div>

    <x-ui.toast />

    <x-ui.command-palette :commands="[
        ['label' => __('common.dashboard'), 'icon' => 'layout-dashboard', 'url' => '/dashboard', 'keywords' => 'dashboard home لوحة'],
        ['label' => __('common.expenses'), 'icon' => 'receipt', 'url' => '#', 'keywords' => 'expenses spending'],
        ['label' => __('common.categories'), 'icon' => 'folder-tree', 'url' => '#', 'keywords' => 'categories tree'],
        ['label' => __('common.reports'), 'icon' => 'chart-column', 'url' => '#', 'keywords' => 'reports analytics'],
        ['label' => __('common.actions.export'), 'icon' => 'file-spreadsheet', 'url' => '#', 'keywords' => 'export excel csv'],
        ['label' => __('ui_kit.demo.empty_add'), 'icon' => 'plus', 'url' => '#', 'keywords' => 'new expense add'],
        ['label' => __('common.settings'), 'icon' => 'settings', 'url' => '#', 'keywords' => 'settings preferences'],
    ]" />

    <script>
        // Review affordance only: forces the other direction on top of the
        // language, which is how a mirroring bug gets caught.
        document.querySelector('[data-flip-direction]').addEventListener('click', () => {
            const root = document.documentElement;
            const rtl = root.getAttribute('dir') === 'rtl';

            root.setAttribute('dir', rtl ? 'ltr' : 'rtl');
            document.querySelector('[data-direction-label]').textContent = rtl ? 'LTR' : 'RTL';

            // Charts cannot pick this up from CSS; they move their value axis.
            document.dispatchEvent(new CustomEvent('direction:changed', {
                detail: { direction: root.getAttribute('dir') },
            }));
        });
    </script>
</body>
</html>
