{{--
    The quick entry as a row at the top of the expenses table, each field
    under the column it writes into — so what is being typed lines up with
    what is already recorded.

    There is no <form> here: a form element is not allowed inside a table
    row, so Enter is wired to the same method the button calls. The card
    this component also has, which has no such problem, uses one.

    This is a separate view from the card rather than an `@if` inside one:
    a Livewire component's root has to be the first element in its output,
    and a conditional puts a comment marker in front of it.
--}}
@php
    // The same widths the table's own columns use, so the row cannot
    // drift out of line with the rows under it.
    $columns = [
        'date' => 'md:w-32',
        // Nothing is typed into these two here, so where the table drops
        // them they stay dropped — and on a phone, where the rows under
        // this one become cards that carry every column, these are the
        // one exception: an empty line in a card is not a column (P10.3).
        'beneficiary' => 'hidden w-40 lg:table-cell',
        'method' => 'hidden w-36 md:table-cell',
        'amount' => 'md:w-36',
        'actions' => 'md:w-12',
    ];

    $error = $errors->first('expense_category_id')
        ?: ($errors->first('amount') ?: $errors->first('spent_at'));
@endphp
<tr class="block rounded-card border border-line bg-brand-soft/30 p-3 md:table-row md:rounded-none md:border-0 md:p-0">
    <x-ui.table.cell :class="$columns['date']">
        <input type="date"
               id="quick-spent-at"
               wire:model="spent_at"
               wire:keydown.enter="add"
               aria-label="{{ __('expenses.fields.spent_at') }}"
               class="field-control h-9 w-full px-2 text-caption">
    </x-ui.table.cell>

    <x-ui.table.cell>
        <select id="quick-category"
                wire:model="expense_category_id"
                aria-label="{{ __('expenses.fields.category') }}"
                class="field-control h-9 w-full appearance-none ps-2 pe-7 text-caption">
            <option value="">{{ __('expenses.quick.category') }}</option>

            @foreach ($categories as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </x-ui.table.cell>

    <x-ui.table.cell>
        @if (filled($error))
            <span class="flex items-center gap-1.5 text-caption text-danger-ink">
                <x-ui.icon name="circle-alert" :size="14" />
                {{ $error }}
            </span>
        @else
            {{-- The way out of the three fields: the drawer, with what has
                 been typed here already in it. --}}
            <button type="button"
                    wire:click="expand"
                    class="text-caption text-ink-subtle underline-offset-4 transition hover:text-ink hover:underline">
                {{ __('expenses.quick.full_form') }}
            </button>
        @endif
    </x-ui.table.cell>

    <x-ui.table.cell :class="$columns['beneficiary']" />

    <x-ui.table.cell :class="$columns['method']" />

    <x-ui.table.cell :class="$columns['amount']" align="end">
        <input type="number"
               inputmode="decimal"
               step="0.01"
               min="0"
               id="quick-amount"
               dir="ltr"
               wire:model="amount"
               wire:keydown.enter="add"
               aria-label="{{ __('expenses.fields.amount') }}"
               placeholder="{{ __('expenses.fields.amount') }}"
               data-numeric
               class="field-control h-9 w-full px-2 text-start text-caption [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none">
    </x-ui.table.cell>

    <x-ui.table.cell :class="$columns['actions']" align="end">
        <x-ui.button size="sm" icon="plus" wire:click="add" wire:loading.attr="disabled">
            <span class="sr-only">{{ __('expenses.quick.submit') }}</span>
        </x-ui.button>
    </x-ui.table.cell>
</tr>
