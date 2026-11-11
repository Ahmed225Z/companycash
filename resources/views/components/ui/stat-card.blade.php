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
        is_null($change), $flat => 'text-ink-subtle',
        $rising xor $invert => 'text-success-ink',
        default => 'text-danger-ink',
    };

    $arrow = $flat ? null : ($rising ? 'arrow-up-right' : 'arrow-down-right');

    // A flat series has no shape to show, and one point is not a line.
    $series = array_values(array_filter($series, 'is_numeric'));
    $points = null;

    if (count($series) > 1) {
        $low = min($series);
        $span = max(max($series) - $low, 0.0001);
        $step = 100 / (count($series) - 1);

        $points = collect($series)
            ->map(fn ($point, $index) => round($index * $step, 2).','.round(30 - (($point - $low) / $span) * 28, 2))
            ->implode(' ');
    }
@endphp

<div {{ $attributes->class('rounded-card border border-line bg-surface bg-kpi-sheen p-card shadow-sm') }}>
    <div class="flex items-start justify-between gap-3">
        <p class="text-caption text-ink-subtle">{{ $label }}</p>

        @if ($icon)
            <span class="flex size-8 items-center justify-center rounded-control bg-brand-soft text-brand-ink">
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
    <p class="mt-2 text-h1 text-ink"
       data-numeric
       @if ($numeric) data-count @endif
       @if ($abbreviated) title="{{ $full }}" @endif>{{ $headline }}</p>

    @if (! is_null($change) || $points)
        <div class="mt-3 flex items-end justify-between gap-3">
            @if (! is_null($change))
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-caption font-medium whitespace-nowrap {{ $tone }}"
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
                <svg viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true"
                     class="h-8 w-24 shrink-0 overflow-visible {{ $tone }}">
                    <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2"
                              stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                </svg>
            @endif
        </div>
    @endif
</div>
