{{--
    The appearance switch: three states in one segmented control.

    The markup carries no idea of which one is on — the browser decides that
    after the inline head script has run, and theme.js marks the live option
    with aria-pressed. Styling follows the attribute, so the state is told
    once, to assistive technology and to the eye at the same time.

    The icons come from ui.icon like everywhere else.
--}}
@php
    $choices = [
        'light' => ['label' => __('common.theme_light'), 'icon' => 'sun'],
        'dark' => ['label' => __('common.theme_dark'), 'icon' => 'moon'],
        'system' => ['label' => __('common.theme_system'), 'icon' => 'monitor'],
    ];
@endphp

<div {{ $attributes->class('inline-flex items-center gap-0.5 rounded-pill border border-line bg-surface-sunken p-0.5') }}
     role="group"
     aria-label="{{ __('common.theme') }}">
    @foreach ($choices as $choice => $option)
        <button type="button"
                data-theme-choice="{{ $choice }}"
                aria-pressed="false"
                title="{{ $option['label'] }}"
                class="rounded-pill p-1.5 text-ink-subtle transition hover:text-ink aria-pressed:bg-surface-raised aria-pressed:text-brand-ink aria-pressed:shadow-xs">
            <span class="sr-only">{{ $option['label'] }}</span>

            <x-ui.icon :name="$option['icon']" :size="16" />
        </button>
    @endforeach
</div>
