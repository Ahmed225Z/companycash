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
            {{-- Both of these are the company's money in the corner of
                 every screen: the bell counts categories over their
                 limit, and the tray hands over a file of figures. So
                 they belong to whoever reads the financial reports, and
                 to nobody else — a salesperson signed in would otherwise
                 carry the company's overspending around in their top bar
                 while being allowed none of the screens behind it
                 (D-073). --}}
            @can('reports.financial')
                <livewire:limits.bell />

                {{-- Shows itself only when an export is being built or is
                     waiting to be collected. --}}
                <livewire:exports.tray />
            @endcan

            {{-- The language and the appearance are a desktop bar's to
                 show. On a phone they are two segmented controls — 217px
                 of them — in a bar that has 375px for everything, so
                 below 768px they move into the account menu. Same
                 components, one copy of each (P10.3).

                 It has to be `max-md:hidden` and not `hidden md:flex`:
                 both components draw themselves `inline-flex`, Tailwind
                 orders plain utilities by name — and `inline-flex` comes
                 after `hidden` — so only a variant can outrank what the
                 component already says about itself. --}}
            <x-language-switcher class="max-md:hidden" />

            <x-theme-switcher class="max-md:hidden" />

            <x-ui.dropdown align="end" variant="ghost" size="md">
                <x-slot:trigger>
                    <span class="flex items-center gap-2">
                        <x-ui.avatar :name="auth()->user()->name" size="sm" />

                        <span class="hidden text-caption font-medium lg:inline">
                            {{ auth()->user()->name }}
                        </span>
                    </span>
                </x-slot:trigger>

                {{-- What the bar cannot hold on a phone. Each one keeps
                     its own name beside it, because a menu row has no
                     column heading to borrow one from. --}}
                <div class="flex flex-col gap-1 border-b border-line pb-1 md:hidden">
                    <div class="flex items-center justify-between gap-2 px-2 py-1">
                        <span class="text-caption text-ink-subtle">{{ __('common.language') }}</span>

                        <x-language-switcher />
                    </div>

                    <div class="flex items-center justify-between gap-2 px-2 py-1">
                        <span class="text-caption text-ink-subtle">{{ __('common.theme') }}</span>

                        <x-theme-switcher />
                    </div>
                </div>

                {{-- The person's own screen. Here as well as in the
                     sidebar because this menu is where somebody looks for
                     themselves, and it is the one destination that is not
                     about the company's money (D-073). --}}
                <x-ui.dropdown-item :href="route('account.index')" icon="user">
                    {{ __('common.account') }}
                </x-ui.dropdown-item>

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
