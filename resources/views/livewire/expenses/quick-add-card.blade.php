{{--
    The quick entry as a card, for a screen with no table to line up with —
    the dashboard. The same three fields, the same component behind them.
--}}
<x-ui.card :title="__('expenses.quick.title')"
           :subtitle="__('expenses.quick.hint')"
           icon="plus">
    <form wire:submit="add" class="flex flex-wrap items-end gap-3">
        <x-ui.select id="quick-card-category"
                     class="min-w-48 flex-1"
                     :label="__('expenses.fields.category')"
                     :options="$categories"
                     :selected="$expense_category_id"
                     :placeholder="__('expenses.quick.category')"
                     :error="$errors->first('expense_category_id')"
                     wire:model="expense_category_id" />

        <x-ui.money-input id="quick-card-amount"
                          class="w-40"
                          :label="__('expenses.fields.amount')"
                          :error="$errors->first('amount')"
                          wire:model="amount" />

        <x-ui.date-picker id="quick-card-spent-at"
                          class="w-44"
                          :label="__('expenses.fields.spent_at')"
                          :error="$errors->first('spent_at')"
                          wire:model="spent_at" />

        <x-ui.button type="submit" icon="plus" wire:loading.attr="disabled">
            {{ __('expenses.quick.submit') }}
        </x-ui.button>

        {{-- Everything the three fields leave out, in the drawer. --}}
        <x-ui.button variant="ghost" wire:click="expand">
            {{ __('expenses.quick.full_form') }}
        </x-ui.button>
    </form>
</x-ui.card>
