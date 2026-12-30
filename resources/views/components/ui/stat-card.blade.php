{{--
    One figure, what it is, how it moved, and the shape of that movement.

    The direction of a change is not the same as whether it is good news:
    spending more is a rise and a problem at once. So the arrow follows the
    number and the colour follows `invert`, which the page sets because only
    the page knows what the figure means.

    The sparkline is drawn here from the series rather than handed to a
    charting library — it is a polyline, it carries no axes or tooltips, and
    it should cost nothing.

    Hand it a raw figure, not a formatted one: the card abbreviates it so
    the headline can be read at a glance and keeps the full figure a hover
    away. `money` says which formatter the figure wants.

    `featured` makes it the pine card: the one figure its group is about. It
    says which figure matters, never how the figure did.
--}}
@props([
    'label',
    'value',
    'change' => null,
    'changeLabel' => null,
    'icon' => null,
    'series' => [],
    'invert' => false,
    'money' => false,
    'compact' => true,
    'featured' => false,
])

@php
    use App\Support\Format;

    // A value that is not a number — a word, a figure already written out
    // somewhere else — is printed as it arrives.
    $numeric = is_numeric($value);
    $full = null;
    $headline = $value;

    if ($numeric) {
        $decimals = $money || (float) $value != floor((float) $value) ? 2 : 0;

        $full = $money ? Format::money($value) : Format::number($value, $decimals);

        $headline = $compact
            ? ($money ? Format::moneyCompact($value) : Format::compact($value, $decimals))
            : $full;
    }

    $abbreviated = $numeric && $headline !== $full;

    $rising = ! is_null($change) && $change > 0;
    $flat = ! is_null($change) && abs($change) < 0.005;

    $tone = match (true) {
        is_null($change), $flat => 'bg-surface-sunken text-ink-subtle',
        $rising xor $invert => 'bg-success-soft text-success-ink',
        default => 'bg-danger-soft text-danger-ink',
    };

    $arrow = $flat ? null : ($rising ? 'arrow-up-right' : 'arrow-down-right');

    // One point is not a line, and the sparkline draws nothing for it.
    $points = count(array_filter($series, 'is_numeric')) > 1;
@endphp

<div {{ $attributes->class(['flex flex-col rounded-card p-card', $featured ? 'pane-featured' : 'surface-pane']) }}>
    <div class="flex items-start justify-between gap-3">
        <p class="text-body font-medium text-ink">{{ $label }}</p>

        @if ($icon)
            <span class="pane-knob">
                <x-ui.icon :name="$icon" :size="16" />
            </span>
        @endif
    </div>

    {{--
        The figure counts up to itself when the card arrives and again
        whenever it changes (P9.3) — but only where there is a figure to
        count: a card showing a word, or a dash, has nothing to count to
        and says so by not asking.
    --}}
    <p class="mt-auto pt-2.5 text-h1 text-ink"
       data-numeric
       @if ($numeric) data-count @endif
       @if ($abbreviated) title="{{ $full }}" @endif>{{ $headline }}</p>

    @if (! is_null($change) || $points)
        <div class="mt-3 flex items-end justify-between gap-3">
            @if (! is_null($change))
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 rounded-lg px-2 text-caption font-medium whitespace-nowrap {{ $tone }}"
                          data-numeric>
                        @if ($arrow)
                            <x-ui.icon :name="$arrow" :size="14" class="rtl:-scale-x-100" />
                        @endif

                        {{ Format::percent(abs($change)) }}
                    </span>

                    @if (filled($changeLabel))
                        <span class="mt-0.5 block text-caption text-ink-subtle">{{ $changeLabel }}</span>
                    @endif
                </div>
            @endif

            @if ($points)
                <x-ui.sparkline :series="$series" class="h-9 w-24 text-ink" />
            @endif
        </div>
    @endif
</div>
