{{--
    A row of the table's own content.

    `data-row` is what tells it apart from the other things a <tbody> can
    hold: the quick-entry row at the top of the expenses table is a
    Livewire component with live inputs in it, and an empty state is one
    cell spanning the width. Neither is a row of data, and neither should
    be turned into a skeleton while the server is answering (P9.4).

    On a phone it is a card — a bordered block with its cells stacked
    inside it — and `md:` makes it a row again. See the table itself for
    why that way round (P10.3).
--}}
@aware(['cards' => true])

@props(['href' => null])

<tr data-row
    {{ $attributes->class([
        'transition hover:bg-surface-sunken',
        'cursor-pointer' => $href,
        'block rounded-card border border-line p-3 md:table-row md:rounded-none md:border-0 md:p-0' => $cards,
    ]) }}
    @if ($href) onclick="window.location='{{ $href }}'" @endif>
    {{ $slot }}
</tr>
