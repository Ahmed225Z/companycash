{{--
    Four kinds of movement in one list, and the sum §8 asks for above it.
    The sum is the report's own (NetPosition), as of today.
--}}
@php
    use App\Livewire\Capital\Movements;
    use App\Support\Format;
@endphp

<div class="space-y-6">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat-card :label="__('capital.position.deposits')" :value="$position['deposits']" icon="banknote" :money="true" />
        <x-ui.stat-card :label="__('capital.position.profit')" :value="$position['profit']" icon="trending-up" :money="true" />
        <x-ui.stat-card :label="__('capital.position.withdrawals')" :value="$position['withdrawals']" icon="wallet" :money="true" />
        <x-ui.stat-card :label="__('capital.position.position')" :value="$position['position']" icon="briefcase" :money="true" />
    </div>

    <x-ui.card>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <x-ui.select id="capital-filter"
                         :label="__('capital.fields.type')"
                         :options="$types"
                         :selected="$filter"
                         :placeholder="__('capital.all')"
                         wire:model.live="filter" />

            <x-ui.button icon="plus" wire:click="create">{{ __('capital.actions.create') }}</x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table :wire="true">
                <x-slot:head>
                    <x-ui.table.column class="md:w-32">{{ __('capital.fields.date') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-32">{{ __('capital.fields.type') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('capital.fields.description') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-40" align="end">{{ __('receivables.fields.amount') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-40" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @forelse ($movements as $movement)
                    <x-ui.table.row wire:key="capital-{{ $movement->id }}">
                        <x-ui.table.cell :numeric="true" align="start">{{ Format::date($movement->moved_at, 'short') }}</x-ui.table.cell>
                        <x-ui.table.cell>
                            <x-ui.badge :variant="$movement->type->comesIn() ? 'success' : 'warning'">{{ $movement->type->label() }}</x-ui.badge>
                        </x-ui.table.cell>
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $movement->description }}

                                @if ($movement->is_imported)
                                    <x-ui.badge size="sm" variant="neutral">{{ __('imports.mark') }}</x-ui.badge>
                                @endif
                            </span>
                            <span class="block truncate text-caption text-ink-subtle">
                                {{ implode(' · ', array_filter([$movement->party, $movement->department?->name, $movement->account?->name])) }}
                            </span>
                        </x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true">
                            {{ money($movement->amount_egp) }}

                            @if ($movement->currency !== $base)
                                <span class="block text-caption text-ink-subtle">{{ money($movement->amount, $movement->currency) }}</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                <x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $movement->id }})">{{ __('common.actions.edit') }}</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" icon="trash-2" wire:click="remove({{ $movement->id }})">{{ __('common.actions.delete') }}</x-ui.button>
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5">
                            <x-ui.empty-state icon="briefcase" :title="__('capital.empty')" class="border-0" />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            <x-ui.pagination :paginator="$movements" :wire="true" />
        </div>
    </x-ui.card>

    <x-ui.drawer :name="Movements::DIALOG"
                 :title="__($movementId === null ? 'capital.actions.create' : 'capital.actions.edit')"
                 :description="__('capital.form.subtitle')"
                 width="md">
        <form wire:submit="save" id="capital-form" class="space-y-6">
            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.select id="capital-form-type"
                             :label="__('capital.fields.type')"
                             :options="$types"
                             :selected="$type"
                             :required="true"
                             :error="$errors->first('type')"
                             wire:model.live="type" />

                <x-ui.date-picker id="capital-form-date"
                                  :label="__('capital.fields.date')"
                                  :value="$moved_at"
                                  :required="true"
                                  :error="$errors->first('moved_at')"
                                  wire:model.live="moved_at" />
            </div>

            <x-ui.input id="capital-form-party"
                        :label="__($isAsset ? 'capital.fields.asset' : 'capital.fields.party')"
                        :error="$errors->first('party')"
                        wire:model="party" />

            <x-ui.input id="capital-form-description"
                        :label="__('capital.fields.description')"
                        :required="true"
                        :error="$errors->first('description')"
                        wire:model="description" />

            <x-money-fields id="capital-form"
                            :label="__('receivables.fields.amount')"
                            :currency="$currency"
                            :currencies="$currencies"
                            :base="$base" />

            <x-ui.select id="capital-form-account"
                         :label="__('capital.fields.account')"
                         :options="$accounts"
                         :selected="$account_id"
                         :hint="__('capital.hints.account')"
                         :error="$errors->first('account_id')"
                         wire:model="account_id" />

            @if ($isAsset)
                <x-ui.select id="capital-form-department"
                             :label="__('expenses.fields.department')"
                             :options="$departments"
                             :selected="$department_id"
                             :placeholder="__('common.labels.none')"
                             :error="$errors->first('department_id')"
                             wire:model="department_id" />
            @endif

            @if ($asksReason)
                <x-ui.textarea id="capital-form-reason"
                               :label="__('periods.reason.label')"
                               :hint="__('periods.reason.hint')"
                               :rows="2"
                               :required="true"
                               :error="$errors->first('reason')"
                               wire:model="reason" />
            @endif
        </form>

        <x-slot:footer>
            <x-dialog-actions form="capital-form" />
        </x-slot:footer>
    </x-ui.drawer>

    <x-ui.modal :name="Movements::DELETE_DIALOG" :title="__('capital.delete.title')" :description="__('capital.delete.description')" size="md">
        @if ($asksReason)
            <x-ui.textarea id="capital-delete-reason"
                           :label="__('periods.reason.label')"
                           :rows="2"
                           :required="true"
                           :error="$errors->first('reason')"
                           wire:model="reason" />
        @endif

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>{{ __('common.actions.cancel') }}</x-ui.button>
            <x-ui.button variant="danger" icon="trash-2" wire:click="confirmRemove" wire:loading.attr="disabled">{{ __('common.actions.delete') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
