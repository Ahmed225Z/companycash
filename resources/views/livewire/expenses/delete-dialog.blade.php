{{--
    What is about to be deleted, in the three things that identify it: the
    day, the category and the figure. Then the one line that matters —
    this is recoverable.
--}}
@php
    use App\Support\Format;
@endphp

<div>
    <x-ui.modal :name="\App\Livewire\Expenses\DeleteDialog::DIALOG"
                :title="__('common.messages.confirm_delete')"
                size="md">
        @if ($expense)
            <div class="space-y-4">
                <div class="space-y-1 rounded-card border border-line bg-surface-sunken p-4">
                    <p class="text-h4" data-numeric>{{ money($expense->amount, $expense->currency) }}</p>

                    <p class="text-body text-ink">{{ $category?->name }}</p>

                    <p class="text-caption text-ink-subtle" data-numeric>
                        {{ Format::date($expense->spent_at, 'medium') }}
                    </p>

                    @if (filled($expense->title))
                        <p class="text-caption text-ink-muted">{{ $expense->title }}</p>
                    @endif
                </div>

                <p class="text-caption text-ink-subtle">
                    {{ __('expenses.messages.confirm_delete') }}
                </p>

                @if ($asksReason)
                    <x-ui.textarea id="expense-delete-reason"
                                   :label="__('periods.reason.label')"
                                   :hint="__('periods.reason.hint')"
                                   :rows="2"
                                   :required="true"
                                   :error="$errors->first('reason')"
                                   wire:model="reason" />
                @endif
            </div>
        @endif

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button variant="danger" icon="trash-2" wire:click="delete" wire:loading.attr="disabled">
                {{ __('common.actions.delete') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
