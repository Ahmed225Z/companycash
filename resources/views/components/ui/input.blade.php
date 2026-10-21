{{--
    A text field. The error is looked up from the validation bag by name
    unless one is passed in, so a form rarely has to wire that itself.
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
    'size' => 'md',
    'icon' => null,
])

@php
    $id ??= $name;
    $error ??= $name ? view()->shared('errors')?->first($name) : null;
    $invalid = filled($error);

    $sizes = [
        'sm' => 'h-9 text-caption',
        'md' => 'h-10 text-body',
        'lg' => 'h-12 text-h4',
    ];

    $describedBy = $invalid ? "{$id}-error" : (filled($hint) ? "{$id}-hint" : null);
@endphp

<x-ui.field :label="$label" :for="$id" :hint="$hint" :error="$error" :required="$required">
    <div class="relative">
        @if ($icon)
            <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-ink-subtle">
                <x-ui.icon :name="$icon" :size="16" />
            </span>
        @endif

        <input type="{{ $type }}"
               @if ($name) name="{{ $name }}" @endif
               @if ($id) id="{{ $id }}" @endif
               @if (! is_null($value)) value="{{ $value }}" @endif
               @required($required)
               @disabled($disabled)
               @if ($invalid) aria-invalid="true" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               {{ $attributes->class([
                   'field-control',
                   $sizes[$size] ?? $sizes['md'],
                   $icon ? 'ps-9 pe-3' : 'px-3',
               ]) }}>

        @isset($suffix)
            <span class="absolute inset-y-0 end-0 flex items-center pe-3 text-caption text-ink-subtle">{{ $suffix }}</span>
        @endisset
    </div>
</x-ui.field>
