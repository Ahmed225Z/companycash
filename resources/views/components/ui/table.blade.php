{{--
    The table shell: it scrolls sideways on its own, the header stays put
    while the body moves, and the current sort lives here so each column can
    read it with @aware instead of being told three times.

    `wire` says who answers a click on a sortable header: by default the
    link reloads the page with a new query string, which is right for a
    table rendered by a controller. Inside a Livewire component it is set,
    and the headers call `sortBy` on the component instead — the same table,
    without a round trip through the browser's address bar.
--}}
@props([
    'sort' => null,
    'direction' => 'asc',
    'sticky' => true,
    'zebra' => true,
    'wire' => false,
])

<div {{ $attributes->class('overflow-x-auto rounded-card border border-line bg-surface shadow-sm') }}>
    <table class="w-full border-collapse text-start text-body">
        @isset($head)
            <thead @class([
                'bg-surface-sunken text-caption text-ink-muted',
                'sticky top-0 z-10' => $sticky,
            ])>
                <tr>{{ $head }}</tr>
            </thead>
        @endisset

        <tbody @class([
            'divide-y divide-line',
            '[&>tr:nth-child(even)]:bg-surface-sunken/60' => $zebra,
        ])>
            {{ $slot }}
        </tbody>

        @isset($foot)
            <tfoot class="border-t border-line bg-surface-sunken text-caption">{{ $foot }}</tfoot>
        @endisset
    </table>
</div>
