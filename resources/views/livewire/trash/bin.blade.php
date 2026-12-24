{{--
    The trash, one tab at a time.

    The tabs are server-driven (`:wire="tab"`), so the panel on screen is
    the only one that was queried — the other side of the screen costs
    nothing until it is asked for.

    Every row says the same four things: what it was, when it went, who
    sent it there, and which ways out it still has. A way out that is
    closed is drawn closed, with the reason next to it rather than behind
    a click that fails.
--}}
@php
    use App\Support\Format;

    $columns = [
        // Widths belong to the table, and on a phone there is none: the
        // rows are cards and every column is a line in them (P10.3).
        'tick' => 'md:w-10',
        'item' => '',
        'deleted' => 'md:w-44',
        'by' => 'md:w-40',
        'actions' => 'md:w-28',
    ];

    $tick = 'size-4 shrink-0 cursor-pointer rounded-control border-line accent-brand-500';
@endphp

<div class="space-y-4">
    <x-ui.tabs name="trash" :tabs="$tabs" :active="$active" wire="tab">
        {{-- What is on screen ------------------------------------------ --}}
        <x-ui.card>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-56 flex-1">
                    <x-ui.input type="search"
                                id="trash-search"
                                icon="search"
                                :label="__('common.actions.search')"
                                :placeholder="__('trash.search')"
                                wire:model.live.debounce.300ms="search" />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-caption text-ink-subtle">
                        {{ __('trash.selected', ['count' => Format::number(count($ticked))]) }}
                    </span>

                    <x-ui.button size="sm"
                                 variant="secondary"
                                 icon="rotate-ccw"
                                 wire:click="restoreSelected"
                                 :disabled="$ticked === []">
                        {{ __('trash.actions.restore_selected') }}
                    </x-ui.button>

                    <x-ui.button size="sm"
                                 variant="danger"
                                 icon="trash-2"
                                 wire:click="confirmPurge"
                                 :disabled="$erasable === []">
                        {{ __('trash.actions.purge_selected') }}
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>

        {{-- The rows ---------------------------------------------------- --}}
        <x-ui.tabs.panel :panel="$active" class="space-y-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column :class="$columns['tick']">
                        <span class="sr-only">{{ __('trash.select_row') }}</span>
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['item']">
                        {{ __('trash.columns.item') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['deleted']">
                        {{ __('common.labels.deleted_at') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['by']">
                        {{ __('trash.columns.deleted_by') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['actions']" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @forelse ($rows as $row)
                    @php $line = $meta[$row->id] @endphp

                    <x-ui.table.row wire:key="trash-{{ $active }}-{{ $row->id }}">
                        <x-ui.table.cell :class="$columns['tick']">
                            <input type="checkbox"
                                   class="{{ $tick }}"
                                   value="{{ $row->id }}"
                                   wire:model.live="selected"
                                   aria-label="{{ __('trash.select_row') }}">
                        </x-ui.table.cell>

                        <x-ui.table.cell>
                            <span class="block truncate text-body">{{ $line['title'] }}</span>

                            @if ($line['detail'] !== '')
                                <span class="block truncate text-caption text-ink-subtle">
                                    {{ $line['detail'] }}
                                </span>
                            @endif

                            {{-- An expense is identified by its figure
                                 more than by anything written on it. --}}
                            @if ($active === 'expenses')
                                <span class="block text-caption text-ink-muted" data-numeric>
                                    {{ money($row->amount, $row->currency) }}
                                    ·
                                    {{ Format::date($row->spent_at, 'short') }}
                                </span>
                            @endif

                            @if ($active === 'income')
                                <span class="block text-caption text-ink-muted" data-numeric>
                                    {{ money($row->amount, $row->currency) }}
                                    ·
                                    {{ Format::date($row->collected_at, 'short') }}
                                </span>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['deleted']" :numeric="true" align="start">
                            {{ Format::dateTime($line['deleted_at']) }}
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['by']" :muted="true">
                            {{ $line['by'] ?? __('trash.unknown_hand') }}
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['actions']" align="end">
                            <span class="inline-flex items-center justify-end gap-1">
                                @if ($line['restorable'])
                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="rotate-ccw"
                                                 wire:click="restore({{ $row->id }})">
                                        <span class="sr-only">{{ __('common.actions.restore') }}</span>
                                    </x-ui.button>
                                @endif

                                @if ($line['erasable'])
                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="trash-2"
                                                 class="text-danger-ink"
                                                 wire:click="confirmPurge({{ $row->id }})">
                                        <span class="sr-only">{{ __('trash.actions.purge') }}</span>
                                    </x-ui.button>
                                @endif
                            </span>

                            {{-- Why a way out is missing, said where the
                                 button would have been. --}}
                            @foreach ($line['reasons'] as $reason)
                                <span class="mt-1 block text-caption text-ink-subtle">
                                    {{ __('trash.reasons.'.$reason) }}
                                </span>
                            @endforeach
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5" class="py-0">
                            @if ($searching)
                                <x-ui.empty-state icon="search"
                                                  :title="__('common.no_results')"
                                                  :description="__('trash.empty.no_matches')"
                                                  class="border-0" />
                            @else
                                <x-ui.empty-state icon="trash-2"
                                                  :title="__('trash.empty.title')"
                                                  :description="__('trash.empty.body')"
                                                  class="border-0" />
                            @endif
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            @if ($rows->total() > 0)
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="text-caption text-ink-subtle">
                        {{ __('trash.footnote') }}
                    </p>

                    <x-ui.pagination :paginator="$rows" :wire="true" />
                </div>
            @endif
        </x-ui.tabs.panel>
    </x-ui.tabs>

    {{-- Why, before a row returns to a closed month (P12.11) ---------- --}}
    <x-ui.modal :name="\App\Livewire\Trash\Bin::RESTORE_DIALOG"
                :title="__('periods.restore.title')"
                :description="__('periods.restore.description')"
                size="md">
        <x-ui.textarea id="trash-restore-reason"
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

            <x-ui.button icon="rotate-ccw" wire:click="confirmRestore" wire:loading.attr="disabled">
                {{ __('common.actions.restore') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- The question asked twice ------------------------------------- --}}
    <x-ui.modal :name="\App\Livewire\Trash\Bin::DIALOG"
                :title="__('trash.purge.title')"
                :description="__('trash.purge.description')"
                size="md">
        <div class="space-y-4">
            <p class="text-body">
                {{ trans_choice('trash.purge.counted', count($purging), [
                    'count' => Format::number(count($purging)),
                ]) }}
            </p>

            {{-- The second answer. The button below stays out of reach
                 until this one is given — and the server asks for it
                 again before it erases anything. --}}
            <x-ui.toggle id="trash-acknowledge"
                         :label="__('trash.purge.acknowledge')"
                         :description="__('common.messages.irreversible')"
                         :checked="$acknowledged"
                         wire:model.live="acknowledged" />
        </div>

        <x-slot:footer>
            <x-ui.button variant="ghost" wire:click="cancelPurge">
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button variant="danger"
                         icon="trash-2"
                         wire:click="purge"
                         wire:loading.attr="disabled"
                         :disabled="! $acknowledged">
                {{ __('trash.actions.purge') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
