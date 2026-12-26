<div>
    <x-ui.card :title="__('dashboard.charts.compare')"
               :subtitle="\App\Support\Format::date($window->start).' — '.\App\Support\Format::date($window->end)"
               icon="arrow-right-left"
               class="h-full">
        <div role="group" aria-label="{{ __('dashboard.charts.compare') }}" class="flex flex-wrap gap-1.5">
            @foreach ($options as $option)
                <button type="button"
                        wire:click="toggle({{ $option['id'] }})"
                        wire:key="compare-{{ $option['id'] }}"
                        aria-pressed="{{ in_array($option['id'], $picked, true) ? 'true' : 'false' }}"
                        @disabled($full && ! in_array($option['id'], $picked, true))
                        @class([
                            'rounded-pill border px-3 py-1 text-caption font-medium transition disabled:opacity-50',
                            'border-brand-500 bg-brand-500/10 text-brand-ink' => in_array($option['id'], $picked, true),
                            'border-line text-ink-muted hover:text-ink' => ! in_array($option['id'], $picked, true),
                        ])>
                    {{ $option['name'] }}
                </button>
            @endforeach
        </div>

        @if ($rows === [])
            <x-ui.empty-state icon="arrow-right-left" :title="__('dashboard.empty.no_data')" />
        @else
            <x-ui.chart type="line"
                        :series="$series"
                        :categories="$categories"
                        :formatted="$formatted"
                        :height="260"
                        class="mt-3"
                        :options="[
                            'colors' => ['--color-brand-500', '--color-accent-500', '--color-info', '--color-warning', '--color-ink-subtle'],
                            'stroke' => ['curve' => 'smooth', 'width' => 2.5],
                            'markers' => ['size' => 3, 'strokeWidth' => 0],
                        ]" />

            <ul class="mt-2 space-y-1">
                @foreach ($rows as $row)
                    <li wire:key="compared-{{ $loop->index }}" class="flex justify-between gap-3 text-caption text-ink-muted">
                        <span class="truncate">{{ $row['name'] }}</span>
                        <span class="shrink-0 font-medium text-ink" data-numeric>{{ $row['total'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
