{{--
    Pagination, drawn from the paginator itself rather than Laravel's stock
    views, which carry their own palette.

    The arrows are mirrored in RTL: "next" has to point the way the text
    runs, not always to the right. Laravel's own link labels are dropped in
    favour of icons for the same reason — the words come from our own
    language files.

    `wire` picks who answers a click. By default these are links, which is
    what a table rendered by a controller wants. Inside a Livewire
    component it is set and they become buttons calling the paginator
    methods on the component, so turning a page re-renders the table
    instead of reloading the screen around it.
--}}
@props([
    'paginator',
    'wire' => false,
])

@php
    $step = 'flex size-9 items-center justify-center rounded-control border border-line transition';
    $able = ' text-ink-muted hover:bg-surface-sunken hover:text-ink';
    $unable = ' pointer-events-none text-ink-subtle opacity-50';

    $previous = $paginator->currentPage() > 1;
    $next = $paginator->currentPage() < $paginator->lastPage();
@endphp

@if ($paginator->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3" aria-label="{{ __('common.pagination') }}"
         {{ $attributes }}>
        <p class="text-caption text-ink-subtle" data-numeric>
            {{ __('common.pagination_summary', [
                'first' => $paginator->firstItem() ?? 0,
                'last' => $paginator->lastItem() ?? 0,
                'total' => $paginator->total(),
            ]) }}
        </p>

        {{-- Ten page numbers are 400px of controls, which is wider than a
             phone: they wrap rather than push the page sideways (P10.3). --}}
        <div class="flex flex-wrap items-center gap-1">
            @if ($wire)
                <button type="button"
                        wire:click="previousPage"
                        @disabled(! $previous)
                        class="{{ $step.($previous ? $able : $unable) }}"
                        aria-label="{{ __('common.previous') }}">
                    <x-ui.icon name="chevron-left" :size="16" class="rtl:rotate-180" />
                </button>
            @else
                <a @if ($previous) href="{{ $paginator->previousPageUrl() }}" @endif
                   class="{{ $step.($previous ? $able : $unable) }}"
                   aria-label="{{ __('common.previous') }}"
                   @if (! $previous) aria-disabled="true" @endif>
                    <x-ui.icon name="chevron-left" :size="16" class="rtl:rotate-180" />
                </a>
            @endif

            @foreach ($paginator->linkCollection()->slice(1, -1) as $link)
                @php
                    $numbered = 'flex size-9 items-center justify-center rounded-control text-caption font-medium transition'
                        .($link['active']
                            ? ' bg-brand-gradient text-white shadow-glow'
                            : ' border border-line text-ink-muted hover:bg-surface-sunken hover:text-ink');
                @endphp

                @if (is_null($link['url']))
                    <span class="px-2 text-caption text-ink-subtle">{{ $link['label'] }}</span>
                @elseif ($wire)
                    <button type="button"
                            wire:click="gotoPage({{ (int) $link['label'] }})"
                            class="{{ $numbered }}"
                            @if ($link['active']) aria-current="page" @endif
                            data-numeric>
                        {{ $link['label'] }}
                    </button>
                @else
                    <a href="{{ $link['url'] }}"
                       class="{{ $numbered }}"
                       @if ($link['active']) aria-current="page" @endif
                       data-numeric>
                        {{ $link['label'] }}
                    </a>
                @endif
            @endforeach

            @if ($wire)
                <button type="button"
                        wire:click="nextPage"
                        @disabled(! $next)
                        class="{{ $step.($next ? $able : $unable) }}"
                        aria-label="{{ __('common.next') }}">
                    <x-ui.icon name="chevron-right" :size="16" class="rtl:rotate-180" />
                </button>
            @else
                <a @if ($next) href="{{ $paginator->nextPageUrl() }}" @endif
                   class="{{ $step.($next ? $able : $unable) }}"
                   aria-label="{{ __('common.next') }}"
                   @if (! $next) aria-disabled="true" @endif>
                    <x-ui.icon name="chevron-right" :size="16" class="rtl:rotate-180" />
                </a>
            @endif
        </div>
    </nav>
@endif
