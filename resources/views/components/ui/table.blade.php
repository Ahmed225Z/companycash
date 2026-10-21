{{--
    The table shell: it scrolls sideways on its own, the header stays put
    while the body moves, and the current sort lives here so each column can
    read it with @aware instead of being told three times.
--}}
@props([
    'sort' => null,
    'direction' => 'asc',
    'sticky' => true,
    'zebra' => true,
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
