{{--
    The exports tray in the topbar.

    Invisible until it has something to say: no finished files and nothing
    being built means no control at all, because a permanently empty tray
    is one more thing to learn to ignore. While a worker is building a
    file the spinner says so and the component asks the disk every few
    seconds; the moment it lands, the count goes up and a toast says it is
    ready.
--}}
<div @class(['shrink-0', 'hidden' => $count === 0 && ! $waiting])
     @if ($waiting) wire:poll.3s="check" @endif>
    <button type="button"
            data-dialog-open="exports"
            class="relative inline-flex size-9 items-center justify-center rounded-pill text-ink-muted transition hover:bg-surface-sunken hover:text-ink"
            title="{{ __('exports.tray.title') }}"
            aria-label="{{ __('exports.tray.title') }}">
        @if ($waiting)
            <x-ui.icon name="loader-circle" :size="18" class="animate-spin" />
        @else
            <x-ui.icon name="inbox" :size="18" />
        @endif

        @if ($count > 0)
            <span class="absolute -top-1 -end-1 inline-flex min-w-4 items-center justify-center rounded-pill bg-success px-1 text-[0.625rem] font-semibold leading-4 text-ink-inverted"
                  data-numeric
                  aria-hidden="true">
                {{ $count }}
            </span>
        @endif
    </button>

    <x-ui.modal name="exports"
                size="lg"
                :title="__('exports.tray.title')"
                :description="__('exports.tray.subtitle')">
        @if ($count === 0)
            <x-ui.empty-state icon="inbox"
                              :title="__('exports.tray.empty')"
                              :description="__('exports.tray.empty_hint')" />
        @else
            <ul class="divide-y divide-line">
                @foreach ($files as $file)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <p class="truncate text-body font-medium">{{ $file['label'] }}</p>

                            <p class="text-caption text-ink-subtle" data-numeric>
                                {{ $file['at'] }} · {{ __('exports.tray.size', ['size' => $file['size']]) }}
                            </p>
                        </div>

                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="download"
                                     :href="route('exports.download', ['name' => $file['name']])">
                            {{ __('common.actions.download') }}
                        </x-ui.button>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.modal>
</div>
