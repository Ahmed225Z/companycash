{{--
    What is owed, oldest first, with the three ages of §7 above it.
--}}
@php
    use App\Domain\Receivables\Enums\ReceivableStatus;
    use App\Livewire\Receivables\Table;
    use App\Support\Format;
@endphp

<div class="space-y-6">
    @if ($overdue['count'] > 0)
        <x-ui.alert-banner variant="warning">
            {{ __('receivables.overdue', ['count' => Format::number($overdue['count']), 'total' => money($overdue['total']), 'days' => Format::number($days)]) }}
        </x-ui.alert-banner>
    @endif

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($ages as $age => $total)
            <x-ui.stat-card :label="__('receivables.ages.'.$age)" :value="$total" icon="calendar" :money="true" />
        @endforeach
    </div>

    <x-ui.card>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="grid flex-1 gap-3 sm:max-w-xl sm:grid-cols-2">
                <x-ui.input id="receivables-search" icon="search" :label="__('common.actions.search')" wire:model.live.debounce.300ms="search" />
                <x-ui.select id="receivables-status"
                             :label="__('receivables.fields.status')"
                             :options="$statuses"
                             :selected="$status"
                             :placeholder="__('receivables.all')"
                             wire:model.live="status" />
            </div>

            <x-ui.button icon="plus" wire:click="create">{{ __('receivables.actions.create') }}</x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table :wire="true">
                <x-slot:head>
                    <x-ui.table.column class="md:w-36">{{ __('receivables.fields.due_at') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('income.fields.client') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36" align="end">{{ __('receivables.fields.amount') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36" align="end">{{ __('receivables.fields.remaining') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-56" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @forelse ($receivables as $receivable)
                    @php($open = $receivable->status === ReceivableStatus::Open)

                    <x-ui.table.row wire:key="receivable-{{ $receivable->id }}">
                        <x-ui.table.cell :numeric="true" align="start">
                            {{ Format::date($receivable->due_at, 'short') }}

                            @if ($open && $receivable->daysLate() > 0)
                                <span @class(['block text-caption text-ink-subtle', 'text-danger-ink' => $receivable->isOverdue($days)])>
                                    {{ __('receivables.late', ['days' => Format::number($receivable->daysLate())]) }}
                                </span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $receivable->client?->name }}
                                <x-ui.badge size="sm" :variant="$receivable->status->variant()">{{ $receivable->status->label() }}</x-ui.badge>

                                @if ($receivable->is_imported)
                                    <x-ui.badge size="sm" variant="neutral">{{ __('imports.mark') }}</x-ui.badge>
                                @endif
                            </span>
                            <span class="block truncate text-caption text-ink-subtle">
                                {{ implode(' · ', array_filter([$receivable->service?->name, $receivable->description])) }}
                            </span>
                        </x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true">
                            {{ money($receivable->amount_egp) }}

                            @if ($receivable->currency !== $base)
                                <span class="block text-caption text-ink-subtle">{{ money($receivable->amount, $receivable->currency) }}</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true">{{ money($receivable->remaining()) }}</x-ui.table.cell>
                        <x-ui.table.cell align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                @if ($receivable->status !== ReceivableStatus::Paid)
                                    <x-ui.button size="sm" variant="secondary" icon="hand-coins"
                                                 wire:click="$dispatch('income-collect', { receivable: {{ $receivable->id }} })">
                                        {{ __('receivables.actions.collect') }}
                                    </x-ui.button>
                                @endif

                                @if ($mayWriteOff && $receivable->status === ReceivableStatus::BadDebt)
                                    <x-ui.button size="sm" variant="ghost" icon="rotate-ccw"
                                                 wire:click="undoWriteOff({{ $receivable->id }})"
                                                 wire:confirm="{{ __('receivables.confirm_undo') }}">
                                        {{ __('receivables.actions.undo') }}
                                    </x-ui.button>
                                @endif

                                @if ($open)
                                    <x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $receivable->id }})">{{ __('common.actions.edit') }}</x-ui.button>

                                    @if ($mayWriteOff)
                                        <x-ui.button size="sm" variant="ghost" icon="x"
                                                     wire:click="writeOff({{ $receivable->id }})"
                                                     wire:confirm="{{ __('receivables.confirm_write_off', ['client' => $receivable->client?->name, 'amount' => money($receivable->remaining())]) }}">
                                            {{ __('receivables.actions.write_off') }}
                                        </x-ui.button>
                                    @endif

                                    <x-ui.button size="sm" variant="ghost" icon="trash-2"
                                                 wire:click="remove({{ $receivable->id }})"
                                                 wire:confirm="{{ __('receivables.confirm_delete', ['description' => $receivable->description]) }}">
                                        {{ __('common.actions.delete') }}
                                    </x-ui.button>
                                @endif
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5">
                            <x-ui.empty-state icon="check" :title="__('receivables.empty')" class="border-0" />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            <x-ui.pagination :paginator="$receivables" :wire="true" />
        </div>
    </x-ui.card>

    <x-ui.drawer :name="Table::DIALOG"
                 :title="__($receivableId === null ? 'receivables.actions.create' : 'receivables.actions.edit')"
                 :description="__('receivables.form.subtitle')"
                 width="md">
        <form wire:submit="save" id="receivable-form" class="space-y-6">
            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.select id="receivable-form-client"
                             :label="__('income.fields.client')"
                             :options="$clients"
                             :selected="$client_id"
                             :placeholder="__('income.form.choose')"
                             :required="true"
                             :error="$errors->first('client_id')"
                             wire:model="client_id" />

                <x-ui.select id="receivable-form-service"
                             :label="__('income.fields.service')"
                             :options="$services"
                             :selected="$service_id"
                             :placeholder="__('common.labels.none')"
                             :error="$errors->first('service_id')"
                             wire:model="service_id" />
            </div>

            <x-ui.input id="receivable-form-description"
                        :label="__('income.fields.description')"
                        :required="true"
                        :error="$errors->first('description')"
                        wire:model="description" />

            <x-ui.date-picker id="receivable-form-due"
                              :label="__('receivables.fields.due_at')"
                              :value="$due_at"
                              :required="true"
                              :error="$errors->first('due_at')"
                              wire:model="due_at" />

            <x-money-fields id="receivable-form"
                            :label="__('receivables.fields.amount')"
                            :currency="$currency"
                            :currencies="$currencies"
                            :base="$base" />
        </form>

        <x-slot:footer>
            <x-dialog-actions form="receivable-form" />
        </x-slot:footer>
    </x-ui.drawer>
</div>
