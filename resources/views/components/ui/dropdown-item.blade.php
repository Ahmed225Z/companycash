@props([
    'href' => null,
    'icon' => null,
    'variant' => 'default',
])

<{{ $href ? 'a' : 'button' }}
    @if ($href) href="{{ $href }}" @else type="button" @endif
    role="menuitem"
    {{ $attributes->class([
        'flex w-full items-center gap-2 rounded-control px-3 py-2 text-start text-body transition',
        'text-ink hover:bg-surface-sunken' => $variant === 'default',
        'text-danger-ink hover:bg-danger-soft' => $variant === 'danger',
    ]) }}>
    @if ($icon)
        <x-ui.icon :name="$icon" :size="16" />
    @endif

    {{ $slot }}
</{{ $href ? 'a' : 'button' }}>
