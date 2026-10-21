{{--
    Nothing here yet — said in a way that offers the next step rather than
    just reporting the absence.
--}}
@props([
    'icon' => 'inbox',
    'title',
    'description' => null,
])

<div {{ $attributes->class('flex flex-col items-center justify-center gap-3 rounded-card border border-dashed border-line px-6 py-12 text-center') }}>
    <span class="flex size-12 items-center justify-center rounded-pill bg-surface-sunken text-ink-subtle">
        <x-ui.icon :name="$icon" :size="22" />
    </span>

    <div class="space-y-1">
        <p class="text-h4">{{ $title }}</p>

        @if (filled($description))
            <p class="mx-auto max-w-sm text-caption text-ink-subtle">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="mt-1 flex flex-wrap items-center justify-center gap-2">{{ $actions }}</div>
    @endisset

    {{ $slot }}
</div>
