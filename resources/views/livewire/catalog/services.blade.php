{{--
    The services, the team behind each one, and the tax on its revenue.

    The rate is read-only for anybody who is not the manager: row 5 of the
    matrix gives the office manager the services, and row 8 keeps the taxes
    with the manager. The save behind this card drops the field for the
    same reason, because a field a screen did not draw is a field a
    request can still carry.
--}}
@php
    use App\Support\Format;

    $columns = [
        'service' => '',
        'department' => 'md:w-40',
        'tax' => 'md:w-32',
        'actions' => 'md:w-40',
    ];
@endphp

<div>
    <x-ui.card :title="__('base_data.services.title')" icon="tag">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">{{ __('base_data.services.subtitle') }}</p>

            <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="create">
                {{ __('base_data.services.actions.create') }}
            </x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column :class="$columns['service']">
                        {{ __('base_data.services.columns.service') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['department']">
                        {{ __('base_data.services.fields.department') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['tax']" align="end" :numeric="true">
                        {{ __('base_data.services.fields.tax_rate') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['actions']" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @foreach ($services as $service)
                    <x-ui.table.row wire:key="service-{{ $service->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $service->name }}

                                @unless ($service->is_active)
                                    <x-ui.badge size="sm" variant="neutral">
                                        {{ __('base_data.state.inactive') }}
                                    </x-ui.badge>
                                @endunless
                            </span>

                            <span class="block truncate text-caption text-ink-subtle" dir="ltr">
                                {{ $service->code }}
                            </span>

                            {{-- §6-أ's cost equation, said only where it
                                 is not the plain one: a cost multiplied
                                 by 1.1742 is a figure somebody has to be
                                 able to see the reason for. --}}
                            @if ($service->net_rule->multiplies())
                                <span class="block truncate text-caption text-ink-subtle">
                                    {{ $service->net_rule->label() }}
                                </span>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['department']" :muted="true">
                            {{ $service->department?->name ?? __('common.labels.none') }}
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['tax']" align="end" :numeric="true">
                            @php($line = $taxes_in_force[$service->id] ?? null)

                            {{ Format::percent($line['value'] ?? 0) }}

                            {{-- Since when, because a rate without its
                                 date is a figure nobody can check (P12.8). --}}
                            @if ($line !== null)
                                <span class="block text-caption text-ink-subtle">
                                    {{ __('base_data.services.since', ['date' => Format::date($line['from'])]) }}
                                </span>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['actions']" align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="pencil"
                                             wire:click="edit({{ $service->id }})">
                                    {{ __('common.actions.edit') }}
                                </x-ui.button>

                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="trash-2"
                                             wire:click="remove({{ $service->id }})"
                                             wire:confirm="{{ __('base_data.services.confirm_delete', ['name' => $service->name]) }}">
                                    {{ __('common.actions.delete') }}
                                </x-ui.button>
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </div>
    </x-ui.card>

    <x-ui.drawer :name="\App\Livewire\Catalog\Services::DIALOG"
                 :title="$heading"
                 :description="__('base_data.services.form.subtitle')"
                 width="sm">
        <form wire:submit="save" id="service-form" class="space-y-6">
            <x-ui.input id="service-form-name-ar"
                        :label="__('base_data.fields.name_ar')"
                        :required="true"
                        :error="$errors->first('name_ar')"
                        wire:model="name_ar" />

            <x-ui.input id="service-form-name-en"
                        dir="ltr"
                        :label="__('base_data.fields.name_en')"
                        :required="true"
                        :error="$errors->first('name_en')"
                        wire:model="name_en" />

            <x-ui.select id="service-form-department"
                         :label="__('base_data.services.fields.department')"
                         :options="$departments"
                         :selected="$department_id"
                         :required="true"
                         :hint="__('base_data.services.hints.department')"
                         :error="$errors->first('department_id')"
                         wire:model="department_id" />

            <x-ui.select id="service-form-net-rule"
                         :label="__('base_data.services.fields.net_rule')"
                         :options="$rules"
                         :selected="$net_rule"
                         :required="true"
                         :disabled="! $taxes"
                         :hint="__($taxes ? 'base_data.services.hints.net_rule' : 'base_data.services.hints.net_rule_locked')"
                         :error="$errors->first('net_rule')"
                         wire:model="net_rule" />

            <div class="grid gap-4 md:grid-cols-2">
                <x-ui.input id="service-form-tax"
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            :label="__('base_data.services.fields.tax_rate')"
                            :disabled="! $taxes"
                            :hint="__($taxes ? 'base_data.services.hints.tax_rate' : 'base_data.services.hints.tax_rate_locked')"
                            :error="$errors->first('tax_on_revenue_rate')"
                            wire:model="tax_on_revenue_rate" />

                <x-ui.date-picker id="service-form-tax-from"
                                  :label="__('base_data.services.fields.tax_from')"
                                  :value="$tax_from"
                                  :disabled="! $taxes"
                                  :hint="__('base_data.services.hints.tax_from')"
                                  :error="$errors->first('tax_from')"
                                  wire:model="tax_from" />
            </div>

            <x-ui.toggle id="service-form-recurring"
                         :label="__('base_data.services.fields.is_recurring')"
                         :description="__('base_data.services.hints.is_recurring')"
                         :checked="$is_recurring"
                         wire:model="is_recurring" />

            <x-ui.toggle id="service-form-active"
                         :label="__('base_data.fields.is_active')"
                         :description="__('base_data.services.hints.is_active')"
                         :checked="$is_active"
                         wire:model="is_active" />
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="service-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
