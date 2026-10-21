{{--
    A hint on hover — and on focus, so it is reachable from the keyboard
    too. No JavaScript: the bubble is a sibling shown by :hover and
    :focus-within on the wrapper.

    The text appears twice on purpose. A screen reader reads the sr-only
    copy, which aria-describedby points at and which takes no space; the
    bubble is the drawn one and is hidden from assistive technology so the
    hint is not announced twice.

    That split is what lets the bubble be display:none until it is wanted.
    Laid out permanently — even at opacity 0 — a bubble placed on the
    inline edge of a card sits outside the page and gives the whole
    document a horizontal scrollbar.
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

    <span id="{{ $id }}" role="tooltip" class="sr-only">{{ $text }}</span>

    <span aria-hidden="true"
          class="pointer-events-none absolute z-40 hidden w-max max-w-xs rounded-control bg-surface-raised px-2.5 py-1.5 text-caption text-ink shadow-lg ring-1 ring-line group-focus-within:block group-hover:block {{ $placements[$placement] ?? $placements['top'] }}">
        {{ $text }}
    </span>
</span>
