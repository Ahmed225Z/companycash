{{--
    The place passing messages appear. One of these goes in the layout; the
    rest of the application calls window.toast().

    There is a template per variant rather than one that JavaScript repaints:
    every version of a toast is then defined in Blade with the others, and
    toast.js only has to clone the right one.

    polite, not assertive — a confirmation should wait for a gap in what the
    reader is already hearing.
--}}
<div data-toast-region
     role="status"
     aria-live="polite"
     aria-atomic="false"
     class="pointer-events-none fixed bottom-4 end-4 z-50 flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2">
    @foreach ((array) session('toasts', []) as $toast)
        <x-ui.toast-message :variant="$toast['variant'] ?? 'info'" :message="$toast['message'] ?? ''" />
    @endforeach
</div>

@foreach (['info', 'success', 'warning', 'danger'] as $variant)
    <template data-toast-template="{{ $variant }}">
        <x-ui.toast-message :variant="$variant" message="" />
    </template>
@endforeach
