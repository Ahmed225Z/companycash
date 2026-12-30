<div>
    <x-ui.card :title="__('dashboard.charts.trend')"
               :subtitle="\App\Support\Format::date($window->start).' — '.\App\Support\Format::date($window->end)"
               icon="chart-column"
               class="h-full">
        {{--
            How much history, not which period: the filter above owns the
            period and this owns the span (D-041). Same chip pattern as the
            filter, so the two read as one control each rather than as two
            kinds of thing.
        --}}
        <x-slot:actions>
            <div role="group"
                 aria-label="{{ __('dashboard.charts.span') }}"
                 class="flex min-w-0 max-w-full items-center gap-1 overflow-x-auto rounded-pill border border-line bg-surface-sunken p-1">
                @foreach ($spans as $option)
                    <button type="button"
                            wire:click="choose('{{ $option->value }}')"
                            wire:key="trend-span-{{ $option->value }}"
                            aria-pressed="{{ $current === $option ? 'true' : 'false' }}"
                            @class([
                                'shrink-0 rounded-pill px-3 py-1.5 text-caption font-medium whitespace-nowrap transition',
                                'bg-primary text-primary-ink shadow-xs' => $current === $option,
                                'text-ink-muted hover:text-ink' => $current !== $option,
                            ])>
                        {{ $option->label() }}
                    </button>
                @endforeach
            </div>
        </x-slot:actions>

        @if ($empty)
            <x-ui.empty-state icon="chart-column"
                              :title="__('dashboard.empty.no_data')"
                              :description="__('dashboard.charts.span_hint')" />
        @else
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="text-h3 text-ink" data-numeric data-count>{{ $total }}</p>

                <p class="text-caption text-ink-subtle">
                    {{ __('dashboard.charts.against_span', [
                        'from' => \App\Support\Format::date($before->start),
                        'to' => \App\Support\Format::date($before->end),
                    ]) }}
                </p>
            </div>

            {{--
                The span before this one is drawn behind it as a faint
                dashed line: the solid area is what happened, and the line
                is what it is being read against. The colours come from the
                design tokens inside charts.js, so only the weight and the
                fill are decided here.
            --}}
            <x-ui.chart type="area"
                        :series="$series"
                        :categories="$categories"
                        :formatted="$formatted"
                        :height="300"
                        class="mt-2"
                        :options="[
                            // Named, not written: charts.js reads them off
                            // the tokens again on every theme change.
                            'colors' => ['--color-brand-500', '--color-ink-subtle'],
                            'stroke' => ['curve' => 'smooth', 'width' => [2.5, 1.5], 'dashArray' => [0, 6]],
                            'fill' => [
                                'type' => ['gradient', 'solid'],
                                'opacity' => [1, 0],
                                'gradient' => [
                                    'shadeIntensity' => 0.35,
                                    'opacityFrom' => 0.45,
                                    'opacityTo' => 0.02,
                                    'stops' => [0, 95],
                                ],
                            ],
                            'markers' => ['size' => 0, 'strokeWidth' => 0, 'hover' => ['size' => 5]],
                        ]" />

            {{-- A canvas says nothing to a screen reader, so the figures
                 it draws are here as well. --}}
            {{-- `sr-only` can hide a table but it cannot make one small: a table is
                 never laid out narrower than its own content, whatever width it is
                 given. On a phone this one stood 800px wide behind the chart and took
                 the whole page's scrollbar with it. The wrapper is the box the rule
                 can shrink, and the table inside it is clipped instead of laid out
                 (P10.3). --}}
            <div class="sr-only">
                <table>
                    <caption>{{ __('dashboard.charts.trend') }}</caption>

                    <thead>
                        <tr>
                            <th scope="col">{{ __('expenses.fields.spent_at') }}</th>
                            <th scope="col">{{ __('dashboard.charts.series_current') }}</th>
                            <th scope="col">{{ __('dashboard.charts.series_previous') }}</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }}</th>
                                <td>{{ $row['value'] }}</td>
                                <td>{{ $row['previous'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
