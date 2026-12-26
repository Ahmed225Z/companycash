{{--
    An amount, its currency, and the rate where there is one to ask for:
    principle 6, in the one shape every form of it takes.
--}}
@props(['id', 'label', 'currency', 'currencies', 'base'])

<div class="grid gap-6 sm:grid-cols-3">
    <div class="sm:col-span-2">
        <x-ui.money-input :id="$id.'-amount'"
                          :label="$label"
                          :currency="$currency"
                          :required="true"
                          :error="$errors->first('amount')"
                          wire:model="amount" />
    </div>

    <x-ui.select :id="$id.'-currency'"
                 :label="__('income.fields.currency')"
                 :options="$currencies"
                 :selected="$currency"
                 :required="true"
                 :error="$errors->first('currency')"
                 wire:model.live="currency" />
</div>

@if ($currency !== $base)
    <x-ui.input :id="$id.'-fx-rate'"
                type="number"
                step="0.0001"
                min="0"
                dir="ltr"
                :label="__('income.fields.fx_rate')"
                :required="true"
                :error="$errors->first('fx_rate')"
                wire:model="fx_rate" />
@endif
