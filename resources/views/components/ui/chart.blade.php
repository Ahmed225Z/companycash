{{--
    An ApexCharts canvas that knows nothing about ApexCharts.

    The page hands over a series and, if it likes, extra options; charts.js
    does the rest — and, crucially, re-reads its colours from the design
    tokens whenever the theme changes, so a chart is never the one thing on
    screen still wearing the light palette.

    In RTL the value axis moves to the other side, which is the one piece of
    direction a chart cannot inherit from CSS.
--}}
@props([
    'type' => 'area',
    'series' => [],
    'categories' => [],
    'height' => 280,
    'options' => [],
    'stacked' => false,
    'currency' => false,
])

@php
    $config = [
        'type' => $type,
        'height' => (int) $height,
        'series' => $series,
        'categories' => $categories,
        'stacked' => (bool) $stacked,
        'currency' => $currency === true ? \App\Support\Settings::get('default_currency') : $currency,
        'options' => (object) $options,
    ];
@endphp

<div {{ $attributes->class('w-full') }}
     data-chart='@json($config)'
     style="min-height: {{ (int) $height }}px">
    {{-- Until the script has run there is a shape here, not a blank hole. --}}
    <x-ui.skeleton variant="line" class="h-full w-full !rounded-card" style="height: {{ (int) $height }}px" />
</div>
