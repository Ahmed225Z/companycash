{{--
    Money. Two things make this different from a plain number field:

    the field is an LTR island, even on an Arabic page: an amount is not a
    sentence, its digits should not reorder around the decimal point, and
    the currency has to sit after the figure rather than on top of where it
    begins. The label around it still follows the page;

    and the currency lives inside the field rather than in the label, so it
    travels with the number wherever the field is reused.
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'value' => null,
    'currency' => null,
    'step' => '0.01',
    'min' => '0',
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
])

@php
    $id ??= $name;
    $error ??= $name ? view()->shared('errors')?->first($name) : null;
    $invalid = filled($error);
    // The unit as the reader of this page knows it, rather than the ISO
    // code, while the field's own value stays a plain number.
    $currency = \App\Support\Format::currencySymbol($currency);
    $describedBy = $invalid ? "{$id}-error" : (filled($hint) ? "{$id}-hint" : null);
@endphp

<x-ui.field :label="$label" :for="$id" :hint="$hint" :error="$error" :required="$required">
    <div class="relative" dir="ltr">
        <input type="number"
               inputmode="decimal"
               step="{{ $step }}"
               @if (! is_null($min)) min="{{ $min }}" @endif
               @if ($name) name="{{ $name }}" @endif
               @if ($id) id="{{ $id }}" @endif
               @if (! is_null($value)) value="{{ $value }}" @endif
               @required($required)
               @disabled($disabled)
               @if ($invalid) aria-invalid="true" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               data-numeric
               {{ $attributes->class('field-control h-10 ps-3 pe-16 text-start text-body [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none') }}>

        <span class="pointer-events-none absolute inset-y-0 end-0 flex items-center">
            <span class="me-px flex h-[calc(100%-2px)] items-center rounded-e-control border-s border-line-strong bg-surface px-3 text-caption font-medium text-ink-muted">
                {{ $currency }}
            </span>
        </span>
    </div>
</x-ui.field>
