<div class="flex h-full flex-col">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-h4">{{ __('dashboard.snapshot.title') }}</h2>

        <p class="text-caption text-ink-subtle">{{ $period }}</p>
    </div>

    <div class="mt-4 grid flex-1 grid-cols-1 gap-gutter">
        {{-- Spending more is a rise and a problem at once, so the card is
             told to read a rise as bad news rather than as growth. --}}
        <x-ui.stat-card :label="__('dashboard.snapshot.total')"
                        :value="$metric->value"
                        :money="true"
                        :invert="true"
                        :change="$metric->changePercent"
                        :change-label="$comparison ?? __('dashboard.change.no_baseline')"
                        icon="wallet" />

        <x-ui.stat-card :label="__('dashboard.metrics.operations')"
                        :value="$metric->count ?? 0"
                        :compact="false"
                        icon="receipt" />
    </div>
</div>
