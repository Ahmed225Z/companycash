{{--
    `numeric` is not only alignment: figures also get tabular numerals, so a
    column of money keeps its decimal points in one line.

    On a phone the cell is a line in a card instead of a cell in a row: the
    column's name on the start edge, written into `data-label` by
    `ui/table.js` off the header it belongs under, and the value where it
    always was. A cell that spans columns has no one name to carry, so it
    is laid out as a plain block (P10.3).
--}}
@aware(['cards' => true])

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

    $spanning = filled($attributes->get('colspan'));
@endphp

<td @if ($numeric) data-numeric @endif
    {{ $attributes->class([
        'align-middle' => ! $cards,
        'px-4 py-3' => ! $cards,
        'md:table-cell md:px-4 md:py-3 md:align-middle' => $cards,
        'block px-0 py-1' => $cards && $spanning,
        'flex items-baseline justify-between gap-3 px-0 py-1' => $cards && ! $spanning,
        'before:text-caption before:font-medium before:text-ink-muted before:content-[attr(data-label)] md:before:content-none' => $cards && ! $spanning,
        $numeric ? 'text-end' : $alignment,
        'text-ink-subtle' => $muted,
    ]) }}>
    {{ $slot }}
</td>
