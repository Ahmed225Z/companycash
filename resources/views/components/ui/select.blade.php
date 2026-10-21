{{--
    The native select, wearing the same chrome as the text fields. Native is
    deliberate: it is the only control that behaves correctly on a phone,
    and the browser already knows how to open it in the right direction.
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
    'size' => 'md',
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
        <select @if ($name) name="{{ $name }}" @endif
                @if ($id) id="{{ $id }}" @endif
                @required($required)
                @disabled($disabled)
                @if ($invalid) aria-invalid="true" @endif
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                {{ $attributes->class([
                    'field-control appearance-none ps-3 pe-9',
                    $sizes[$size] ?? $sizes['md'],
                ]) }}>
            @if (filled($placeholder))
                <option value="" @selected(is_null($selected) || $selected === '')>{{ $placeholder }}</option>
            @endif

            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected((string) $value === (string) $selected)>{{ $text }}</option>
            @endforeach

            {{ $slot }}
        </select>

        <span class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-3 text-ink-subtle">
            <x-ui.icon name="chevron-down" :size="16" />
        </span>
    </div>
</x-ui.field>
