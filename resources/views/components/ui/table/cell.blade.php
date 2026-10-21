{{--
    `numeric` is not only alignment: figures also get tabular numerals, so a
    column of money keeps its decimal points in one line.
--}}
@props([
    'align' => 'start',
    'numeric' => false,
    'muted' => false,
])

@php
    $alignment = match ($align) {
        'end' => 'text-end',
        'center' => 'text-center',
        default => 'text-start',
    };
@endphp

<td @if ($numeric) data-numeric @endif
    {{ $attributes->class([
        'px-4 py-3 align-middle',
        $numeric ? 'text-end' : $alignment,
        'text-ink-subtle' => $muted,
    ]) }}>
    {{ $slot }}
</td>
