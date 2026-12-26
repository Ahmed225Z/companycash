<div>
    <x-ui.card :title="__('dashboard.charts.cumulative')" :subtitle="implode(' — ', $months)" icon="trending-up" class="h-full">
        <p class="text-h3 text-ink" data-numeric>{{ $reached }}</p>
        <p class="text-caption text-ink-subtle">
            {{ __('dashboard.charts.same_day', ['month' => $months[1], 'amount' => $against]) }}
        </p>

        <x-ui.chart type="line"
                    :series="$series"
                    :categories="$categories"
                    :formatted="$formatted"
                    :height="260"
                    class="mt-2"
                    :options="[
                        'colors' => ['--color-brand-500', '--color-ink-subtle'],
                        'stroke' => ['curve' => 'straight', 'width' => [2.5, 1.5], 'dashArray' => [0, 6]],
                        'markers' => ['size' => 0, 'strokeWidth' => 0, 'hover' => ['size' => 5]],
                    ]" />
    </x-ui.card>
</div>
