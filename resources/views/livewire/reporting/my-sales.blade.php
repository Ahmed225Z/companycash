{{-- One salesperson's month: three figures and the clients behind them. --}}
<div class="space-y-6">
    <x-ui.card>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-ui.input type="month"
                        id="my-sales-month"
                        :max="$latest"
                        :label="__('reports.filters.group_by_month')"
                        wire:model.live="month" />

            @if ($sellers !== [])
                <x-ui.select id="my-sales-seller"
                             :label="__('reports.filters.seller')"
                             :options="$sellers"
                             :selected="(string) $employee?->id"
                             wire:model.live="seller" />
            @endif
        </div>
    </x-ui.card>

    @if ($employee === null)
        <x-ui.empty-state icon="user" :title="__('my_sales.unlinked')" />
    @else
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.stat-card :featured="true" :label="__('reports.columns.net_income')" :value="$net" icon="hand-coins" :compact="false" />
            <x-ui.stat-card :label="__('reports.columns.commission')" :value="$commission" icon="banknote" :compact="false" />
            <x-ui.stat-card :label="__('reports.columns.collections')" :value="$collections" icon="receipt" :compact="false" />
        </div>

        @if ($clients === [])
            <x-ui.empty-state icon="briefcase" :title="__('my_sales.empty')" />
        @else
            <x-ui.table :wire="true">
                <x-slot:head>
                    <x-ui.table.column>{{ __('reports.columns.client') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('reports.columns.state') }}</x-ui.table.column>
                    <x-ui.table.column :numeric="true">{{ __('reports.columns.collections') }}</x-ui.table.column>
                    <x-ui.table.column :numeric="true">{{ __('reports.columns.net_income') }}</x-ui.table.column>
                </x-slot:head>

                @foreach ($clients as $client)
                    <x-ui.table.row wire:key="mine-{{ $client['id'] }}">
                        <x-ui.table.cell>{{ $client['name'] }}</x-ui.table.cell>
                        <x-ui.table.cell :muted="true">{{ $client['state'] }}</x-ui.table.cell>
                        <x-ui.table.cell :numeric="true">{{ $client['count'] }}</x-ui.table.cell>
                        <x-ui.table.cell :numeric="true">{{ $client['net'] }}</x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    @endif
</div>
