{{--
    The ARIA tab pattern. The list is built here from one array so the tabs
    and their panels cannot fall out of step; tabs.js adds the arrow-key
    movement, which follows the reading direction.

    `name` is what ties a panel to its tab, which is why it is required
    rather than generated — a panel has to be able to name its own group.

    `wire` names a Livewire property instead, and changes who decides: the
    tab is set on the server and the panels are whatever came back with
    that render, which is what a tab holding its own query, its own page
    and its own selection needs. Both tabs stay in the keyboard's reach —
    the arrow keys move between them, Enter picks one — because a panel
    that has not been rendered yet cannot be shown by JavaScript.
--}}
@props([
    'name',
    'tabs' => [],
    'active' => null,
    'wire' => false,
])

@php
    $active ??= array_key_first($tabs);
@endphp

<div {{ $attributes->class('space-y-4') }}
     @if ($wire) data-tabs-nav="{{ $name }}" @else data-tabs="{{ $name }}" @endif>
    <div role="tablist"
         aria-label="{{ $name }}"
         class="relative inline-flex items-center gap-1 rounded-pill border border-line bg-surface-sunken p-1">
        {{-- The pill that slides to whichever tab is open (P9.4). It is
             placed by measurement rather than by markup: it starts at the
             start of the list, and tabs.js writes the width and the
             distance it has travelled from there — both read off a page
             the browser has already laid out in the reading direction.

             `wire:ignore` because those two numbers are the only state
             this element has, and a morph that re-renders the tabs would
             take them away mid-slide. Until they are written it is
             invisible and the open tab carries its own background. --}}
        <span data-tabs-indicator
              wire:ignore
              class="pointer-events-none absolute inset-y-1 start-0 rounded-pill bg-surface-raised shadow-xs"></span>

        @foreach ($tabs as $key => $label)
            <button type="button"
                    role="tab"
                    id="tab-{{ $name }}-{{ $key }}"
                    data-tab="{{ $key }}"
                    aria-controls="tabpanel-{{ $name }}-{{ $key }}"
                    aria-selected="{{ $key === $active ? 'true' : 'false' }}"
                    tabindex="{{ $key === $active ? '0' : '-1' }}"
                    @if ($wire) wire:click="$set('{{ $wire }}', '{{ $key }}')" @endif
                    class="relative z-10 rounded-pill px-3 py-1.5 text-caption font-medium text-ink-muted transition hover:text-ink aria-selected:text-brand-ink">
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{ $slot }}
</div>
