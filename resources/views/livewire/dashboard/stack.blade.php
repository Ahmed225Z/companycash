<div>
    @php
        use App\Support\Format;

        $dates = Format::date($window->start).' — '.Format::date($window->end);
    @endphp

    <x-ui.card :title="$parent === null ? __('dashboard.charts.top_categories') : __('dashboard.charts.breakdown')"
               :subtitle="$parent === null ? $dates : $parent->name.' · '.$dates"
               icon="chart-column-stacked"
               class="h-full">
        @if ($stack->isEmpty())
            <x-ui.empty-state icon="chart-column-stacked"
                              :title="__('dashboard.empty.no_data')"
                              :description="__('dashboard.charts.span_hint')" />
        @else
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="text-h3 text-ink" data-numeric data-count>{{ $total }}</p>

                <p class="text-caption text-ink-subtle">{{ __('dashboard.charts.stack_hint') }}</p>
            </div>

            {{--
                One column per month, one band per category, and the column
                is the month: a band that grew while the column stayed the
                same took its share from another band, which is the one
                thing neither the trend nor the ring can show.

                The colours are token names rather than values, so the
                repaint on `theme:changed` re-reads them (D-041).
            --}}
            <x-ui.chart type="bar"
                        :series="$series"
                        :categories="$categories"
                        :formatted="$formatted"
                        :stacked="true"
                        :height="320"
                        class="mt-2"
                        :options="[
                            'colors' => [
                                '--color-brand-500',
                                '--color-accent-500',
                                '--color-info',
                                '--color-warning',
                                '--color-danger',
                                '--color-brand-300',
                                '--color-ink-subtle',
                            ],
                            'plotOptions' => [
                                'bar' => [
                                    'columnWidth' => '58%',
                                    'borderRadius' => 4,
                                    'borderRadiusApplication' => 'end',
                                ],
                            ],
                            // A stroke around a stacked bar is a hairline
                            // between the bands in the band's own colour.
                            'stroke' => ['width' => 0],
                            'legend' => [
                                'position' => 'bottom',
                                'horizontalAlign' => 'center',
                                'markers' => ['radius' => 12],
                            ],
                        ]" />

            {{-- A canvas says nothing to a screen reader, so the figures it
                 draws are here as well. --}}
            {{-- `sr-only` can hide a table but it cannot make one small: a table is
                 never laid out narrower than its own content, whatever width it is
                 given. On a phone this one stood 800px wide behind the chart and took
                 the whole page's scrollbar with it. The wrapper is the box the rule
                 can shrink, and the table inside it is clipped instead of laid out
                 (P10.3). --}}
            <div class="sr-only">
                <table>
                    <caption>{{ $parent === null ? __('dashboard.charts.top_categories') : __('dashboard.charts.breakdown') }}</caption>

                    <thead>
                        <tr>
                            <th scope="col">{{ __('expenses.fields.category') }}</th>

                            @foreach ($categories as $month)
                                <th scope="col">{{ $month }}</th>
                            @endforeach

                            <th scope="col">{{ __('common.labels.total') }}</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['name'] }}</th>

                                @foreach ($row['values'] as $value)
                                    <td>{{ $value }}</td>
                                @endforeach

                                <td>{{ $row['total'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>

                    <tfoot>
                        <tr>
                            <th scope="row">{{ __('common.labels.total') }}</th>
                            <td colspan="{{ count($categories) + 1 }}">{{ $total }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
