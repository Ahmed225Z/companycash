{{--
    An ApexCharts canvas that knows nothing about ApexCharts.

    The page hands over a series and, if it likes, extra options; charts.js
    does the rest — and, crucially, re-reads its colours from the design
    tokens whenever the theme changes, so a chart is never the one thing on
    screen still wearing the light palette.

    In RTL the value axis moves to the other side, which is the one piece of
    direction a chart cannot inherit from CSS.

    Amounts arrive written as well as counted. `formatted` carries the same
    figures as text — one string per point, or one per slice on a ring — and
    the tooltips print those instead of formatting numbers again in the
    browser: a tooltip is the chart's version of the figure on a card, and
    the separators, the numerals and the currency are the server's to decide
    (P5.3). `total` is the same thing for the middle of a donut.
--}}
@props([
    'type' => 'area',
    'series' => [],
    'categories' => [],
    'labels' => [],
    'height' => 280,
    'options' => [],
    'stacked' => false,
    'currency' => false,
    'formatted' => [],
    'total' => null,
    'totalLabel' => null,
])

@php
    $config = [
        'type' => $type,
        'height' => (int) $height,
        'series' => $series,
        'categories' => $categories,
        'labels' => $labels,
        'stacked' => (bool) $stacked,
        'currency' => $currency === true ? \App\Support\Settings::get('default_currency') : $currency,
        'formatted' => $formatted,
        'total' => $total,
        'totalLabel' => $totalLabel,
        'options' => (object) $options,
    ];
@endphp

{{--
    Two elements, and the split between them is the whole trick (D-044).

    The outer one carries the figures and is morphed like anything else, so
    a widget that re-renders hands the chart its new `data-chart` — which is
    how a chart follows the period filter or a drill-down.

    The inner one is where ApexCharts actually draws, and it is marked
    `wire:ignore`, so neither its attributes nor its children are ever
    touched: without it every update would put the skeleton back over a
    chart that is already on screen, and the canvas would be thrown away a
    moment after being drawn.
--}}
<div {{ $attributes->class('w-full') }}
     data-chart='@json($config)'
     style="min-height: {{ (int) $height }}px">
    <div wire:ignore data-chart-canvas style="min-height: {{ (int) $height }}px">
        {{-- Until the script has run there is a shape here, not a blank hole. --}}
        <x-ui.skeleton variant="line" class="h-full w-full !rounded-card" style="height: {{ (int) $height }}px" />
    </div>
</div>
