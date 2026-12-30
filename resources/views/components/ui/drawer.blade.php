{{--
    The same native <dialog>, pinned to one edge and the full height of the
    screen. `side` is logical: "end" is the right in English and the left in
    Arabic, so a drawer always slides in from the side the content ends on.
--}}
@props([
    'name',
    'title' => null,
    'description' => null,
    'side' => 'end',
    'width' => 'md',
])

@php
    $widths = ['sm' => 'max-w-xs', 'md' => 'max-w-md', 'lg' => 'max-w-xl'];
@endphp

<dialog id="dialog-{{ $name }}"
        data-dialog
        data-dialog-light-dismiss
        {{-- The `open` attribute showModal() puts here is the browser's,
             not the server's: without this a Livewire re-render inside an
             open drawer takes it away and the drawer shuts itself. Only
             the element's own attributes are left alone; its contents are
             morphed as usual. --}}
        wire:ignore.self
        aria-labelledby="dialog-{{ $name }}-title"
        {{ $attributes->class([
            'fixed inset-y-0 m-0 h-dvh max-h-none w-full border-s border-line bg-surface p-0 text-ink shadow-xl',
            'backdrop:bg-black/50 backdrop:backdrop-blur-sm',
            'ms-auto me-0' => $side === 'end',
            'me-auto ms-0' => $side !== 'end',
            $widths[$width] ?? $widths['md'],
        ]) }}>
    <div class="flex h-full flex-col">
        <div class="flex items-start justify-between gap-4 border-b border-line p-card surface-glass">
            <div class="min-w-0">
                <h2 id="dialog-{{ $name }}-title" class="text-h3">{{ $title }}</h2>

                @if (filled($description))
                    <p class="mt-1 text-caption text-ink-subtle">{{ $description }}</p>
                @endif
            </div>

            <button type="button"
                    data-dialog-close
                    class="-m-1 shrink-0 rounded-control p-1 text-ink-subtle transition hover:bg-surface-sunken hover:text-ink"
                    aria-label="{{ __('common.close') }}">
                <x-ui.icon name="x" :size="18" />
            </button>
        </div>

        {{-- `relative`, so what is hidden for a screen reader inside a long
             form is clipped here instead of giving the dialog a second
             scrollbar. --}}
        <div class="relative min-h-0 flex-1 overflow-y-auto p-card">{{ $slot }}</div>

        @isset($footer)
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-line p-card">{{ $footer }}</div>
        @endisset
    </div>
</dialog>
