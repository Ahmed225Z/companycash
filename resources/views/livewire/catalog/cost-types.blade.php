{{--
    The kinds of direct cost, and which services each one belongs to.

    A type with no service beside it is offered on every service — which
    is what the row called "other" is for — so the cell says that in words
    rather than leaving a blank to be read as an omission.
--}}
@php
    $columns = [
        'type' => '',
        'services' => '',
        'actions' => 'md:w-40',
    ];
@endphp

<div>
    <x-ui.card :title="__('base_data.cost_types.title')" icon="receipt">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">{{ __('base_data.cost_types.subtitle') }}</p>

            <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="create">
                {{ __('base_data.cost_types.actions.create') }}
            </x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column :class="$columns['type']">
                        {{ __('base_data.cost_types.columns.type') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['services']">
                        {{ __('base_data.cost_types.fields.services') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['actions']" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @foreach ($types as $type)
                    <x-ui.table.row wire:key="cost-type-{{ $type->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $type->name }}

                                @unless ($type->is_active)
                                    <x-ui.badge size="sm" variant="neutral">
                                        {{ __('base_data.state.inactive') }}
                                    </x-ui.badge>
                                @endunless
                            </span>
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['services']" :muted="true">
                            @if ($type->services->isEmpty())
                                {{ __('base_data.cost_types.every_service') }}
                            @else
                                <span class="flex flex-wrap gap-1">
                                    @foreach ($type->services as $service)
                                        <x-ui.badge size="sm" variant="neutral">{{ $service->name }}</x-ui.badge>
                                    @endforeach
                                </span>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['actions']" align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="pencil"
                                             wire:click="edit({{ $type->id }})">
                                    {{ __('common.actions.edit') }}
                                </x-ui.button>

                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="trash-2"
                                             wire:click="remove({{ $type->id }})"
                                             wire:confirm="{{ __('base_data.cost_types.confirm_delete', ['name' => $type->name]) }}">
                                    {{ __('common.actions.delete') }}
                                </x-ui.button>
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </div>
    </x-ui.card>

    <x-ui.drawer :name="\App\Livewire\Catalog\CostTypes::DIALOG"
                 :title="$heading"
                 :description="__('base_data.cost_types.form.subtitle')"
                 width="sm">
        <form wire:submit="save" id="cost-type-form" class="space-y-6">
            <x-ui.input id="cost-type-form-name-ar"
                        :label="__('base_data.fields.name_ar')"
                        :required="true"
                        :error="$errors->first('name_ar')"
                        wire:model="name_ar" />

            <x-ui.input id="cost-type-form-name-en"
                        dir="ltr"
                        :label="__('base_data.fields.name_en')"
                        :required="true"
                        :error="$errors->first('name_en')"
                        wire:model="name_en" />

            <x-ui.field :label="__('base_data.cost_types.fields.services')"
                        :hint="__('base_data.cost_types.hints.services')"
                        :error="$errors->first('services')">
                <div class="space-y-3">
                    @foreach ($offered as $service)
                        <x-ui.toggle id="cost-type-form-service-{{ $service->id }}"
                                     :label="$service->name"
                                     :value="(string) $service->id"
                                     :checked="in_array((string) $service->id, $services, true)"
                                     wire:model="services" />
                    @endforeach
                </div>
            </x-ui.field>

            <x-ui.toggle id="cost-type-form-active"
                         :label="__('base_data.fields.is_active')"
                         :description="__('base_data.cost_types.hints.is_active')"
                         :checked="$is_active"
                         wire:model="is_active" />
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="cost-type-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
