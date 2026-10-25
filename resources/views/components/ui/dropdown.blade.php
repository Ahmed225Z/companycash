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
    'size' => 'md',
    'variant' => 'default',
])

@php
    $id = 'dropdown-'.\Illuminate\Support\Str::random(8);

    // A menu that lives in a table row cannot wear the same chrome as one
    // that stands on its own: the ghost has no border to line up with.
    $sizes = ['sm' => 'h-8 gap-1.5 px-2 text-caption', 'md' => 'h-10 gap-2 px-3 text-body'];

    $variants = [
        'default' => 'border border-line-strong bg-surface text-ink hover:bg-surface-sunken',
        'ghost' => 'text-ink-muted hover:bg-surface-sunken hover:text-ink',
    ];
@endphp

<div {{ $attributes->class('inline-flex') }}>
    <button type="button"
            popovertarget="{{ $id }}"
            data-dropdown-trigger="{{ $id }}"
            aria-haspopup="true"
            aria-expanded="false"
            @class([
                'inline-flex items-center rounded-control transition',
                $sizes[$size] ?? $sizes['md'],
                $variants[$variant] ?? $variants['default'],
            ])>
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
