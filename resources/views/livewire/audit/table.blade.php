{{--
    One page of the trail.

    Each row is a change: when it happened, who made it, what it was
    about, and the fields it moved with a value on either side of the
    arrow. The arrow turns around in RTL, because it points from the old
    value to the new one and not from left to right.

    The fields are named as the columns are named. A trail that renames
    them is a trail nobody can hold against the database, and every table
    a later phase adds would need a second lexicon to keep in step — so
    `expense_category_id` says `expense_category_id` here (P12.2).
--}}
@php
    use App\Support\Format;

    $columns = [
        'at' => 'md:w-40',
        'person' => 'md:w-40',
        'subject' => 'md:w-44',
        'change' => '',
        'reason' => 'md:hidden lg:table-cell lg:w-48',
    ];

    $tones = [
        'created' => 'success',
        'updated' => 'info',
        'deleted' => 'danger',
        'restored' => 'brand',
        'imported' => 'neutral',
        'exported' => 'neutral',
    ];
@endphp

<div class="space-y-4">
    {{-- What is on screen ---------------------------------------------- --}}
    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <x-ui.select id="audit-person"
                         class="w-48"
                         :label="__('audit.filters.person')"
                         :options="$people"
                         :selected="$person"
                         :placeholder="__('audit.filters.anyone')"
                         wire:model.live="person" />

            <x-ui.select id="audit-module"
                         class="w-48"
                         :label="__('audit.filters.module')"
                         :options="$modules"
                         :selected="$module"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="module" />

            <x-ui.select id="audit-action"
                         class="w-40"
                         :label="__('audit.filters.action')"
                         :options="$actions"
                         :selected="$action"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="action" />

            <x-ui.select id="audit-period"
                         class="w-44"
                         :label="__('audit.filters.period')"
                         :options="$periods"
                         :selected="$period"
                         wire:model.live="period" />

            @if ($custom)
                {{-- Only when the reader asked for a period of their own. --}}
                <x-ui.input type="date"
                            id="audit-from"
                            class="w-40"
                            :label="__('common.date_from')"
                            wire:model.live="from" />

                <x-ui.input type="date"
                            id="audit-to"
                            class="w-40"
                            :label="__('common.date_to')"
                            wire:model.live="to" />
            @endif
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
            <p class="text-caption text-ink-subtle">
                {{ trans_choice('audit.counted', $lines->total(), [
                    'count' => Format::number($lines->total()),
                ]) }}
            </p>

            <div class="flex flex-wrap items-center gap-2">
                @if ($filtering)
                    <x-ui.button size="sm" variant="ghost" icon="x" wire:click="clearFilters">
                        {{ __('common.actions.clear_filters') }}
                    </x-ui.button>
                @endif

                <x-ui.select id="audit-per-page"
                             class="w-28"
                             :label="__('audit.per_page')"
                             :options="$sizes"
                             :selected="$perPage"
                             wire:model.live="perPage" />
            </div>
        </div>
    </x-ui.card>

    {{-- The lines ------------------------------------------------------ --}}
    <x-ui.table>
        <x-slot:head>
            <x-ui.table.column :class="$columns['at']">
                {{ __('audit.columns.at') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['person']">
                {{ __('audit.columns.person') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['subject']">
                {{ __('audit.columns.subject') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['change']">
                {{ __('audit.columns.change') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['reason']">
                {{ __('audit.columns.reason') }}
            </x-ui.table.column>
        </x-slot:head>

        @forelse ($lines as $line)
            <x-ui.table.row wire:key="audit-{{ $line->id }}">
                <x-ui.table.cell :class="$columns['at']" :numeric="true" align="start">
                    {{ Format::dateTime($line->at) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['person']">
                    <span class="block truncate text-body">
                        {{ $line->person ?? __('audit.nobody') }}
                    </span>

                    @if (filled($line->ip))
                        <span class="block truncate text-caption text-ink-subtle" data-numeric>
                            {{ $line->ip }}
                        </span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['subject']">
                    <x-ui.badge :variant="$tones[$line->action] ?? 'neutral'" size="sm">
                        {{ __('audit.actions.'.$line->action) }}
                    </x-ui.badge>

                    <span class="mt-1 block truncate text-caption text-ink-subtle">
                        @if ($line->module === null)
                            {{ __('audit.modules.unknown') }}
                        @else
                            {{ __('audit.modules.'.$line->module) }}
                        @endif

                        @if ($line->subject_id !== null)
                            <span data-numeric>#{{ Format::number($line->subject_id) }}</span>
                        @endif
                    </span>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['change']">
                    @if ($line->fields === [])
                        <span class="text-caption text-ink-subtle">{{ __('audit.no_fields') }}</span>
                    @else
                        <dl class="space-y-1">
                            @foreach ($line->fields as $field => $values)
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <dt class="text-caption font-medium text-ink-muted">{{ $field }}</dt>

                                    <dd class="flex flex-wrap items-baseline gap-x-2 text-caption">
                                        <span class="text-ink-subtle line-through">{{ $values['from'] }}</span>

                                        <x-ui.icon name="arrow-right"
                                                   :size="14"
                                                   class="text-ink-subtle rtl:rotate-180" />

                                        <span class="text-body">{{ $values['to'] }}</span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['reason']" :muted="true">
                    {{ $line->reason ?? __('common.labels.none') }}
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="5" class="py-0">
                    <x-ui.empty-state icon="history"
                                      :title="$filtering ? __('common.no_results') : __('audit.empty.title')"
                                      :description="$filtering ? __('audit.empty.no_matches') : __('audit.empty.body')"
                                      class="border-0" />
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>

    @if ($lines->total() > 0)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <p class="text-caption text-ink-subtle">
                {{ __('audit.footnote') }}
            </p>

            <x-ui.pagination :paginator="$lines" :wire="true" />
        </div>
    @endif
</div>
