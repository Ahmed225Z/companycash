{{--
    The surface everything else sits on: one sheet of glass, the same for
    every card on every screen (D-094). A title or an actions slot turns on
    the header; without them the card is just a padded surface.

    The icon stands at the far end of the title's line, so whatever
    controls the card has take a line of their own underneath it.
--}}
@props([
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'padding' => true,
])

@php
    $hasHeader = filled($title) || filled($subtitle) || isset($actions);
@endphp

<div {{ $attributes->class('surface-pane rounded-card') }}>
    @if ($hasHeader)
        {{-- It wraps because a card is not always as wide as a screen: at
             768px half the dashboard's widgets are half a column, and a
             title with a group of chips beside it has to go somewhere
             when the two of them no longer fit on one line (P10.3). --}}
        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3 px-card pt-card">
            <div @class(['flex min-w-0 items-start gap-3', 'w-full justify-between' => $icon])>
                <div class="min-w-0">
                    @if (filled($title))
                        <h2 class="text-h4">{{ $title }}</h2>
                    @endif

                    @if (filled($subtitle))
                        <p class="mt-1 text-caption text-ink-subtle">{{ $subtitle }}</p>
                    @endif
                </div>

                @if ($icon)
                    <span class="pane-knob">
                        <x-ui.icon :name="$icon" :size="16" />
                    </span>
                @endif
            </div>

            @isset($actions)
                <div class="flex min-w-0 max-w-full shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    <div @class(['p-card' => $padding])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-line px-card py-3 text-caption text-ink-muted">
            {{ $footer }}
        </div>
    @endisset
</div>
