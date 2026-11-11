{{--
    The table shell: it scrolls sideways on its own, the header stays put
    while the body moves, and the current sort lives here so each column can
    read it with @aware instead of being told three times.

    `wire` says who answers a click on a sortable header: by default the
    link reloads the page with a new query string, which is right for a
    table rendered by a controller. Inside a Livewire component it is set,
    and the headers call `sortBy` on the component instead — the same table,
    without a round trip through the browser's address bar.

    `cards` is what happens to all of this on a phone (P10.3). Below 768px a
    table of seven columns has two ways to go: sideways, which hides six of
    them behind a scrollbar, or downwards — one card per row, every column a
    line in it with its name beside the figure. This takes the second, and
    it is written mobile-first: the markup below *is* the card, and `md:`
    puts the table back. A table whose rows are not independent records
    says `cards="false"` and keeps scrolling — the categories tree is the
    one of those, where the indentation is half the information.
--}}
@props([
    'sort' => null,
    'direction' => 'asc',
    'sticky' => true,
    'zebra' => true,
    'wire' => false,
    'cards' => true,
])

{{--
    `relative` is not decoration. A table that is wider than this box
    scrolls inside it — that is what `overflow-x-auto` is for — but in
    Arabic Chrome adds that overflow to the *document's* scrollable width
    unless the box is positioned, and the page ends up with a sideways
    scrollbar it can never scroll back out of (measured on the categories
    tree at 375px: 486px of page for a 375px screen). It was hidden until
    now by the sticky header, which positions a descendant and settles the
    same question; the header is sticky only from 768px up (P10.3), so the
    box says it for itself.
--}}
<div {{ $attributes->class('relative overflow-x-auto rounded-card border border-line bg-surface shadow-sm') }}
     @if ($cards) data-table-cards @endif>
    <table @class([
        'w-full border-collapse text-start text-body',
        'block md:table' => $cards,
    ])>
        @isset($head)
            {{-- On a phone the names are not up here: each cell carries its
                 own, so there is nothing left for a header row to say. --}}
            <thead @class([
                'bg-surface-sunken text-caption text-ink-muted',
                'hidden md:table-header-group' => $cards,
                'md:sticky md:top-0 md:z-10' => $sticky,
            ])>
                <tr>{{ $head }}</tr>
            </thead>
        @endisset

        {{-- The body is a list that rearranges itself (P9.4): rows new to
             the page are played in one after another, a row that moved is
             carried to where it now is, and a row that has gone leaves
             the ones under it to close the gap. All of it is the motion
             layer's; this says only that these are rows.

             And while the server is answering, the rows it is about to
             replace wear a skeleton in place — `wire:loading` waits out
             its own delay first, so a quick answer shows nothing at all.
             Nothing moves either way: see `app.css`. --}}
        <tbody data-animate-list
               @if ($wire) wire:loading.delay.class="table-busy" @endif
               @class([
            'divide-y divide-line' => ! $cards,
            'block space-y-3 p-3 md:table-row-group md:space-y-0 md:divide-y md:divide-line md:p-0' => $cards,
            '[&>tr:nth-child(even)]:bg-surface-sunken/60' => $zebra && ! $cards,
            'md:[&>tr:nth-child(even)]:bg-surface-sunken/60' => $zebra && $cards,
        ])>
            {{ $slot }}
        </tbody>

        @isset($foot)
            <tfoot @class([
                'border-t border-line bg-surface-sunken text-caption',
                'block md:table-footer-group' => $cards,
            ])>{{ $foot }}</tfoot>
        @endisset
    </table>
</div>
