@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'value' => null,
    'rows' => 4,
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
])

@php
    $id ??= $name;
    $error ??= $name ? view()->shared('errors')?->first($name) : null;
    $invalid = filled($error);
    $describedBy = $invalid ? "{$id}-error" : (filled($hint) ? "{$id}-hint" : null);
@endphp

<x-ui.field :label="$label" :for="$id" :hint="$hint" :error="$error" :required="$required">
    <textarea @if ($name) name="{{ $name }}" @endif
              @if ($id) id="{{ $id }}" @endif
              rows="{{ $rows }}"
              @required($required)
              @disabled($disabled)
              @if ($invalid) aria-invalid="true" @endif
              @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
              {{ $attributes->class('field-control resize-y px-3 py-2 text-body') }}>{{ $value }}</textarea>
</x-ui.field>
