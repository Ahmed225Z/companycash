{{--
    The limits page.

    One section per state, each headed by the same sentence the banner
    shows and followed by the whole list behind it — the banner names
    three categories and counts the rest; this names all of them. The
    name of every category links to its spending, because "which
    expenses did that" is the next question anybody reading this list
    has.
--}}
@php
    $columns = [
        // Widths belong to the table, and on a phone there is none: the
        // rows are cards and every column is a line in them (P10.3).
        'period' => 'md:w-32',
        'spent' => 'md:w-36',
        'limit' => 'md:w-36',
        'figure' => 'md:w-36',
        'usage' => 'md:w-40',
    ];
@endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-2">
        @if ($narrowed)
            {{-- Arrived from a banner, which is about one state. The way
                 back to the other two belongs on the page and not only in
                 the back button, because the narrowed page is the one that
                 gets sent in a message. --}}
            <x-ui.button size="sm" variant="ghost" :href="route('limits.index')" class="-ms-3">
                {{ __('limits.actions.all_states') }}
            </x-ui.button>
        @else
            <span></span>
        @endif

        {{-- Whatever the page is showing: one state, or all three. --}}
        <x-export-menu />
    </div>

    @foreach ($sections as $section)
        <section wire:key="limit-section-{{ $section['key'] }}" class="space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="flex items-center gap-2 text-h4">
                    <x-ui.icon :name="$section['icon']" :size="18" class="text-ink-subtle" />
                    {{ __('limits.sections.'.$section['key']) }}
                </h2>

                @if ($section['summary'] !== null)
                    <p class="text-caption text-ink-muted">{{ $section['summary'] }}</p>
                @endif
            </div>

            @if ($section['rows'] === [])
                <x-ui.empty-state :icon="$section['icon']"
                                  :title="__('limits.sections.'.$section['key'].'_empty')" />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <x-ui.table.column>{{ __('categories.columns.name') }}</x-ui.table.column>

                        <x-ui.table.column :class="$columns['period']">
                            {{ __('limits.fields.period') }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['spent']" align="end" :numeric="true">
                            {{ __('limits.fields.spent') }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['limit']" align="end" :numeric="true">
                            {{ __('limits.fields.'.$section['limit']) }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['figure']" align="end" :numeric="true">
                            {{ __('limits.fields.'.$section['figure']) }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['usage']">
                            {{ __('limits.fields.percent_used') }}
                        </x-ui.table.column>
                    </x-slot:head>

                    @foreach ($section['rows'] as $row)
                        @php $report = $row['report'] @endphp

                        <x-ui.table.row wire:key="limit-{{ $section['key'] }}-{{ $row['id'] }}">
                            <x-ui.table.cell>
                                <div class="flex min-w-0 items-center gap-2">
                                    <a href="{{ route('expenses.index', ['category' => $row['id']]) }}"
                                       class="truncate text-body underline-offset-4 hover:underline">
                                        {{ $row['name'] }}
                                    </a>

                                    {{-- The badge the spec asks for wherever a
                                         category appears. --}}
                                    <x-ui.badge :variant="$report->tone()" :dot="true" size="sm">
                                        {{ $report->status->label() }}
                                    </x-ui.badge>

                                    @if ($report->fromOverride)
                                        <x-ui.badge variant="brand" size="sm">
                                            {{ __('limits.override.active_now') }}
                                        </x-ui.badge>
                                    @endif
                                </div>
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['period']" :muted="true">
                                {{ $report->period->label() }}
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['spent']" align="end" :numeric="true">
                                {{ money($report->spent) }}
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['limit']" align="end" :numeric="true" :muted="true">
                                @if ($row['limit'] === null)
                                    {{ __('limits.no_limit') }}
                                @else
                                    {{ money($row['limit']) }}
                                @endif
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['figure']" align="end" :numeric="true">
                                {{ money($row['figure']) }}
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['usage']">
                                @if ($report->max === null)
                                    <span class="text-caption text-ink-subtle">{{ __('limits.no_limit') }}</span>
                                @else
                                    <x-ui.progress size="sm"
                                                   :value="$report->spent"
                                                   :max="$report->max"
                                                   :status="$report->status" />
                                @endif
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
    @endforeach

    <p class="text-caption text-ink-subtle">{{ __('limits.not_blocking') }}</p>
</div>
