<div class="grid grid-cols-12 gap-gutter">
    <div class="col-span-12 xl:col-span-6">
        <x-ui.card :title="__('dashboard.sections.figures')" icon="chart-bar" class="h-full">
            <dl class="grid grid-cols-1 gap-x-gutter gap-y-4 sm:grid-cols-2">
                @foreach ($figures as $figure)
                    <div wire:key="figure-{{ $figure['key'] }}">
                        <dt class="text-caption text-ink-subtle">{{ __('dashboard.metrics.'.$figure['key']) }}</dt>
                        <dd class="mt-1 text-body font-medium text-ink" data-numeric>{{ $figure['value'] }}</dd>

                        @if ($figure['note'] !== null)
                            <dd class="text-caption text-ink-subtle" data-numeric>{{ $figure['note'] }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        </x-ui.card>
    </div>

    @foreach (['smallest' => $smallest, 'kinds' => $kinds] as $section => $rows)
        <div class="col-span-12 md:col-span-6 xl:col-span-3">
            <x-ui.card :title="__('dashboard.sections.'.$section)"
                       :subtitle="$range->label()"
                       icon="folder-tree"
                       class="h-full">
                @forelse ($rows as $index => $row)
                    <div wire:key="{{ $section }}-{{ $index }}" class="border-b border-line py-2 first:pt-0 last:border-0">
                        <span class="block truncate text-body text-ink">{{ $row['label'] }}</span>
                        <span class="flex items-baseline justify-between gap-2 text-caption text-ink-subtle" data-numeric>
                            <span>{{ $row['value'] }}</span>
                            <span>{{ $row['share'] }}</span>
                        </span>
                    </div>
                @empty
                    <x-ui.empty-state icon="folder-tree" :title="__('dashboard.empty.no_data')" class="border-0" />
                @endforelse
            </x-ui.card>
        </div>
    @endforeach
</div>
