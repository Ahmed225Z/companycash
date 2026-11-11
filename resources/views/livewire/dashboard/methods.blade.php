<div>
    <x-ui.card :title="__('dashboard.charts.payment_methods')"
               :subtitle="$range->label()"
               icon="banknote"
               class="h-full">
        @if ($empty)
            <x-ui.empty-state icon="banknote" :title="__('dashboard.empty.no_data')" />
        @else
            {{--
                The rings carry the shares; the amounts are written
                underneath rather than in the chart's own legend, because a
                legend Apex draws can only print a label and this one has a
                figure to print beside it.
            --}}
            <x-ui.chart type="radialBar"
                        :series="$series"
                        :labels="$labels"
                        :formatted="$formatted"
                        :total="$total"
                        :total-label="__('common.labels.total')"
                        :height="260"
                        :options="[
                            'colors' => [
                                '--color-brand-500',
                                '--color-accent-500',
                                '--color-info',
                                '--color-warning',
                                '--color-brand-300',
                                '--color-ink-subtle',
                            ],
                            // A ring has no slices to separate, and a
                            // rounded end reads as a bar rather than as a
                            // cut-off circle.
                            'stroke' => ['lineCap' => 'round'],
                            'legend' => ['show' => false],
                        ]" />

            <ul class="mt-2 space-y-2">
                @foreach ($rows as $row)
                    <li wire:key="method-{{ $row['key'] }}" class="flex items-baseline justify-between gap-3">
                        <span class="min-w-0 truncate text-body text-ink">{{ $row['label'] }}</span>

                        <span class="shrink-0 text-caption text-ink-subtle" data-numeric>
                            {{ $row['share'] }} · {{ $row['payments'] }}
                        </span>

                        <span class="shrink-0 text-body font-medium text-ink" data-numeric>
                            {{ $row['value'] }}
                        </span>
                    </li>
                @endforeach
            </ul>

            <div class="mt-3 flex items-baseline justify-between gap-2 border-t border-line pt-3 text-caption text-ink-muted">
                <span>{{ __('common.labels.total') }}</span>

                <span class="font-medium text-ink" data-numeric>{{ $total }}</span>
            </div>
        @endif
    </x-ui.card>
</div>
