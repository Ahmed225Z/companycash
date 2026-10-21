{{--
    The wrapper every control shares: the label, the hint, the error, and
    the ids that tie them to the input so a screen reader reads the three
    as one thing.

    A hint and an error never show at once — once something is wrong, that
    is the only message worth reading.
--}}
@props([
    'label' => null,
    'for' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
])

<div {{ $attributes->class('space-y-1.5') }}>
    @if (filled($label))
        <label @if ($for) for="{{ $for }}" @endif class="block text-caption font-medium text-ink">
            {{ $label }}

            @if ($required)
                <span class="text-danger" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    {{ $slot }}

    @if (filled($error))
        <p @if ($for) id="{{ $for }}-error" @endif class="flex items-center gap-1.5 text-caption text-danger-ink">
            <x-ui.icon name="circle-alert" :size="14" />
            {{ $error }}
        </p>
    @elseif (filled($hint))
        <p @if ($for) id="{{ $for }}-hint" @endif class="text-caption text-ink-subtle">{{ $hint }}</p>
    @endif
</div>
