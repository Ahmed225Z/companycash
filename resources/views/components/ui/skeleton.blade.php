{{--
    The shape of what is coming. It pulses only when the reader has not
    asked for less motion, and it is hidden from assistive technology —
    a screen reader should hear the content, never its placeholder.
--}}
@props([
    'variant' => 'line',
    'lines' => 3,
    'width' => null,
])

@php
    $base = 'motion-safe:animate-pulse bg-surface-sunken';
@endphp

@if ($variant === 'text')
    <div {{ $attributes->class('space-y-2') }} aria-hidden="true">
        @for ($line = 0; $line < (int) $lines; $line++)
            <div class="{{ $base }} h-3 rounded-pill" style="width: {{ $line === (int) $lines - 1 ? '60%' : '100%' }}"></div>
        @endfor
    </div>
@elseif ($variant === 'circle')
    <div {{ $attributes->class([$base, 'size-9 rounded-pill']) }} aria-hidden="true"></div>
@elseif ($variant === 'card')
    <div {{ $attributes->class('rounded-card border border-line bg-surface p-card') }} aria-hidden="true">
        <div class="{{ $base }} h-3 w-24 rounded-pill"></div>
        <div class="{{ $base }} mt-3 h-7 w-40 rounded-control"></div>
        <div class="{{ $base }} mt-4 h-8 w-full rounded-control"></div>
    </div>
@else
    <div {{ $attributes->class([$base, 'h-3 rounded-pill']) }}
         @if ($width) style="width: {{ $width }}" @endif
         aria-hidden="true"></div>
@endif
