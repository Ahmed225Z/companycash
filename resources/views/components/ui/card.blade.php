{{--
    The surface everything else sits on. A title or an actions slot turns on
    the header rule; without them the card is just a padded surface.
--}}
@props([
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'padding' => true,
    'sheen' => false,
])

@php
    $hasHeader = filled($title) || filled($subtitle) || isset($actions);
@endphp

<div {{ $attributes->class([
    'rounded-card border border-line bg-surface shadow-sm',
    'bg-kpi-sheen' => $sheen,
]) }}>
    @if ($hasHeader)
        <div class="flex items-start justify-between gap-4 border-b border-line px-card py-4">
            <div class="flex items-start gap-3">
                @if ($icon)
                    <span class="mt-0.5 flex size-9 items-center justify-center rounded-control bg-brand-soft text-brand-ink">
                        <x-ui.icon :name="$icon" :size="18" />
                    </span>
                @endif

                <div>
                    @if (filled($title))
                        <h2 class="text-h4">{{ $title }}</h2>
                    @endif

                    @if (filled($subtitle))
                        <p class="mt-1 text-caption text-ink-subtle">{{ $subtitle }}</p>
                    @endif
                </div>
            </div>

            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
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
