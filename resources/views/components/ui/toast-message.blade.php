{{--
    One message. Used twice: rendered directly for anything flashed from the
    server, and cloned out of the template by toast.js for anything raised
    in the browser.
--}}
@props([
    'variant' => 'info',
    'message' => '',
])

@php
    $variants = [
        'info' => ['tone' => 'text-info-ink', 'icon' => 'info'],
        'success' => ['tone' => 'text-success-ink', 'icon' => 'circle-check'],
        'warning' => ['tone' => 'text-warning-ink', 'icon' => 'alert-triangle'],
        'danger' => ['tone' => 'text-danger-ink', 'icon' => 'circle-x'],
    ];

    $tone = $variants[$variant] ?? $variants['info'];
@endphp

<div data-toast
     data-variant="{{ $variant }}"
     class="pointer-events-auto flex items-start gap-3 rounded-card border border-line bg-surface-raised p-3 shadow-lg">
    <span data-toast-icon class="{{ $tone['tone'] }} mt-0.5">
        <x-ui.icon :name="$tone['icon']" :size="18" />
    </span>

    <p data-toast-message class="min-w-0 flex-1 text-caption text-ink">{{ $message }}</p>

    <button type="button"
            data-toast-close
            class="-m-1 shrink-0 rounded-control p-1 text-ink-subtle transition hover:text-ink"
            aria-label="{{ __('common.dismiss') }}">
        <x-ui.icon name="x" :size="14" />
    </button>
</div>
