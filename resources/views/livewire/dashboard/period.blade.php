<div class="flex min-w-0 items-center gap-2">
    {{--
        The chips. A scrolling row rather than a dropdown, because the
        period is the control people reach for most on this screen and one
        press is worth the width it costs. On a phone the row scrolls; the
        chosen chip is the one with aria-pressed, which is also what
        styles it.
    --}}
    <div role="group"
         aria-label="{{ __('dashboard.range.label') }}"
         class="flex min-w-0 items-center gap-1 overflow-x-auto [scrollbar-width:none] rounded-pill border border-line bg-surface-sunken p-1">
        @foreach ($presets as $preset)
            <button type="button"
                    wire:click="choose('{{ $preset->value }}')"
                    wire:key="period-{{ $preset->value }}"
                    aria-pressed="{{ $current === $preset ? 'true' : 'false' }}"
                    @class([
                        'shrink-0 rounded-pill px-3 py-1.5 text-caption font-medium whitespace-nowrap transition',
                        'bg-primary text-primary-ink shadow-xs' => $current === $preset,
                        'text-ink-muted hover:text-ink' => $current !== $preset,
                    ])>
                {{ $preset->label() }}
            </button>
        @endforeach
    </div>

    {{-- Only once the custom chip is the lit one. The two ends stand on
         their own: "since March" is a period somebody asks for. --}}
    @if ($custom)
        <div class="flex shrink-0 items-center gap-1">
            <x-ui.icon name="calendar-range" :size="16" class="shrink-0 text-ink-subtle" />

            <input type="date"
                   wire:model.live="from"
                   aria-label="{{ __('common.date_from') }}"
                   class="field-control h-9 w-36 px-2 text-caption">

            <span aria-hidden="true" class="text-ink-subtle">—</span>

            <input type="date"
                   wire:model.live="to"
                   aria-label="{{ __('common.date_to') }}"
                   class="field-control h-9 w-36 px-2 text-caption">
        </div>
    @endif

    {{-- The period itself, as a file: every category and what it took,
         and — alone among the four export menus — as a printed report
         with a masthead and a chart around it. Both belong to the filter
         rather than to any one widget. --}}
    <x-export-menu class="shrink-0" :report="true" />
</div>
