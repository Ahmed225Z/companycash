{{--
    Four intents, three sizes, one shape.

    `loading` is not only a spinner: it disables the control as well, because
    a button that is already working should not be pressable a second time.
    A link cannot be disabled, so it gets aria-disabled and loses its
    pointer events instead.
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'trailingIcon' => null,
    'loading' => false,
    'disabled' => false,
    'block' => false,
])

@php
    $variants = [
        'primary' => 'bg-primary text-primary-ink shadow-glow hover:brightness-110 active:brightness-95',
        'secondary' => 'border border-line-strong bg-surface-sunken text-ink hover:bg-surface-sunken hover:shadow-glow',
        'ghost' => 'text-ink-muted hover:bg-surface-sunken hover:text-ink',
        'danger' => 'bg-danger text-ink-inverted hover:brightness-110 active:brightness-95',
    ];

    /*
    | How a button answers being touched (P9.4): 2px up under the pointer,
    | and back down and slightly in when it is pressed.
    |
    | Two properties, both the compositor's, and not one number — the
    | `transition` in the base class below is timed by the tokens like
    | every other transition in the markup, which is what makes a press
    | here last exactly as long as a press anywhere else.
    |
    | The lift is on every variant. The glow is not, because it is already
    | the primary button's resting state — what a pointer adds there is
    | the lift and the brightness — and the quiet one borrows it above
    | while it is being pointed at. A button that cannot be pressed does
    | not move at all: it loses its pointer events with `$inert` below, so
    | neither state is ever reached.
    */
    $pressable = 'hover:-translate-y-0.5 active:translate-y-0 active:scale-[0.97]';

    $sizes = [
        'sm' => 'h-8 gap-1.5 px-3 text-caption',
        'md' => 'h-10 gap-2 px-4 text-body',
        'lg' => 'h-12 gap-2 px-5 text-h4',
    ];

    $iconSizes = ['sm' => 14, 'md' => 16, 'lg' => 18];

    $inert = $disabled || $loading;

    $classes = collect([
        'inline-flex select-none items-center justify-center rounded-pill font-medium transition',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
        $inert ? '' : $pressable,
        $block ? 'w-full' : '',
        $inert ? 'pointer-events-none opacity-50' : '',
    ])->filter()->implode(' ');
@endphp

@if ($href && ! $inert)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" :size="$iconSizes[$size] ?? 16" />
        @endif

        {{ $slot }}

        @if ($trailingIcon)
            <x-ui.icon :name="$trailingIcon" :size="$iconSizes[$size] ?? 16" class="rtl:rotate-180" />
        @endif
    </a>
@else
    <{{ $href ? 'a' : 'button' }}
        @if ($href) href="{{ $href }}" aria-disabled="true" @else type="{{ $type }}" @disabled($inert) @endif
        @if ($loading) aria-busy="true" @endif
        {{ $attributes->class($classes) }}>
        @if ($loading)
            <x-ui.icon name="loader-circle" :size="$iconSizes[$size] ?? 16" class="animate-spin" />
        @elseif ($icon)
            <x-ui.icon :name="$icon" :size="$iconSizes[$size] ?? 16" />
        @endif

        {{ $slot }}

        @if ($trailingIcon && ! $loading)
            <x-ui.icon :name="$trailingIcon" :size="$iconSizes[$size] ?? 16" class="rtl:rotate-180" />
        @endif
    </{{ $href ? 'a' : 'button' }}>
@endif
