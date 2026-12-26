{{--
    The way out of a screen: one menu, the same on all four of them.

    The items call the component's own `export()` — the trait behind it is
    App\Livewire\Concerns\ExportsData — so the file carries whatever
    filters the screen is showing at that moment. Which is why this is a
    menu of actions rather than a pair of links: a link would need the
    filters written into it a second time, and a second copy is a copy
    that drifts.

    The printed report is the last item and only where it is asked for:
    the two formats above it are ways of writing a table, and a report is
    a document built around one (D-054). The screen that offers it carries
    App\Livewire\Concerns\PrintsReport.
--}}
@props(['size' => 'sm', 'report' => false])

<x-ui.dropdown :size="$size"
               variant="default"
               width="w-52"
               icon="download"
               :label="__('common.actions.export')"
               {{ $attributes }}>
    @foreach (\App\Exports\ExportFormat::cases() as $format)
        <x-ui.dropdown-item :icon="$format->icon()"
                            wire:click="export('{{ $format->value }}')">
            {{ $format->label() }}
        </x-ui.dropdown-item>
    @endforeach

    @if ($report)
        <x-ui.dropdown-item icon="file-chart-column" wire:click="printReport">
            {{ __('reports.document.menu') }}
        </x-ui.dropdown-item>
    @endif
</x-ui.dropdown>
