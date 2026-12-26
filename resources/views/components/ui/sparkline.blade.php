{{--
    A short run of figures as a line, and nothing else: no axes, no
    tooltip, no library. The figure it belongs to is written beside it, so
    the picture itself is hidden from a screen reader.
--}}
@props(['series' => []])

@php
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

@if ($points)
    <svg viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true"
         {{ $attributes->class('shrink-0 overflow-visible') }}>
        <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
    </svg>
@endif
