{{-- The files that came in, the latest first, and cancelling one whole. --}}
@php
    use App\Imports\ImportKind;
    use App\Livewire\Imports\History;
    use App\Support\Format;
@endphp

<div>
    <x-ui.table :wire="true">
        <x-slot:head>
            <x-ui.table.column>{{ __('imports.batches.file') }}</x-ui.table.column>
            <x-ui.table.column class="md:w-28" align="end">{{ __('imports.batches.rows') }}</x-ui.table.column>
            <x-ui.table.column class="md:w-80" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @forelse ($batches as $batch)
            <x-ui.table.row wire:key="batch-{{ $batch->id }}">
                <x-ui.table.cell>
                    <span class="block truncate text-body">
                        <span data-numeric class="text-ink-subtle">#{{ $batch->id }}</span>
                        {{ $batch->file_name }}

                        @if ($batch->status === 'cancelled')
                            <x-ui.badge size="sm" variant="neutral">{{ __('imports.batches.cancelled') }}</x-ui.badge>
                        @endif
                    </span>
                    <span class="block truncate text-caption text-ink-subtle">
                        {{ implode(' · ', array_filter([ImportKind::tryFrom($batch->type)?->label(), $batch->user_name, Format::dateTime($batch->created_at)])) }}
                    </span>
                </x-ui.table.cell>
                <x-ui.table.cell align="end" :numeric="true">{{ Format::number($batch->rows_imported) }}</x-ui.table.cell>
                <x-ui.table.cell align="end">
                    <span class="flex flex-wrap items-center justify-end gap-1">
                        @if ($batch->reconciliation !== null)
                            <x-ui.button size="sm" variant="ghost" icon="download" :href="route('data.reconciliation', ['batch' => $batch->id, 'format' => 'xlsx'])">
                                {{ __('imports.reconciliation.title') }}
                            </x-ui.button>
                        @endif

                        @if ($batch->status === 'imported')
                            <x-ui.button size="sm" variant="ghost" icon="x" wire:click="confirmCancel({{ $batch->id }})">
                                {{ __('imports.batches.cancel') }}
                            </x-ui.button>
                        @endif
                    </span>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="3">
                    <x-ui.empty-state icon="file-spreadsheet" :title="__('imports.batches.empty')" class="border-0" />
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$batches" :wire="true" />

    <x-ui.modal :name="History::DIALOG" :title="__('imports.batches.cancel')" :description="__('imports.batches.cancel_body')" size="md">
        <x-ui.textarea id="batch-cancel-reason"
                       :label="__('imports.batches.reason')"
                       :rows="2"
                       :required="true"
                       :error="$errors->first('reason')"
                       wire:model="reason" />

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>{{ __('common.actions.cancel') }}</x-ui.button>
            <x-ui.button variant="danger" icon="x" wire:click="cancel" wire:loading.attr="disabled">{{ __('imports.batches.cancel') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
