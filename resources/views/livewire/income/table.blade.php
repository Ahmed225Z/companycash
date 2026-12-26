{{--
    The collections, a page at a time.

    A row says what the next question about it needs: when, from whom and
    for what, under which service, what was paid (in its own currency and
    in pounds), and the net the engine stored. The edit and the delete are
    drawn only where the policy allows them.
--}}
@php
    use App\Domain\Approvals\Enums\ApprovalStatus;
    use App\Domain\Periods\Models\PeriodLock;
    use App\Support\Format;

    $columns = [
        'date' => 'md:w-28',
        'movement' => '',
        'service' => 'md:w-36',
        'collected' => 'md:w-40',
        'net' => 'md:w-36',
        'actions' => 'md:w-32',
    ];
@endphp

<div class="space-y-4">
    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-56 flex-1">
                <x-ui.input type="search"
                            id="income-search"
                            icon="search"
                            :label="__('common.actions.search')"
                            :placeholder="__('income.filters.search')"
                            wire:model.live.debounce.300ms="search" />
            </div>

            <x-ui.select id="income-service"
                         class="w-48"
                         :label="__('income.fields.service')"
                         :options="$services"
                         :selected="$service"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="service" />

            <x-ui.select id="income-status"
                         class="w-44"
                         :label="__('income.fields.status')"
                         :options="$statuses"
                         :selected="$status"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="status" />

            <x-ui.button variant="primary" icon="plus" wire:click="create">
                {{ __('income.actions.create') }}
            </x-ui.button>
        </div>

        <p class="mt-3 text-caption text-ink-subtle" data-numeric>
            {{ trans_choice('income.count', $entries->total(), ['count' => Format::number($entries->total())]) }}
            —
            {{ __('income.totals', [
                'amount' => money($totals->amount),
                'costs' => money($totals->costs),
                'net' => money($totals->net),
            ]) }}
        </p>

        @if ($waiting->entries > 0)
            <p class="mt-1 text-caption text-warning-ink" data-numeric>
                {{ trans_choice('income.waiting', $waiting->entries, [
                    'count' => Format::number($waiting->entries),
                    'amount' => money($waiting->amount),
                ]) }}
            </p>
        @endif
    </x-ui.card>

    <x-ui.table :wire="true">
        <x-slot:head>
            <x-ui.table.column :class="$columns['date']">{{ __('income.columns.date') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['movement']">{{ __('income.columns.movement') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['service']">{{ __('income.fields.service') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['collected']" align="end">{{ __('income.columns.collected') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['net']" align="end">{{ __('income.columns.net') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @forelse ($entries as $entry)
            <x-ui.table.row wire:key="income-{{ $entry->id }}">
                <x-ui.table.cell :class="$columns['date']" :numeric="true" align="start">
                    {{ Format::date($entry->collected_at, 'short') }}
                </x-ui.table.cell>

                <x-ui.table.cell>
                    <span class="block truncate text-body">{{ $entry->client?->name }}</span>
                    <span class="block truncate text-caption text-ink-subtle">{{ $entry->description }}</span>

                    @if ($entry->status === ApprovalStatus::Draft)
                        <x-ui.badge size="sm" variant="warning" class="mt-1">{{ $entry->status->label() }}</x-ui.badge>
                    @endif

                    @if ($entry->is_imported)
                        <x-ui.badge size="sm" variant="neutral" class="mt-1">{{ __('imports.mark') }}</x-ui.badge>
                    @endif

                    @if (PeriodLock::covers($entry->collected_at))
                        <x-ui.badge size="sm" icon="lock" class="mt-1">{{ __('periods.status.closed') }}</x-ui.badge>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['service']" :muted="true">
                    {{ $entry->service?->name }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['collected']" :numeric="true">
                    {{ money($entry->amount, $entry->currency) }}

                    @if ($entry->currency !== $base)
                        <span class="block text-caption text-ink-subtle">{{ money($entry->amount_egp) }}</span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['net']" :numeric="true">
                    {{ money($entry->net_egp) }}

                    @if ((float) $entry->direct_cost_egp > 0)
                        <span class="block text-caption text-ink-subtle">− {{ money($entry->direct_cost_egp) }}</span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    <span class="flex flex-wrap items-center justify-end gap-1">
                        @if ($entry->attachment_path !== null)
                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="receipt"
                                         :href="route('income.attachment', $entry->id)">
                                <span class="sr-only">{{ __('income.attachment.open') }}</span>
                            </x-ui.button>
                        @endif

                        @can('approve', $entry)
                            <x-ui.button size="sm"
                                         variant="secondary"
                                         icon="check"
                                         wire:click="approve({{ $entry->id }})"
                                         wire:confirm="{{ __('income.confirm_approve', ['amount' => money($entry->amount_egp)]) }}">
                                {{ __('income.actions.approve') }}
                            </x-ui.button>
                        @endcan

                        @can('update', $entry)
                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="pencil"
                                         wire:click="edit({{ $entry->id }})">
                                <span class="sr-only">{{ __('common.actions.edit') }}</span>
                            </x-ui.button>
                        @endcan

                        @can('delete', $entry)
                            @if (PeriodLock::covers($entry->collected_at))
                                {{-- The dialog that asks why is the question here. --}}
                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="trash-2"
                                             wire:click="remove({{ $entry->id }})">
                                    <span class="sr-only">{{ __('common.actions.delete') }}</span>
                                </x-ui.button>
                            @else
                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="trash-2"
                                             wire:click="remove({{ $entry->id }})"
                                             wire:confirm="{{ __('income.confirm_delete') }}">
                                    <span class="sr-only">{{ __('common.actions.delete') }}</span>
                                </x-ui.button>
                            @endif
                        @endcan
                    </span>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="6">
                    @if (filled($search) || filled($service) || filled($status))
                        <x-ui.empty-state icon="search"
                                          :title="__('common.no_results')"
                                          :description="__('income.empty.no_matches')"
                                          class="border-0" />
                    @else
                        <x-ui.empty-state icon="hand-coins"
                                          :title="__('income.empty.title')"
                                          :description="__('income.empty.body')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button icon="plus" wire:click="create">
                                    {{ __('income.actions.create') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>

    @if ($entries->total() > 0)
        <x-ui.pagination :paginator="$entries" :wire="true" />
    @endif

    <x-ui.modal :name="\App\Livewire\Income\Table::DELETE_DIALOG"
                :title="__('common.messages.confirm_delete')"
                :description="__('income.confirm_delete')"
                size="md">
        <x-ui.textarea id="income-delete-reason"
                       :label="__('periods.reason.label')"
                       :hint="__('periods.reason.hint')"
                       :rows="2"
                       :required="true"
                       :error="$errors->first('reason')"
                       wire:model="reason" />

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button variant="danger" icon="trash-2" wire:click="removeWithReason" wire:loading.attr="disabled">
                {{ __('common.actions.delete') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
