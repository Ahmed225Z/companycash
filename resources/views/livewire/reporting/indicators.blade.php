{{-- A card an indicator: its figure, its limit, and last month's. --}}
<div class="space-y-6">
    <x-ui.card>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-ui.input type="month"
                        id="indicators-month"
                        :max="$latest"
                        :label="__('reports.filters.group_by_month')"
                        wire:model.live="month" />
        </div>
    </x-ui.card>

    <x-ui.alert-banner :variant="$alerts === 0 ? 'success' : 'warning'">
        {{ $alerts === 0 ? __('indicators.clear') : trans_choice('indicators.alerts', $alerts, ['count' => $alerts]) }}
    </x-ui.alert-banner>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($cards as $card)
            <x-ui.card wire:key="indicator-{{ $card['key'] }}">
                <div class="flex items-start justify-between gap-2">
                    <h2 class="text-body font-medium">{{ __('indicators.names.'.$card['key']) }}</h2>

                    @if ($card['known'])
                        <x-ui.badge size="sm" :variant="$card['alert'] ? 'danger' : 'success'">
                            {{ __($card['alert'] ? 'indicators.over' : 'indicators.within') }}
                        </x-ui.badge>
                    @endif
                </div>

                <p class="mt-3 text-h3" data-numeric>{{ $card['value'] }}</p>
                <p class="mt-1 text-caption text-ink-subtle">{{ $card['limit'] }}</p>
                <p class="mt-3 border-t border-line pt-3 text-caption text-ink-subtle">
                    {{ __('indicators.before', ['value' => $card['before']]) }}
                </p>
                <p class="mt-1 text-caption text-ink-subtle">{{ __('indicators.formulas.'.$card['key']) }}</p>
            </x-ui.card>
        @endforeach
    </div>
</div>
