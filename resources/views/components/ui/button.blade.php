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
        'primary' => 'bg-brand-gradient text-white shadow-glow hover:brightness-110 active:brightness-95',
        'secondary' => 'border border-line-strong bg-surface text-ink hover:bg-surface-sunken',
        'ghost' => 'text-ink-muted hover:bg-surface-sunken hover:text-ink',
        'danger' => 'bg-danger text-white hover:brightness-110 active:brightness-95',
    ];

    $sizes = [
        'sm' => 'h-8 gap-1.5 px-3 text-caption',
        'md' => 'h-10 gap-2 px-4 text-body',
        'lg' => 'h-12 gap-2 px-5 text-h4',
    ];

    $iconSizes = ['sm' => 14, 'md' => 16, 'lg' => 18];

    $inert = $disabled || $loading;

    $classes = collect([
        'inline-flex select-none items-center justify-center rounded-control font-medium transition',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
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
