{{--
    A warning that stays. Unlike a toast, this one is part of the page: it
    is still there after a reload, because the thing it is warning about is
    still true.

    Dismissing it is deliberately only visual — nothing is remembered — so
    a limit that has been passed comes back the next time the page is read.
--}}
@props([
    'variant' => 'warning',
    'title' => null,
    'icon' => null,
    'dismissible' => false,
])

@php
    $variants = [
        'info' => ['surface' => 'bg-info-soft text-info-ink', 'icon' => 'info'],
        'success' => ['surface' => 'bg-success-soft text-success-ink', 'icon' => 'circle-check'],
        'warning' => ['surface' => 'bg-warning-soft text-warning-ink', 'icon' => 'alert-triangle'],
        'danger' => ['surface' => 'bg-danger-soft text-danger-ink', 'icon' => 'circle-alert'],
    ];

    $tone = $variants[$variant] ?? $variants['warning'];
@endphp

<div {{ $attributes->class(['flex items-start gap-3 rounded-card p-4', $tone['surface']]) }}
     role="{{ in_array($variant, ['danger', 'warning'], true) ? 'alert' : 'status' }}">
    <x-ui.icon :name="$icon ?? $tone['icon']" :size="18" class="mt-0.5" />

    <div class="min-w-0 flex-1">
        @if (filled($title))
            <p class="text-body font-semibold">{{ $title }}</p>
        @endif

        <div @class(['text-caption', 'mt-1' => filled($title)])>{{ $slot }}</div>

        @isset($actions)
            <div class="mt-3 flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    @if ($dismissible)
        <button type="button"
                data-dismiss-banner
                class="-m-1 shrink-0 rounded-control p-1 opacity-70 transition hover:opacity-100"
                aria-label="{{ __('common.dismiss') }}">
            <x-ui.icon name="x" :size="16" />
        </button>
    @endif
</div>
