{{--
    A real checkbox, visually hidden, with the track and knob drawn from its
    checked state. Keeping the native input means focus, keyboard and form
    submission all work without a line of JavaScript.

    The knob is placed with `start`, not a transform, so it slides to the
    correct side in RTL on its own.
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'value' => '1',
    'checked' => false,
    'description' => null,
    'disabled' => false,
])

@php
    $id ??= $name;
@endphp

{{-- Bindings belong to the checkbox, not to the label wrapped around it:
     a toggle is its input, and wire:model on the label binds nothing. --}}
<label for="{{ $id }}" {{ $attributes->whereDoesntStartWith('wire:')->class([
    'flex items-start gap-3',
    'cursor-pointer' => ! $disabled,
    'cursor-not-allowed opacity-60' => $disabled,
]) }}>
    <input type="checkbox"
           @if ($name) name="{{ $name }}" @endif
           id="{{ $id }}"
           value="{{ $value }}"
           @checked($checked)
           @disabled($disabled)
           {{ $attributes->whereStartsWith('wire:') }}
           class="peer sr-only">

    <span class="relative mt-0.5 h-5 w-9 shrink-0 rounded-pill bg-line-strong transition
                 after:absolute after:top-0.5 after:start-0.5 after:size-4 after:rounded-pill after:bg-white after:shadow-xs after:transition-all
                 peer-checked:bg-brand-500 peer-checked:after:start-4.5
                 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ring"></span>

    @if (filled($label) || filled($description))
        <span class="min-w-0">
            @if (filled($label))
                <span class="block text-body font-medium text-ink">{{ $label }}</span>
            @endif

            @if (filled($description))
                <span class="block text-caption text-ink-subtle">{{ $description }}</span>
            @endif
        </span>
    @endif
</label>
