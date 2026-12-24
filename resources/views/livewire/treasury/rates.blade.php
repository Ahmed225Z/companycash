{{--
    What each foreign currency was last worth, and when.

    One row per currency: the newest rate recorded for it. The list is a
    record and not a rate table the system computes from — every movement
    keeps the rate it was entered with (section 2, principle 6) — so what
    changes here is only what the next movement is offered.
--}}
@php
    use App\Support\Format;

    $columns = [
        'currency' => '',
        'rate' => 'md:w-40',
        'date' => 'md:w-40',
        'actions' => 'md:w-40',
    ];
@endphp

<div>
    <x-ui.card :title="__('base_data.rates.title')" icon="arrow-right-left">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">
                {{ __('base_data.rates.subtitle', ['currency' => Format::currencySymbol($base)]) }}
            </p>

            <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="create">
                {{ __('base_data.rates.actions.create') }}
            </x-ui.button>
        </div>

        <div class="mt-4">
            @if ($rates->isEmpty())
                <x-ui.empty-state icon="arrow-right-left"
                                  :title="__('base_data.rates.empty.title')"
                                  :description="__('base_data.rates.empty.body')" />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <x-ui.table.column :class="$columns['currency']">
                            {{ __('base_data.rates.fields.currency') }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['rate']" align="end" :numeric="true">
                            {{ __('base_data.rates.fields.rate') }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['date']">
                            {{ __('base_data.rates.fields.date') }}
                        </x-ui.table.column>

                        <x-ui.table.column :class="$columns['actions']" align="end">
                            <span class="sr-only">{{ __('common.labels.actions') }}</span>
                        </x-ui.table.column>
                    </x-slot:head>

                    @foreach ($rates as $rate)
                        <x-ui.table.row wire:key="exchange-rate-{{ $rate->id }}">
                            <x-ui.table.cell>
                                <span class="block truncate text-body">
                                    {{ Format::currencySymbol($rate->currency) }}
                                </span>

                                <span class="block truncate text-caption text-ink-subtle" dir="ltr">
                                    {{ $rate->currency }}
                                </span>
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['rate']" align="end" :numeric="true">
                                {{ Format::number($rate->rate, 4) }}
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['date']" :muted="true">
                                {{ Format::date($rate->rate_date) }}
                            </x-ui.table.cell>

                            <x-ui.table.cell :class="$columns['actions']" align="end">
                                <span class="flex flex-wrap items-center justify-end gap-1">
                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="pencil"
                                                 wire:click="edit({{ $rate->id }})">
                                        {{ __('base_data.rates.actions.correct') }}
                                    </x-ui.button>

                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="trash-2"
                                                 wire:click="remove({{ $rate->id }})"
                                                 wire:confirm="{{ __('base_data.rates.confirm_delete', ['currency' => $rate->currency]) }}">
                                        {{ __('common.actions.delete') }}
                                    </x-ui.button>
                                </span>
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </div>
    </x-ui.card>

    <x-ui.drawer :name="\App\Livewire\Treasury\Rates::DIALOG"
                 :title="__('base_data.rates.form.title')"
                 :description="__('base_data.rates.form.subtitle')"
                 width="sm">
        <form wire:submit="save" id="exchange-rate-form" class="space-y-6">
            <x-ui.select id="exchange-rate-form-currency"
                         :label="__('base_data.rates.fields.currency')"
                         :options="$currencies"
                         :selected="$currency"
                         :required="true"
                         :error="$errors->first('currency')"
                         wire:model="currency" />

            <x-ui.input id="exchange-rate-form-rate"
                        type="number"
                        step="0.0001"
                        min="0"
                        dir="ltr"
                        :label="__('base_data.rates.fields.rate')"
                        :required="true"
                        :hint="__('base_data.rates.hints.rate', ['currency' => Format::currencySymbol($base)])"
                        :error="$errors->first('rate')"
                        wire:model="rate" />

            <x-ui.date-picker id="exchange-rate-form-date"
                              :label="__('base_data.rates.fields.date')"
                              :value="$rate_date"
                              :required="true"
                              :hint="__('base_data.rates.hints.date')"
                              :error="$errors->first('rate_date')"
                              wire:model="rate_date" />
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="exchange-rate-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
