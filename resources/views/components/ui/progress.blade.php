{{--
    How much of a limit has been spent.

    The colour is the point of this bar, and the domain already decides it:
    LimitChecker returns a LimitStatus whose tone() names the token. So when
    a status is handed in, this component obeys it rather than working the
    answer out a second time — including the fourth state a percentage
    cannot express, "under the minimum", which is information rather than a
    warning.

    Without a status it falls back to the same rule the checker uses: from
    the system's `warn_threshold_percent` up it warns, and only past the
    limit — strictly past, as over there — is it red.

    The bar stops growing at the limit while the figure beside it keeps
    counting, because a bar that can only ever be full cannot show how far
    past the line something has gone.
--}}
@props([
    'value' => 0,
    'max' => 100,
    'status' => null,
    'label' => null,
    'caption' => null,
    'showPercent' => true,
    'size' => 'md',
])

@php
    use App\Domain\Expenses\Enums\LimitStatus;
    use App\Support\Format;
    use App\Support\Settings;

    $max = (float) $max;
    $value = (float) $value;
    $percent = $max > 0 ? ($value / $max) * 100 : 0;

    $status = is_string($status) ? LimitStatus::tryFrom($status) : $status;

    $tone = $status instanceof LimitStatus
        ? $status->tone()
        : match (true) {
            $percent > 100 => 'danger',
            $percent >= (float) Settings::get('warn_threshold_percent', 80) => 'warning',
            default => 'success',
        };

    $fills = [
        'success' => 'bg-success',
        'warning' => 'bg-warning',
        'danger' => 'bg-danger',
        'info' => 'bg-info',
    ];

    $inks = [
        'success' => 'text-success-ink',
        'warning' => 'text-warning-ink',
        'danger' => 'text-danger-ink',
        'info' => 'text-info-ink',
    ];

    $heights = ['sm' => 'h-1.5', 'md' => 'h-2', 'lg' => 'h-3'];
@endphp

<div {{ $attributes->class('space-y-1.5') }} data-progress-tone="{{ $tone }}">
    @if (filled($label) || $showPercent)
        <div class="flex items-baseline justify-between gap-3">
            @if (filled($label))
                <span class="text-caption text-ink-muted">{{ $label }}</span>
            @endif

            @if ($showPercent)
                <span class="text-caption font-medium {{ $inks[$tone] }}" data-numeric>
                    {{ Format::percent($percent, $percent >= 100 ? 0 : 1) }}
                </span>
            @endif
        </div>
    @endif

    <div class="w-full overflow-hidden rounded-pill bg-surface-sunken {{ $heights[$size] ?? $heights['md'] }}"
         role="progressbar"
         aria-valuenow="{{ round($value, 2) }}"
         aria-valuemin="0"
         aria-valuemax="{{ round($max, 2) }}"
         @if (filled($label)) aria-label="{{ $label }}" @endif>
        <div class="h-full rounded-pill transition-[width] {{ $fills[$tone] }}" style="width: {{ min($percent, 100) }}%"></div>
    </div>

    @if (filled($caption))
        <p class="text-caption text-ink-subtle" data-numeric>{{ $caption }}</p>
    @endif
</div>
