{{--
    The bar across the top of every screen: the way into the sidebar on a
    phone, the search that answers ⌘K, whatever the screen itself wants to
    put up there (the dashboard puts its period filter), and then the four
    controls that belong to the person rather than to the page.

    Glass, and only here and in the drawers — that is the whole of the
    brand's licence for it.
--}}
<header class="surface-glass sticky top-0 z-20 border-b">
    <div class="flex h-topbar items-center gap-3 px-gutter">
        <button type="button"
                data-sidebar-drawer-toggle
                aria-controls="sidebar"
                aria-expanded="false"
                aria-label="{{ __('common.toggle_sidebar') }}"
                class="inline-flex size-10 shrink-0 items-center justify-center rounded-control text-ink-muted transition hover:bg-surface-sunken hover:text-ink md:hidden">
            <x-ui.icon name="menu" :size="20" />
        </button>

        {{-- The palette itself is one per page, at the end of the layout.
             This is the handle people actually look for. --}}
        <button type="button"
                data-dialog-open="command-palette"
                class="inline-flex h-10 items-center gap-2 rounded-control border border-line-strong bg-surface-sunken px-3 text-ink-subtle transition hover:text-ink">
            <x-ui.icon name="search" :size="16" />

            <span class="hidden text-caption sm:inline">{{ __('common.search_everything') }}</span>

            <kbd class="hidden rounded-control border border-line px-1.5 py-0.5 text-caption lg:inline">
                {{ __('common.key_command') }}
            </kbd>
        </button>

        {{-- What this screen hangs in the bar. The dashboard's period
             filter lives here, and nothing else does yet. --}}
        <div class="min-w-0 flex-1">
            @yield('topbar')
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <livewire:limits.bell />

            <x-language-switcher />

            <x-theme-switcher />

            <x-ui.dropdown align="end" variant="ghost" size="md">
                <x-slot:trigger>
                    <span class="flex items-center gap-2">
                        <x-ui.avatar :name="auth()->user()->name" size="sm" />

                        <span class="hidden text-caption font-medium lg:inline">
                            {{ auth()->user()->name }}
                        </span>
                    </span>
                </x-slot:trigger>

                {{-- Signing out is a POST, so it is a form rather than a
                     dropdown-item: that component writes its own type and
                     the first `type` in the markup is the one that counts. --}}
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <button type="submit"
                            role="menuitem"
                            class="flex w-full items-center gap-2 rounded-control px-3 py-2 text-start text-body text-danger-ink transition hover:bg-danger-soft">
                        <x-ui.icon name="log-out" :size="16" />

                        {{ __('common.logout') }}
                    </button>
                </form>
            </x-ui.dropdown>
        </div>
    </div>
</header>
