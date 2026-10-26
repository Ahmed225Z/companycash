{{--
    What deleting this category would take with it, and the one choice
    that changes the answer.

    The strategy only appears when there is something under the category
    to have a strategy about — a leaf has one way to go.
--}}
<div>
    <x-ui.modal :name="\App\Livewire\Categories\DeleteDialog::DIALOG"
                :title="__('common.messages.confirm_delete')"
                size="md">
        @if ($category)
            <div class="space-y-4">
                @if ($impact->hasChildren())
                    <p class="text-body text-ink">
                        {{ __('categories.deletion.question', ['name' => $category->name]) }}
                    </p>

                    <x-ui.select id="deletion-strategy"
                                 :label="__('categories.deletion.strategy')"
                                 :options="$strategies"
                                 :selected="$strategy"
                                 wire:model.live="strategy" />
                @else
                    <p class="text-body text-ink">
                        {{ __('categories.deletion.plain', ['name' => $category->name]) }}
                    </p>
                @endif

                @if ($impact->hasExpenses())
                    <x-ui.alert-banner variant="warning">
                        {{ trans_choice('categories.deletion.with_expenses', $impact->branchExpenses, [
                            'count' => \App\Support\Format::number($impact->branchExpenses),
                        ]) }}
                    </x-ui.alert-banner>
                @endif

                <p class="text-caption text-ink-subtle">
                    {{ __('categories.deletion.recoverable') }}
                </p>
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
