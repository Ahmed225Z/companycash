{{--
    Two dates that belong to one question, so they share one label and one
    error. The arrow between them turns around in RTL — it points from the
    first field to the second, whichever side that is.
--}}
@props([
    'label' => null,
    'from' => 'from',
    'to' => 'to',
    'fromValue' => null,
    'toValue' => null,
    'hint' => null,
    'error' => null,
    'disabled' => false,
])

@php
    $bag = view()->shared('errors');
    $error ??= $bag ? ($bag->first($from) ?: $bag->first($to)) : null;
    $invalid = filled($error);
@endphp

<x-ui.field :label="$label" :for="$from" :hint="$hint" :error="$error">
    <div class="flex items-center gap-2">
        <input type="date"
               name="{{ $from }}"
               id="{{ $from }}"
               @if (! is_null($fromValue)) value="{{ $fromValue }}" @endif
               @disabled($disabled)
               @if ($invalid) aria-invalid="true" @endif
               aria-label="{{ __('common.date_from') }}"
               class="field-control h-10 w-full min-w-0 px-3 text-body">

        <x-ui.icon name="arrow-right" :size="16" class="shrink-0 text-ink-subtle rtl:rotate-180" />

        <input type="date"
               name="{{ $to }}"
               id="{{ $to }}"
               @if (! is_null($toValue)) value="{{ $toValue }}" @endif
               @disabled($disabled)
               @if ($invalid) aria-invalid="true" @endif
               aria-label="{{ __('common.date_to') }}"
               class="field-control h-10 w-full min-w-0 px-3 text-body">
    </div>
</x-ui.field>
