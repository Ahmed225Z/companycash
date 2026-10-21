{{--
    A hint on hover — and on focus, so it is reachable from the keyboard
    too. No JavaScript: the bubble is a sibling shown by :hover and
    :focus-within on the wrapper, and aria-describedby is what actually
    carries the text to a screen reader.
--}}
@props([
    'text',
    'placement' => 'top',
])

@php
    $id = 'tooltip-'.\Illuminate\Support\Str::random(6);

    $placements = [
        'top' => 'bottom-full start-1/2 -translate-x-1/2 rtl:translate-x-1/2 mb-2',
        'bottom' => 'top-full start-1/2 -translate-x-1/2 rtl:translate-x-1/2 mt-2',
        'start' => 'end-full top-1/2 -translate-y-1/2 me-2',
        'end' => 'start-full top-1/2 -translate-y-1/2 ms-2',
    ];
@endphp

<span {{ $attributes->class('group relative inline-flex') }}>
    <span aria-describedby="{{ $id }}" class="inline-flex">{{ $slot }}</span>

    <span id="{{ $id }}"
          role="tooltip"
          class="pointer-events-none absolute z-40 w-max max-w-xs rounded-control bg-surface-raised px-2.5 py-1.5 text-caption text-ink opacity-0 shadow-lg ring-1 ring-line transition group-focus-within:opacity-100 group-hover:opacity-100 {{ $placements[$placement] ?? $placements['top'] }}">
        {{ $text }}
    </span>
</span>
