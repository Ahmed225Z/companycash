<div>
    <x-ui.card :title="__('dashboard.sections.beneficiaries')"
               :subtitle="$range->label()"
               icon="users"
               class="h-full">
        @if ($empty)
            <x-ui.empty-state icon="users" :title="__('dashboard.empty.no_beneficiaries')" />
        @else
            {{--
                A ranking, so the bar is a share of the top row rather than
                of the period: eight names are not a split of everything
                that was spent, and a bar that never fills reads as a bug.
                The percentage beside it is the real share of the period,
                and it is written out by the server.
            --}}
            <ol class="space-y-4">
                @foreach ($rows as $index => $row)
                    <li wire:key="beneficiary-{{ $index }}" class="min-w-0 space-y-1.5">
                        <div class="flex items-baseline justify-between gap-3">
                            {{-- The expenses this person is named on, over
                                 the period being read. --}}
                            <a href="{{ route('expenses.index', $row['query']) }}"
                               class="min-w-0 truncate text-body underline-offset-4 hover:underline">
                                {{ $row['name'] }}
                            </a>

                            <span class="shrink-0 text-body font-medium text-ink" data-numeric>
                                {{ $row['value'] }}
                            </span>
                        </div>

                        <div class="h-2 w-full overflow-hidden rounded-pill bg-surface-sunken"
                             role="presentation">
                            <div class="bar-fill h-full rounded-pill bg-brand-500"
                                 style="--bar-value: {{ $row['width'] }}%"></div>
                        </div>

                        <p class="text-caption text-ink-subtle" data-numeric>
                            {{ $row['share'] }} · {{ $row['payments'] }} · {{ $row['last'] }}
                        </p>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-ui.card>
</div>
