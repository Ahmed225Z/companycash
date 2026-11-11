<div>
    @php
        /*
            The five steps, as class names rather than as a loop over a
            number: Tailwind generates a utility it can see written down,
            and these are also the swatches the legend needs — so the
            squares and the key beside them can never drift apart.
        */
        $tones = [
            'bg-heat-0',
            'bg-heat-1',
            'bg-heat-2',
            'bg-heat-3',
            'bg-heat-4',
        ];
    @endphp

    <x-ui.card :title="__('dashboard.charts.heatmap')" :subtitle="$span" icon="calendar-range">
        @if ($empty)
            <x-ui.empty-state icon="calendar-range" :title="__('dashboard.empty.no_data')" />
        @else
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="text-h3 text-ink" data-numeric data-count>{{ $total }}</p>

                @if ($peak !== null)
                    <p class="text-caption text-ink-subtle" data-numeric>{{ $peak }}</p>
                @endif
            </div>

            {{--
                The grid scrolls inside its card rather than widening the
                page: fifty-three weeks is fifty-three columns, and on a
                narrow screen the only other options are squares too small
                to hover or a year that is not a year.

                It is one image as far as a screen reader is concerned —
                three hundred and sixty-five squares read out one at a time
                is noise, and what they add up to is written underneath in
                words, by weekday and as a peak day.
            --}}
            <div class="mt-3 overflow-x-auto pb-1">
                <div class="flex w-max items-start gap-[3px]" role="img" aria-label="{{ $reading }}">
                    {{-- The rows, named. --}}
                    <div class="me-1 flex shrink-0 flex-col gap-[3px]">
                        <span class="h-4"></span>

                        @foreach ($rows as $row)
                            <span class="h-3 w-14 truncate text-[0.625rem] leading-3 text-ink-subtle">
                                {{ $row['label'] }}
                            </span>
                        @endforeach
                    </div>

                    @foreach ($columns as $index => $column)
                        {{--
                            A column is a week, and the month's name hangs
                            over the column it opens in — positioned out of
                            the flow so a long month name cannot widen the
                            week it labels.
                        --}}
                        <div wire:key="week-{{ $index }}" class="relative flex shrink-0 flex-col gap-[3px]">
                            <span class="h-4">
                                @if ($column['label'] !== '')
                                    <span class="absolute top-0 start-0 whitespace-nowrap text-[0.625rem] leading-4 text-ink-subtle">
                                        {{ $column['label'] }}
                                    </span>
                                @endif
                            </span>

                            @foreach ($column['days'] as $day)
                                {{-- The heaviest day of the year wears a
                                     ring, so the figure written above the
                                     grid can be found on it. --}}
                                <span class="size-3 rounded-[3px] {{ $tones[$day['level']] }}{{ $day['peak'] ? ' ring-2 ring-brand-500 ring-offset-1 ring-offset-surface' : '' }}"
                                      title="{{ $day['tooltip'] }}"></span>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-3 flex items-center justify-end gap-1.5 text-caption text-ink-subtle">
                <span>{{ __('dashboard.heatmap.less') }}</span>

                @foreach ($tones as $tone)
                    <span class="size-3 rounded-[3px] {{ $tone }}"></span>
                @endforeach

                <span>{{ __('dashboard.heatmap.more') }}</span>
            </div>

            {{--
                The same grid, read along its rows. Nothing is queried
                twice for this: the weekday totals are where the row labels
                above came from.
            --}}
            <div class="mt-4 border-t border-line pt-4">
                <p class="text-caption text-ink-muted">{{ __('dashboard.charts.weekdays') }}</p>

                <div class="mt-3 grid grid-cols-2 gap-gutter sm:grid-cols-4 lg:grid-cols-7">
                    @foreach ($rows as $row)
                        <div wire:key="weekday-{{ $loop->index }}">
                            <p class="truncate text-caption text-ink-subtle">{{ $row['label'] }}</p>

                            <p class="text-body font-medium text-ink"
                               data-numeric
                               title="{{ $row['value'] }}">{{ $row['compact'] }}</p>

                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-pill bg-surface-sunken"
                                 role="presentation">
                                <div class="bar-fill h-full rounded-pill bg-brand-500"
                                     style="--bar-value: {{ $row['width'] }}%"></div>
                            </div>

                            <p class="mt-1 text-[0.6875rem] text-ink-subtle" data-numeric>{{ $row['share'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </x-ui.card>
</div>
