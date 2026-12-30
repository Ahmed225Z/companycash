{{--
    The notification bell. The count is the number of categories over
    their maximum right now, read on every render rather than kept, so it
    cannot drift away from what the limits page says.
--}}
<a href="{{ route('limits.index') }}"
   class="relative inline-flex size-9 items-center justify-center rounded-pill text-ink-muted transition hover:bg-surface-sunken hover:text-ink"
   title="{{ $label }}"
   aria-label="{{ $label }}">
    <x-ui.icon name="bell" :size="18" />

    @if ($count > 0)
        <span class="absolute -top-1 -end-1 inline-flex min-w-4 items-center justify-center rounded-pill bg-danger px-1 text-[0.625rem] font-semibold leading-4 text-ink-inverted"
              data-numeric
              aria-hidden="true">
            {{ $badge }}{{ $overflow ? '+' : '' }}
        </span>
    @endif
</a>
