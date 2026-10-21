{{--
    A menu that hangs off a button.

    It is a popover, which means the browser puts it in the top layer and
    closes it on Escape or on a click anywhere else. The top layer is the
    reason: a menu opened from inside a scrolling table would otherwise be
    cut off by that table's own overflow.

    The browser cannot position it against the trigger everywhere yet, so
    dropdown.js does that one job and sets aria-expanded as it opens.
--}}
@props([
    'label' => null,
    'icon' => null,
    'align' => 'end',
    'width' => 'w-56',
])

@php
    $id = 'dropdown-'.\Illuminate\Support\Str::random(8);
@endphp

<div {{ $attributes->class('inline-flex') }}>
    <button type="button"
            popovertarget="{{ $id }}"
            data-dropdown-trigger="{{ $id }}"
            aria-haspopup="true"
            aria-expanded="false"
            class="inline-flex h-10 items-center gap-2 rounded-control border border-line-strong bg-surface px-3 text-body text-ink transition hover:bg-surface-sunken">
        @isset($trigger)
            {{ $trigger }}
        @else
            @if ($icon)
                <x-ui.icon :name="$icon" :size="16" />
            @endif

            {{ $label }}

            <x-ui.icon name="chevron-down" :size="14" class="text-ink-subtle" />
        @endisset
    </button>

    <div id="{{ $id }}"
         popover
         data-dropdown
         data-align="{{ $align }}"
         role="menu"
         class="{{ $width }} m-0 rounded-card border border-line bg-surface-raised p-1 text-ink shadow-lg">
        {{ $slot }}
    </div>
</div>
