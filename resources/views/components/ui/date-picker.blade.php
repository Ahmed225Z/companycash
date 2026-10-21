{{--
    The native date input. The browser already knows the user's calendar and
    format, and its picker works on a phone — a library here would mean
    re-teaching all of that, badly. color-scheme (set by the theme) is what
    makes the native picker itself dark, so nothing is needed for that here.
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'value' => null,
    'min' => null,
    'max' => null,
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
    <input type="date"
           @if ($name) name="{{ $name }}" @endif
           @if ($id) id="{{ $id }}" @endif
           @if (! is_null($value)) value="{{ $value }}" @endif
           @if ($min) min="{{ $min }}" @endif
           @if ($max) max="{{ $max }}" @endif
           @required($required)
           @disabled($disabled)
           @if ($invalid) aria-invalid="true" @endif
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           {{ $attributes->class('field-control h-10 px-3 text-body') }}>
</x-ui.field>
