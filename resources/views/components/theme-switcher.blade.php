{{--
    The appearance switch: three states in one segmented control.

    The markup carries no idea of which one is on — the browser decides that
    after the inline head script has run, and theme.js marks the live option
    with aria-pressed. Styling follows the attribute, so the state is told
    once, to assistive technology and to the eye at the same time.

    The icons are inlined rather than drawn through ui.icon, which arrives
    with the component library in P4.4; this switch ships with the theme.
--}}
@php
    $choices = [
        'light' => ['label' => __('common.theme_light'), 'icon' => 'sun'],
        'dark' => ['label' => __('common.theme_dark'), 'icon' => 'moon'],
        'system' => ['label' => __('common.theme_system'), 'icon' => 'monitor'],
    ];
@endphp

<div class="inline-flex items-center gap-0.5 rounded-pill border border-line bg-surface-sunken p-0.5"
     role="group"
     aria-label="{{ __('common.theme') }}">
    @foreach ($choices as $choice => $option)
        <button type="button"
                data-theme-choice="{{ $choice }}"
                aria-pressed="false"
                title="{{ $option['label'] }}"
                class="rounded-pill p-1.5 text-ink-subtle transition hover:text-ink aria-pressed:bg-surface-raised aria-pressed:text-brand-ink aria-pressed:shadow-xs">
            <span class="sr-only">{{ $option['label'] }}</span>

            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                 aria-hidden="true">
                @switch($option['icon'])
                    @case('sun')
                        <circle cx="12" cy="12" r="4" />
                        <path d="M12 2v2" />
                        <path d="M12 20v2" />
                        <path d="m4.93 4.93 1.41 1.41" />
                        <path d="m17.66 17.66 1.41 1.41" />
                        <path d="M2 12h2" />
                        <path d="M20 12h2" />
                        <path d="m6.34 17.66-1.41 1.41" />
                        <path d="m19.07 4.93-1.41 1.41" />
                        @break

                    @case('moon')
                        <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
                        @break

                    @case('monitor')
                        <rect width="20" height="14" x="2" y="3" rx="2" />
                        <line x1="8" x2="16" y1="21" y2="21" />
                        <line x1="12" x2="12" y1="17" y2="21" />
                        @break
                @endswitch
            </svg>
        </button>
    @endforeach
</div>
