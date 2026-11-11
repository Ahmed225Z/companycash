{{--
    The map of the system, pinned to the side of every screen.

    The list is not written here: it comes from App\Support\Navigation, the
    same list the command palette searches, so the two can never disagree.
    Destinations whose screens are still to be built are drawn and disabled
    rather than hidden — what the system is going to be is part of what the
    sidebar tells you.
--}}
@php($items = \App\Support\Navigation::items())

{{-- Only ever under the drawer, and only on a narrow screen. The
     stylesheet decides when it is there; it is never a Tailwind `hidden`,
     because a utility would outrank the rule that brings it back. --}}
<div data-sidebar-backdrop aria-hidden="true" class="fixed inset-0 z-30 bg-black/50 backdrop-blur-sm"></div>

<aside id="sidebar"
       data-sidebar-panel
       class="shell-sidebar fixed inset-y-0 start-0 z-40 flex flex-col overflow-hidden border-e border-line bg-surface">
    <div class="flex h-topbar shrink-0 items-center gap-3 border-b border-line px-4">
        {{-- The company's own mark where one has been uploaded, and the
             square the system draws itself where none has (D-068). The
             name beside it is the product's, not the company's: this is
             the corner that says what you are looking at. --}}
        @php($logo = \App\Support\CompanyMark::url())

        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
            @if ($logo !== null)
                <span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-control bg-surface-sunken">
                    <img src="{{ $logo }}"
                         alt="{{ \App\Support\CompanyMark::name() }}"
                         class="size-full object-contain">
                </span>
            @else
                <span class="flex size-9 shrink-0 items-center justify-center rounded-control bg-brand-gradient text-white">
                    <x-ui.icon name="wallet" :size="18" />
                </span>
            @endif

            <span class="shell-label min-w-0 truncate font-semibold tracking-tight">
                {{ __('common.app_name') }}
            </span>
        </a>
    </div>

    <nav class="flex-1 overflow-y-auto p-3" aria-label="{{ __('common.navigation') }}">
        <ul class="flex flex-col gap-1">
            @foreach ($items as $item)
                <li>
                    @if ($item['available'])
                        <a href="{{ $item['url'] }}"
                           @if ($item['current']) aria-current="page" @endif
                           title="{{ $item['label'] }}"
                           @class([
                               'shell-nav-link flex items-center gap-3 rounded-control px-3 py-2.5 text-body font-medium transition',
                               'bg-brand-soft text-brand-ink' => $item['current'],
                               'text-ink-muted hover:bg-surface-sunken hover:text-ink' => ! $item['current'],
                           ])>
                            <x-ui.icon :name="$item['icon']" :size="18" class="shrink-0" />

                            <span class="shell-label min-w-0 truncate">{{ $item['label'] }}</span>
                        </a>
                    @else
                        <span aria-disabled="true"
                              title="{{ $item['label'] }} — {{ __('common.soon') }}"
                              class="shell-nav-link flex cursor-not-allowed items-center gap-3 rounded-control px-3 py-2.5 text-body font-medium text-ink-subtle opacity-60">
                            <x-ui.icon :name="$item['icon']" :size="18" class="shrink-0" />

                            <span class="shell-label min-w-0 truncate">{{ $item['label'] }}</span>

                            <span class="shell-label ms-auto shrink-0 text-caption">{{ __('common.soon') }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>

    {{-- Only where the width is actually a choice. On a phone the sidebar
         is a drawer, and the only width a drawer has is all of it; on a
         tablet it is icons because the screen has no 272px to spare
         (P10.3). The button appears at 1280px, with the preference it
         sets. --}}
    <div class="hidden shrink-0 border-t border-line p-3 xl:block">
        <button type="button"
                data-sidebar-toggle
                aria-controls="sidebar"
                aria-expanded="true"
                aria-label="{{ __('common.toggle_sidebar') }}"
                class="shell-nav-link flex w-full items-center gap-3 rounded-control px-3 py-2.5 text-body font-medium text-ink-muted transition hover:bg-surface-sunken hover:text-ink">
            <x-ui.icon name="panel-left-close" :size="18" class="shell-icon-open shrink-0 rtl:rotate-180" />

            <x-ui.icon name="panel-left-open" :size="18" class="shell-icon-closed shrink-0 rtl:rotate-180" />

            <span aria-hidden="true" class="shell-label min-w-0 truncate">
                {{ __('common.collapse_sidebar') }}
            </span>
        </button>
    </div>
</aside>
