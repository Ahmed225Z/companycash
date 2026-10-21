{{--
    The ARIA tab pattern. The list is built here from one array so the tabs
    and their panels cannot fall out of step; tabs.js adds the arrow-key
    movement, which follows the reading direction.

    `name` is what ties a panel to its tab, which is why it is required
    rather than generated — a panel has to be able to name its own group.
--}}
@props([
    'name',
    'tabs' => [],
    'active' => null,
])

@php
    $active ??= array_key_first($tabs);
@endphp

<div {{ $attributes->class('space-y-4') }} data-tabs="{{ $name }}">
    <div role="tablist"
         aria-label="{{ $name }}"
         class="inline-flex items-center gap-1 rounded-pill border border-line bg-surface-sunken p-1">
        @foreach ($tabs as $key => $label)
            <button type="button"
                    role="tab"
                    id="tab-{{ $name }}-{{ $key }}"
                    data-tab="{{ $key }}"
                    aria-controls="tabpanel-{{ $name }}-{{ $key }}"
                    aria-selected="{{ $key === $active ? 'true' : 'false' }}"
                    tabindex="{{ $key === $active ? '0' : '-1' }}"
                    class="rounded-pill px-3 py-1.5 text-caption font-medium text-ink-muted transition hover:text-ink aria-selected:bg-surface-raised aria-selected:text-brand-ink aria-selected:shadow-xs">
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{ $slot }}
</div>
