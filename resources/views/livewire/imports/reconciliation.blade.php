{{--
    The file's total beside the system's (§11): the years, and then only
    the months that differ. The whole of it is the file underneath.
    Expects $reconciliation as Wizard::reconciled() writes it.
--}}
<div class="space-y-3 rounded-card border border-line p-4">
    <div>
        <h4 class="text-body font-medium">{{ __('imports.reconciliation.title') }}</h4>
        <p class="mt-1 text-caption text-ink-subtle">{{ __('imports.reconciliation.subtitle') }}</p>
    </div>

    <x-ui.alert-banner :variant="$reconciliation['differences'] === [] ? 'success' : 'warning'">
        {{ $reconciliation['differences'] === []
            ? __('imports.reconciliation.matches')
            : __('imports.reconciliation.differs', ['count' => $reconciliation['count']]) }}
    </x-ui.alert-banner>

    @foreach (['years' => ['year'], 'differences' => ['month', 'group']] as $part => $names)
        @if ($reconciliation[$part] !== [])
            <x-ui.table :sticky="false">
                <x-slot:head>
                    @foreach ($names as $name)
                        <x-ui.table.column>{{ __('imports.reconciliation.'.$name) }}</x-ui.table.column>
                    @endforeach

                    @foreach (['file', 'system', 'difference'] as $side)
                        <x-ui.table.column align="end">{{ __('imports.reconciliation.'.$side) }}</x-ui.table.column>
                    @endforeach
                </x-slot:head>

                @foreach ($reconciliation[$part] as $line)
                    <x-ui.table.row>
                        @foreach ($names as $name)
                            <x-ui.table.cell>{{ $line[$name] }}</x-ui.table.cell>
                        @endforeach

                        @foreach (['file', 'system', 'difference'] as $side)
                            <x-ui.table.cell align="end" :numeric="true">{{ $line[$side] }}</x-ui.table.cell>
                        @endforeach
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    @endforeach

    @if ($batchId !== null)
        <x-ui.button size="sm" variant="ghost" icon="download" :href="route('data.reconciliation', ['batch' => $batchId, 'format' => 'xlsx'])">
            {{ __('imports.formats.xlsx') }}
        </x-ui.button>
    @endif
</div>
