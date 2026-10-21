{{--
    Pagination, drawn from the paginator itself rather than Laravel's stock
    views, which carry their own palette.

    The arrows are mirrored in RTL: "next" has to point the way the text
    runs, not always to the right. Laravel's own link labels are dropped in
    favour of icons for the same reason — the words come from our own
    language files.
--}}
@props(['paginator'])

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

        <div class="flex items-center gap-1">
            <a @if ($paginator->previousPageUrl()) href="{{ $paginator->previousPageUrl() }}" @endif
               @class([
                   'flex size-9 items-center justify-center rounded-control border border-line transition',
                   'text-ink-muted hover:bg-surface-sunken hover:text-ink' => $paginator->previousPageUrl(),
                   'pointer-events-none text-ink-subtle opacity-50' => ! $paginator->previousPageUrl(),
               ])
               aria-label="{{ __('common.previous') }}"
               @if (! $paginator->previousPageUrl()) aria-disabled="true" @endif>
                <x-ui.icon name="chevron-left" :size="16" class="rtl:rotate-180" />
            </a>

            @foreach ($paginator->linkCollection()->slice(1, -1) as $link)
                @if (is_null($link['url']))
                    <span class="px-2 text-caption text-ink-subtle">{{ $link['label'] }}</span>
                @else
                    <a href="{{ $link['url'] }}"
                       @class([
                           'flex size-9 items-center justify-center rounded-control text-caption font-medium transition',
                           'bg-brand-gradient text-white shadow-glow' => $link['active'],
                           'border border-line text-ink-muted hover:bg-surface-sunken hover:text-ink' => ! $link['active'],
                       ])
                       @if ($link['active']) aria-current="page" @endif
                       data-numeric>
                        {{ $link['label'] }}
                    </a>
                @endif
            @endforeach

            <a @if ($paginator->nextPageUrl()) href="{{ $paginator->nextPageUrl() }}" @endif
               @class([
                   'flex size-9 items-center justify-center rounded-control border border-line transition',
                   'text-ink-muted hover:bg-surface-sunken hover:text-ink' => $paginator->nextPageUrl(),
                   'pointer-events-none text-ink-subtle opacity-50' => ! $paginator->nextPageUrl(),
               ])
               aria-label="{{ __('common.next') }}"
               @if (! $paginator->nextPageUrl()) aria-disabled="true" @endif>
                <x-ui.icon name="chevron-right" :size="16" class="rtl:rotate-180" />
            </a>
        </div>
    </nav>
@endif
