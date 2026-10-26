{{--
    A native <dialog>, opened with showModal().

    That one decision buys the whole of this task's acceptance test: the
    browser traps focus inside, returns it to whatever opened the dialog on
    close, closes on Escape, and renders in the top layer so nothing can
    clip it. Everything below is only chrome.

    Anything with data-dialog-open="<name>" opens it.
--}}
@props([
    'name',
    'title' => null,
    'description' => null,
    'size' => 'md',
    'closeable' => true,
])

@php
    $sizes = [
        'sm' => 'max-w-sm',
        'md' => 'max-w-lg',
        'lg' => 'max-w-2xl',
        'xl' => 'max-w-4xl',
    ];
@endphp

<dialog id="dialog-{{ $name }}"
        data-dialog
        @if ($closeable) data-dialog-light-dismiss @endif
        {{-- The `open` attribute showModal() puts here is the browser's,
             not the server's: without this a Livewire re-render inside an
             open dialog takes it away and the dialog shuts itself. Only
             the element's own attributes are left alone; its contents are
             morphed as usual. --}}
        wire:ignore.self
        aria-labelledby="dialog-{{ $name }}-title"
        {{ $attributes->class([
            'm-auto w-[calc(100%-2rem)] rounded-modal border border-line bg-surface p-0 text-ink shadow-xl',
            'backdrop:bg-black/50 backdrop:backdrop-blur-sm',
            $sizes[$size] ?? $sizes['md'],
        ]) }}>
    <div class="flex items-start justify-between gap-4 border-b border-line p-card">
        <div class="min-w-0">
            <h2 id="dialog-{{ $name }}-title" class="text-h3">{{ $title }}</h2>

            @if (filled($description))
                <p class="mt-1 text-caption text-ink-subtle">{{ $description }}</p>
            @endif
        </div>

        @if ($closeable)
            <button type="button"
                    data-dialog-close
                    class="-m-1 shrink-0 rounded-control p-1 text-ink-subtle transition hover:bg-surface-sunken hover:text-ink"
                    aria-label="{{ __('common.close') }}">
                <x-ui.icon name="x" :size="18" />
            </button>
        @endif
    </div>

    <div class="p-card">{{ $slot }}</div>

    @isset($footer)
        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-line p-card">{{ $footer }}</div>
    @endisset
</dialog>
