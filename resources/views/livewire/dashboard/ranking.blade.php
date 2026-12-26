<div class="@container">
    <x-ui.card :title="__('dashboard.charts.categories_ranked')"
               :subtitle="$focused === null ? $range->label() : $focused->name"
               icon="chart-bar"
               class="h-full">
        {{--
            Where the list is, and the way back out. Every step is a button
            rather than a link: the drill-down is a Livewire round trip that
            leaves the page where it is, and `focus` reaches the address bar
            through the property, so the trail stays sendable without the
            page navigating (D-043).
        --}}
        <x-slot:actions>
            <nav aria-label="{{ __('common.breadcrumbs') }}">
                <ol class="flex flex-wrap items-center gap-1.5 text-caption">
                    @foreach ($trail as $index => $crumb)
                        <li wire:key="trail-{{ $index }}" class="flex items-center gap-1.5">
                            @if ($index === count($trail) - 1)
                                <span class="font-medium text-ink" aria-current="page">{{ $crumb['label'] }}</span>
                            @else
                                <button type="button"
                                        wire:click="drill('{{ $crumb['id'] }}')"
                                        class="text-ink-subtle transition hover:text-ink">
                                    {{ $crumb['label'] }}
                                </button>

                                <x-ui.icon name="chevron-right" :size="14" class="text-ink-subtle rtl:rotate-180" />
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        </x-slot:actions>

        @if ($rows === [])
            <x-ui.empty-state icon="chart-bar" :title="__('dashboard.empty.no_data')" />
        @else
            <ol class="space-y-4">
                @foreach ($rows as $row)
                    {{--
                        Two bars, measuring two different things. The first
                        is the ranking: a share of the biggest category at
                        this level, which is what makes a list of amounts
                        read as a chart. The second is the limit, and its
                        colour is the status the domain decided.
                    --}}
                    <li wire:key="rank-{{ $row['id'] }}"
                        class="grid items-start gap-3 @md:grid-cols-[minmax(0,1fr)_13rem] @md:gap-gutter">
                        <div class="min-w-0 space-y-1.5">
                            <div class="flex items-baseline justify-between gap-3">
                                @if ($row['drillable'])
                                    {{-- A branch opens; a leaf goes to its
                                         expenses instead. --}}
                                    <button type="button"
                                            wire:click="drill('{{ $row['id'] }}')"
                                            class="flex min-w-0 items-center gap-1 text-body text-ink transition hover:text-brand-ink"
                                            title="{{ __('dashboard.charts.drill_in') }}">
                                        <span class="truncate">{{ $row['name'] }}</span>

                                        <x-ui.icon name="chevron-right"
                                                   :size="14"
                                                   class="shrink-0 text-ink-subtle rtl:rotate-180" />
                                    </button>
                                @else
                                    <a href="{{ route('expenses.index', ['category' => $row['id']]) }}"
                                       class="min-w-0 truncate text-body underline-offset-4 hover:underline">
                                        {{ $row['name'] }}
                                    </a>
                                @endif

                                <span class="shrink-0 text-body font-medium text-ink" data-numeric>
                                    {{ $row['value'] }}
                                </span>
                            </div>

                            <div class="h-2 w-full overflow-hidden rounded-pill bg-surface-sunken"
                                 role="presentation">
                                <div class="bar-fill h-full rounded-pill bg-brand-500"
                                     style="--bar-value: {{ $row['width'] }}%"></div>
                            </div>

                            <div class="flex items-end justify-between gap-3">
                                <p class="text-caption text-ink-subtle" data-numeric>
                                    {{ $row['share'] }} · {{ $row['payments'] }}
                                </p>

                                <x-ui.sparkline :series="$row['trend']" class="h-5 w-16 text-brand-500" />
                            </div>
                        </div>

                        <div class="md:pt-1">
                            @if ($row['report'] === null || $row['report']->max === null)
                                <p class="text-caption text-ink-subtle">{{ __('limits.no_limit') }}</p>
                            @else
                                <x-ui.progress size="sm"
                                               :value="$row['report']->spent"
                                               :max="$row['report']->max"
                                               :status="$row['report']->status"
                                               :label="__('limits.fields.percent_used')"
                                               :caption="__('limits.fields.max').' '.money($row['report']->max)" />
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="mt-4 flex flex-wrap items-baseline justify-between gap-2 border-t border-line pt-3 text-caption text-ink-muted">
                <span>{{ $focused === null ? __('common.labels.total') : __('dashboard.charts.level_total') }}</span>

                <span class="font-medium text-ink" data-numeric>{{ $total }}</span>
            </div>
        @endif
    </x-ui.card>
</div>
