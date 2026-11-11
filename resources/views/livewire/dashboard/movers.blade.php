<div class="@container">
    @php
        /*
            Two sides of one question, so they are written once and drawn
            twice. A rise in spending is bad news and a fall is good —
            the same reading the KPI cards above are given by `invert`.
        */
        $sides = [
            [
                'key' => 'up',
                'title' => __('dashboard.sections.movers_up'),
                'rows' => $up,
                'tone' => 'danger',
                'icon' => 'arrow-up',
            ],
            [
                'key' => 'down',
                'title' => __('dashboard.sections.movers_down'),
                'rows' => $down,
                'tone' => 'success',
                'icon' => 'arrow-down',
            ],
        ];
    @endphp

    <x-ui.card :title="__('dashboard.sections.movers')"
               :subtitle="$against ?? __('dashboard.change.no_baseline')"
               icon="arrow-down-up"
               class="h-full">
        @if ($empty)
            <x-ui.empty-state icon="arrow-down-up" :title="__('dashboard.empty.no_movers')" />
        @else
            <div class="grid gap-gutter @lg:grid-cols-2">
                @foreach ($sides as $side)
                    <div wire:key="movers-{{ $side['key'] }}">
                        <p class="text-caption text-ink-muted">{{ $side['title'] }}</p>

                        @if ($side['rows'] === [])
                            <p class="mt-3 text-caption text-ink-subtle">{{ __('dashboard.empty.no_movers') }}</p>
                        @else
                            <ol class="mt-3 space-y-3">
                                @foreach ($side['rows'] as $index => $row)
                                    <li wire:key="mover-{{ $side['key'] }}-{{ $index }}"
                                        class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            {{-- The row is the way into the
                                                 expenses behind it, over the
                                                 period being compared. --}}
                                            <a href="{{ route('expenses.index', $row['query']) }}"
                                               class="block truncate text-body underline-offset-4 hover:underline">
                                                {{ $row['name'] }}
                                            </a>

                                            <p class="text-caption text-ink-subtle" data-numeric>
                                                {{ __('dashboard.movers.moved', [
                                                    'previous' => $row['previous'],
                                                    'current' => $row['current'],
                                                ]) }}
                                            </p>
                                        </div>

                                        <div class="shrink-0 space-y-1 text-end">
                                            <p class="text-body font-medium text-ink" data-numeric>
                                                {{ $row['change'] }}
                                            </p>

                                            <x-ui.badge :variant="$side['tone']"
                                                        size="sm"
                                                        :icon="$side['icon']">
                                                <span data-numeric>
                                                    {{ $row['percent'] ?? __('dashboard.movers.new') }}
                                                </span>
                                            </x-ui.badge>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-ui.card>
</div>
