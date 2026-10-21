{{--
    A small, quiet label. Every variant is a soft fill with its own readable
    ink, so a badge never has to carry a border to stay legible in the dark.
--}}
@props([
    'variant' => 'neutral',
    'size' => 'md',
    'icon' => null,
    'dot' => false,
])

@php
    $variants = [
        'neutral' => 'bg-surface-sunken text-ink-muted',
        'brand' => 'bg-brand-soft text-brand-ink',
        'success' => 'bg-success-soft text-success-ink',
        'warning' => 'bg-warning-soft text-warning-ink',
        'danger' => 'bg-danger-soft text-danger-ink',
        'info' => 'bg-info-soft text-info-ink',
    ];

    $sizes = [
        'sm' => 'h-5 gap-1 px-2 text-[0.6875rem]',
        'md' => 'h-6 gap-1.5 px-2.5 text-caption',
    ];

    $dots = [
        'neutral' => 'bg-ink-subtle',
        'brand' => 'bg-brand-500',
        'success' => 'bg-success',
        'warning' => 'bg-warning',
        'danger' => 'bg-danger',
        'info' => 'bg-info',
    ];
@endphp

<span {{ $attributes->class([
    'inline-flex items-center rounded-pill font-medium whitespace-nowrap',
    $variants[$variant] ?? $variants['neutral'],
    $sizes[$size] ?? $sizes['md'],
]) }}>
    @if ($dot)
        <span class="size-1.5 rounded-pill {{ $dots[$variant] ?? $dots['neutral'] }}"></span>
    @elseif ($icon)
        <x-ui.icon :name="$icon" :size="12" />
    @endif

    {{ $slot }}
</span>
