{{--
    Two lists and one verb. Oldest first: the one that has waited longest
    is the one holding a month open.
--}}
@php
    use App\Support\Format;
@endphp

<div class="space-y-6">
    @if ($elsewhere > 0)
        <x-ui.alert-banner variant="info" icon="info">
            {{ trans_choice('approvals.elsewhere', $elsewhere, ['count' => Format::number($elsewhere)]) }}
        </x-ui.alert-banner>
    @endif

    <x-ui.card :title="__('approvals.income')">
        <x-ui.table :wire="true">
            <x-slot:head>
                <x-ui.table.column class="md:w-32">{{ __('approvals.columns.date') }}</x-ui.table.column>
                <x-ui.table.column>{{ __('approvals.columns.movement') }}</x-ui.table.column>
                <x-ui.table.column class="md:w-40">{{ __('approvals.columns.recorded_by') }}</x-ui.table.column>
                <x-ui.table.column class="md:w-40" align="end">{{ __('approvals.columns.amount') }}</x-ui.table.column>
                <x-ui.table.column class="md:w-32" align="end">
                    <span class="sr-only">{{ __('common.labels.actions') }}</span>
                </x-ui.table.column>
            </x-slot:head>

            @forelse ($income as $entry)
                <x-ui.table.row wire:key="approve-income-{{ $entry->id }}">
                    <x-ui.table.cell :numeric="true" align="start">{{ Format::date($entry->collected_at, 'short') }}</x-ui.table.cell>
                    <x-ui.table.cell>
                        <span class="block truncate text-body">{{ $entry->client?->name }}</span>
                        <span class="block truncate text-caption text-ink-subtle">{{ $entry->service?->name }} · {{ $entry->description }}</span>
                    </x-ui.table.cell>
                    <x-ui.table.cell :muted="true">{{ $entry->creator?->name ?? __('common.labels.none') }}</x-ui.table.cell>
                    <x-ui.table.cell align="end" :numeric="true">
                        {{ money($entry->amount_egp) }}
                        <span class="block text-caption text-ink-subtle">{{ __('approvals.net', ['net' => money($entry->net_egp)]) }}</span>
                    </x-ui.table.cell>
                    <x-ui.table.cell align="end">
                        <x-ui.button size="sm" variant="secondary" icon="check"
                                     wire:click="approveIncome({{ $entry->id }})"
                                     wire:confirm="{{ __('income.confirm_approve', ['amount' => money($entry->amount_egp)]) }}">
                            {{ __('income.actions.approve') }}
                        </x-ui.button>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row>
                    <x-ui.table.cell colspan="5">
                        <x-ui.empty-state icon="check" :title="__('approvals.empty.income')" class="border-0" />
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforelse
        </x-ui.table>

        <x-ui.pagination :paginator="$income" :wire="true" />
    </x-ui.card>

    <x-ui.card :title="__('approvals.expenses')">
        <x-ui.table :wire="true">
            <x-slot:head>
                <x-ui.table.column class="md:w-32">{{ __('approvals.columns.date') }}</x-ui.table.column>
                <x-ui.table.column>{{ __('approvals.columns.movement') }}</x-ui.table.column>
                <x-ui.table.column class="md:w-40">{{ __('approvals.columns.recorded_by') }}</x-ui.table.column>
                <x-ui.table.column class="md:w-40" align="end">{{ __('approvals.columns.amount') }}</x-ui.table.column>
                <x-ui.table.column class="md:w-32" align="end">
                    <span class="sr-only">{{ __('common.labels.actions') }}</span>
                </x-ui.table.column>
            </x-slot:head>

            @forelse ($expenses as $expense)
                <x-ui.table.row wire:key="approve-expense-{{ $expense->id }}">
                    <x-ui.table.cell :numeric="true" align="start">{{ Format::date($expense->spent_at, 'short') }}</x-ui.table.cell>
                    <x-ui.table.cell>
                        <span class="block truncate text-body">{{ $expense->category?->name }}</span>
                        <span class="block truncate text-caption text-ink-subtle">
                            {{ implode(' · ', array_filter([$expense->title, $expense->beneficiary, $expense->account?->name])) }}
                        </span>
                    </x-ui.table.cell>
                    <x-ui.table.cell :muted="true">{{ $expense->creator?->name ?? __('common.labels.none') }}</x-ui.table.cell>
                    <x-ui.table.cell align="end" :numeric="true">{{ money($expense->amount, $expense->currency) }}</x-ui.table.cell>
                    <x-ui.table.cell align="end">
                        <x-ui.button size="sm" variant="secondary" icon="check"
                                     wire:click="approveExpense({{ $expense->id }})"
                                     wire:confirm="{{ __('expenses.confirm_approve', ['amount' => money($expense->amount, $expense->currency)]) }}">
                            {{ __('income.actions.approve') }}
                        </x-ui.button>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row>
                    <x-ui.table.cell colspan="5">
                        <x-ui.empty-state icon="check" :title="__('approvals.empty.expenses')" class="border-0" />
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforelse
        </x-ui.table>

        <x-ui.pagination :paginator="$expenses" :wire="true" />
    </x-ui.card>
</div>
