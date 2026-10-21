{{--
    One row of the category tree, up to three levels deep.

    A branch is a <details>: the browser already knows how to open and close
    it from the keyboard, and it stays open across a re-render without any
    state of ours. A leaf is a plain row that keeps the same indentation, so
    names stay in one column whether or not they have children.

    The indent is padding on the inline start, so the tree grows to the
    right in Arabic and to the left in English without a second rule.
--}}
@props([
    'label',
    'depth' => 0,
    'open' => false,
    'icon' => null,
    'href' => null,
    'branch' => false,
])

@php
    $indent = 'padding-inline-start: '.(0.5 + (int) $depth * 1.25).'rem';

    $row = 'flex items-center gap-2 rounded-control py-2 pe-2 transition hover:bg-surface-sunken';
@endphp

@if ($branch)
    <details @if ($open) open @endif {{ $attributes->class('group/tree') }}>
        <summary class="{{ $row }} cursor-pointer list-none [&::-webkit-details-marker]:hidden" style="{{ $indent }}">
            <x-ui.icon name="chevron-right" :size="14"
                       class="shrink-0 text-ink-subtle transition-transform rtl:-scale-x-100 group-open/tree:rotate-90" />

            @if ($icon)
                <x-ui.icon :name="$icon" :size="16" class="text-ink-subtle" />
            @endif

            <span class="min-w-0 flex-1 truncate text-body">{{ $label }}</span>

            @isset($meta)
                <span class="shrink-0 text-caption text-ink-subtle" data-numeric>{{ $meta }}</span>
            @endisset

            @isset($actions)
                <span class="shrink-0">{{ $actions }}</span>
            @endisset
        </summary>

        <div>{{ $slot }}</div>
    </details>
@else
    <div {{ $attributes->class($row) }} style="{{ $indent }}">
        {{-- Keeps leaves aligned with the names of their siblings. --}}
        <span class="size-3.5 shrink-0" aria-hidden="true"></span>

        @if ($icon)
            <x-ui.icon :name="$icon" :size="16" class="text-ink-subtle" />
        @endif

        @if ($href)
            <a href="{{ $href }}" class="min-w-0 flex-1 truncate text-body hover:underline">{{ $label }}</a>
        @else
            <span class="min-w-0 flex-1 truncate text-body">{{ $label }}</span>
        @endif

        @isset($meta)
            <span class="shrink-0 text-caption text-ink-subtle" data-numeric>{{ $meta }}</span>
        @endisset

        @isset($actions)
            <span class="shrink-0">{{ $actions }}</span>
        @endisset
    </div>
@endif
