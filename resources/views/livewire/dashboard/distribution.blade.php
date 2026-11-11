<div>
    <x-ui.card :title="__('dashboard.charts.distribution')"
               :subtitle="$range->label()"
               icon="chart-pie"
               class="h-full">
        @if ($empty)
            <x-ui.empty-state icon="chart-pie" :title="__('dashboard.empty.no_data')" />
        @else
            {{--
                The ring carries the shares and the total; the amounts are
                written on the server and printed as they arrive, so the
                figure in the middle is the same figure the cards above
                show rather than a second rounding of it.
            --}}
            <x-ui.chart type="donut"
                        :series="$series"
                        :labels="$labels"
                        :formatted="$formatted"
                        :total="$total"
                        :total-label="__('common.labels.total')"
                        :currency="\App\Support\Format::currencySymbol()"
                        :height="320"
                        :options="[
                            // Eight arcs, eight colours, all of them named
                            // so they are re-read when the theme changes.
                            'colors' => [
                                '--color-brand-500',
                                '--color-accent-500',
                                '--color-info',
                                '--color-warning',
                                '--color-danger',
                                '--color-brand-300',
                                '--color-accent-700',
                                '--color-success',
                            ],
                        ]" />

            {{-- `sr-only` can hide a table but it cannot make one small: a table is
                 never laid out narrower than its own content, whatever width it is
                 given. On a phone this one stood 800px wide behind the chart and took
                 the whole page's scrollbar with it. The wrapper is the box the rule
                 can shrink, and the table inside it is clipped instead of laid out
                 (P10.3). --}}
            <div class="sr-only">
                <table>
                    <caption>{{ __('dashboard.charts.distribution') }}</caption>

                    <thead>
                        <tr>
                            <th scope="col">{{ __('expenses.fields.category') }}</th>
                            <th scope="col">{{ __('expenses.fields.amount') }}</th>
                            <th scope="col">{{ __('common.labels.percent') }}</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row['label'] }}</th>
                                <td>{{ $row['value'] }}</td>
                                <td>{{ $row['share'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>

                    <tfoot>
                        <tr>
                            <th scope="row">{{ __('common.labels.total') }}</th>
                            <td colspan="2">{{ $total }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
