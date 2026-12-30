{{--
    The bar across the top of every screen: the way into the sidebar on a
    phone, the search that answers ⌘K, whatever the screen itself wants to
    put up there (the dashboard puts its period filter), and then the four
    controls that belong to the person rather than to the page.

    The only glass in the shell that blurs, because it is the only one
    with the page's own text passing underneath it (D-094).
--}}
<header class="shell-topbar surface-rail sticky z-20">
    <div class="flex min-h-topbar flex-wrap items-center gap-x-3 gap-y-2 px-3 max-lg:py-2 sm:px-5 lg:flex-nowrap">
        <button type="button"
                data-sidebar-drawer-toggle
                aria-controls="sidebar"
                aria-expanded="false"
                aria-label="{{ __('common.toggle_sidebar') }}"
                class="inline-flex size-10 shrink-0 items-center justify-center rounded-control text-ink-muted transition hover:bg-surface-sunken hover:text-ink md:hidden">
            <x-ui.icon name="menu" :size="20" />
        </button>

        {{-- What this screen hangs in the bar. The dashboard's period
             filter lives here, and nothing else does yet; every other
             screen says where it is instead. Below 1024px the filter takes
             a line of its own: beside the four controls it had the width
             of half a chip. --}}
        <div @class([
            'min-w-0 flex-1',
            'max-lg:order-last max-lg:basis-full' => View::hasSection('topbar'),
        ])>
            @hasSection('topbar')
                @yield('topbar')
            @else
                @include('partials.trail')
            @endif
        </div>

        {{-- The palette itself is one per page, at the end of the layout.
             This is the handle people actually look for. --}}
        <button type="button"
                data-dialog-open="command-palette"
                class="inline-flex h-10 items-center gap-2 shrink-0 rounded-pill max-lg:ms-auto border border-line bg-surface-sunken px-3 text-ink-muted transition hover:text-ink">
            <x-ui.icon name="search" :size="16" />

            <span class="hidden text-caption sm:inline lg:min-w-20 lg:text-start xl:max-2xl:hidden">{{ __('common.search_everything') }}</span>

            <kbd class="hidden rounded-control border border-line px-1.5 py-0.5 text-caption lg:inline">
                {{ __('common.key_command') }}
            </kbd>
        </button>

        <span aria-hidden="true" class="hidden h-10 border-s border-line-strong md:block"></span>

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
                        <x-ui.avatar :name="auth()->user()->name" class="order-last" />

                        <span class="hidden text-caption font-medium 2xl:inline">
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
