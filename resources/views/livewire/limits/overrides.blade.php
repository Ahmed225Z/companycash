{{--
    The exceptional limits: which category, between which days, and what
    stands in for its own figures meanwhile.
--}}
@php
    use App\Livewire\Limits\Overrides;
    use App\Support\Format;
@endphp

<div>
    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-h3">{{ __('limits.override.title') }}</h2>
                <p class="mt-1 max-w-prose text-caption text-ink-subtle">{{ __('limits.override.how') }}</p>
            </div>

            @if ($manages)
                <x-ui.button icon="plus" wire:click="create">{{ __('limits.override.create') }}</x-ui.button>
            @endif
        </div>

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column>{{ __('expenses.fields.category') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36">{{ __('limits.override.from') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36">{{ __('limits.override.to') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36" align="end">{{ __('limits.fields.min') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36" align="end">{{ __('limits.fields.max') }}</x-ui.table.column>

                    @if ($manages)
                        <x-ui.table.column class="md:w-40" align="end">
                            <span class="sr-only">{{ __('common.labels.actions') }}</span>
                        </x-ui.table.column>
                    @endif
                </x-slot:head>

                @forelse ($rows as $row)
                    <x-ui.table.row wire:key="override-{{ $row['model']->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $row['name'] }}

                                @if ($row['active'])
                                    <x-ui.badge variant="brand" size="sm">{{ __('limits.override.active_now') }}</x-ui.badge>
                                @endif
                            </span>
                            <span class="block truncate text-caption text-ink-subtle">{{ $row['model']->reason }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell :numeric="true" align="start">{{ Format::date($row['model']->period_start, 'short') }}</x-ui.table.cell>
                        <x-ui.table.cell :numeric="true" align="start">{{ Format::date($row['model']->period_end, 'short') }}</x-ui.table.cell>

                        @foreach (['min_limit', 'max_limit'] as $figure)
                            <x-ui.table.cell align="end" :numeric="true">
                                @if ($row['model']->{$figure} === null)
                                    <span class="text-ink-subtle">{{ __('limits.override.as_is') }}</span>
                                @else
                                    {{ money($row['model']->{$figure}) }}
                                @endif
                            </x-ui.table.cell>
                        @endforeach

                        @if ($manages)
                            <x-ui.table.cell align="end">
                                <span class="flex flex-wrap items-center justify-end gap-1">
                                    <x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $row['model']->id }})">{{ __('common.actions.edit') }}</x-ui.button>
                                    <x-ui.button size="sm" variant="ghost" icon="trash-2"
                                                 wire:click="remove({{ $row['model']->id }})"
                                                 wire:confirm="{{ __('limits.override.confirm_delete', ['name' => $row['name']]) }}">
                                        {{ __('common.actions.delete') }}
                                    </x-ui.button>
                                </span>
                            </x-ui.table.cell>
                        @endif
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="6">
                            <x-ui.empty-state icon="calendar" :title="__('limits.override.empty')" class="border-0" />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
        </div>
    </x-ui.card>

    @if ($manages)
        <x-ui.drawer :name="Overrides::DIALOG"
                     :title="__($overrideId === null ? 'limits.override.create' : 'limits.override.edit')"
                     :description="__('limits.override.how')"
                     width="md">
            <form wire:submit="save" id="limit-override-form" class="space-y-6">
                <x-ui.select id="limit-override-category"
                             :label="__('expenses.fields.category')"
                             :options="$categories"
                             :selected="$expense_category_id"
                             :placeholder="__('income.form.choose')"
                             :required="true"
                             :error="$errors->first('expense_category_id')"
                             wire:model="expense_category_id" />

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.date-picker id="limit-override-from"
                                      :label="__('limits.override.from')"
                                      :value="$period_start"
                                      :required="true"
                                      :error="$errors->first('period_start')"
                                      wire:model="period_start" />

                    <x-ui.date-picker id="limit-override-to"
                                      :label="__('limits.override.to')"
                                      :value="$period_end"
                                      :required="true"
                                      :error="$errors->first('period_end')"
                                      wire:model="period_end" />
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.money-input id="limit-override-min"
                                      :label="__('limits.fields.min')"
                                      :error="$errors->first('min_limit')"
                                      wire:model="min_limit" />

                    <x-ui.money-input id="limit-override-max"
                                      :label="__('limits.fields.max')"
                                      :error="$errors->first('max_limit')"
                                      wire:model="max_limit" />
                </div>

                <x-ui.input id="limit-override-reason"
                            :label="__('limits.override.reason')"
                            :error="$errors->first('reason')"
                            wire:model="reason" />
            </form>

            <x-slot:footer>
                <x-dialog-actions form="limit-override-form" />
            </x-slot:footer>
        </x-ui.drawer>
    @endif
</div>
