<div>
    <x-ui.card :title="__('dashboard.sections.subscriptions')"
               :subtitle="__('dashboard.subscriptions.subtitle', ['count' => \App\Support\Format::number($months)])"
               icon="repeat"
               class="flex h-full flex-col">
        @if ($empty)
            <x-ui.empty-state icon="repeat" :title="__('dashboard.empty.no_subscriptions')" />
        @else
            <ul class="flex-1 space-y-3">
                @foreach ($rows as $row)
                    <li wire:key="subscription-{{ $row['id'] }}"
                        class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('expenses.index', ['category' => $row['id']]) }}"
                               class="block truncate text-body underline-offset-4 hover:underline">
                                {{ $row['name'] }}
                            </a>

                            <p class="text-caption text-ink-subtle" data-numeric>
                                {{ $row['payments'] }} · {{ $row['last'] }}
                            </p>
                        </div>

                        <div class="shrink-0 text-end">
                            <p class="text-body font-medium text-ink" data-numeric>{{ $row['monthly'] }}</p>

                            <p class="text-caption text-ink-subtle" data-numeric>{{ $row['annual'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>

            {{--
                The figure the card is for. The rows are small on purpose —
                a subscription is designed to be — and this is what twelve
                months of all of them comes to at the rate they have been
                running.
            --}}
            <dl class="mt-4 space-y-2 border-t border-line pt-3">
                <div class="flex items-baseline justify-between gap-3 text-caption text-ink-muted">
                    <dt>{{ __('dashboard.subscriptions.monthly_total') }}</dt>

                    <dd class="font-medium text-ink" data-numeric>{{ $monthlyTotal }}</dd>
                </div>

                <div class="flex items-baseline justify-between gap-3">
                    <dt class="text-caption text-ink-muted">
                        {{ __('dashboard.sections.subscriptions_yearly') }}
                    </dt>

                    <dd class="text-h4" data-numeric data-count>{{ $projectedAnnual }}</dd>
                </div>
            </dl>
        @endif
    </x-ui.card>
</div>
