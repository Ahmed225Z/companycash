{{--
    The channels clients come from, with how many came from each.

    The count is what makes the row readable as a decision: the channel
    with nothing behind it is the one nobody is coming from, and it is
    also the only one the delete is offered on — a channel with clients is
    the denominator of a cost per client in section 10, so it is switched
    off instead, which the refusal behind the card says in words.
--}}
@php
    use App\Support\Format;

    $columns = [
        'source' => '',
        'clients' => 'md:w-32',
        'actions' => 'md:w-40',
    ];
@endphp

<div>
    <x-ui.card :title="__('clients.sources.title')" icon="share-2">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">{{ __('clients.sources.subtitle') }}</p>

            <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="create">
                {{ __('clients.sources.actions.create') }}
            </x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column :class="$columns['source']">
                        {{ __('clients.sources.columns.source') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['clients']" align="end" :numeric="true">
                        {{ __('clients.sources.columns.clients') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['actions']" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @foreach ($sources as $source)
                    <x-ui.table.row wire:key="client-source-{{ $source->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $source->name }}

                                @unless ($source->is_active)
                                    <x-ui.badge size="sm" variant="neutral">
                                        {{ __('base_data.state.inactive') }}
                                    </x-ui.badge>
                                @endunless
                            </span>
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['clients']" align="end" :numeric="true">
                            @if ($source->clients_count === 0)
                                <span class="text-caption text-ink-subtle">{{ __('clients.sources.no_clients') }}</span>
                            @else
                                {{ Format::number($source->clients_count) }}
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['actions']" align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="pencil"
                                             wire:click="edit({{ $source->id }})">
                                    {{ __('common.actions.edit') }}
                                </x-ui.button>

                                @if ($source->clients_count === 0)
                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="trash-2"
                                                 wire:click="remove({{ $source->id }})"
                                                 wire:confirm="{{ __('clients.sources.confirm_delete', ['name' => $source->name]) }}">
                                        {{ __('common.actions.delete') }}
                                    </x-ui.button>
                                @endif
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </div>
    </x-ui.card>

    <x-ui.drawer :name="\App\Livewire\Clients\Sources::DIALOG"
                 :title="$heading"
                 :description="__('clients.sources.form.subtitle')"
                 width="sm">
        <form wire:submit="save" id="client-source-form" class="space-y-6">
            <x-ui.input id="client-source-form-name-ar"
                        :label="__('base_data.fields.name_ar')"
                        :required="true"
                        :error="$errors->first('name_ar')"
                        wire:model="name_ar" />

            <x-ui.input id="client-source-form-name-en"
                        dir="ltr"
                        :label="__('base_data.fields.name_en')"
                        :required="true"
                        :error="$errors->first('name_en')"
                        wire:model="name_en" />

            <x-ui.select id="client-source-form-category"
                         :label="__('clients.sources.fields.category')"
                         :hint="__('clients.sources.hints.category')"
                         :options="$categories"
                         :selected="$expense_category_id"
                         :placeholder="__('common.labels.none')"
                         :error="$errors->first('expense_category_id')"
                         wire:model="expense_category_id" />

            <x-ui.toggle id="client-source-form-active"
                         :label="__('base_data.fields.is_active')"
                         :description="__('clients.sources.hints.is_active')"
                         :checked="$is_active"
                         wire:model="is_active" />
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="client-source-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
