{{--
    The language switch, built the same way as the appearance one next to it.

    Each language is a submit button in one small form: switching is a state
    change, and a form is the only thing that works before any JavaScript has
    run — which matters here, because the language decides the direction the
    whole page is laid out in.

    The live language is marked with aria-pressed, and the styling follows
    that attribute, so the state is told once to the eye and to assistive
    technology both.
--}}
@php
    $languages = [
        'ar' => __('common.language_ar'),
        'en' => __('common.language_en'),
    ];
@endphp

<form method="POST"
      action="{{ route('locale.update') }}"
      {{ $attributes->class('inline-flex items-center gap-0.5 rounded-pill border border-line bg-surface-sunken p-0.5') }}
      role="group"
      aria-label="{{ __('common.language') }}">
    @csrf

    @foreach ($languages as $code => $name)
        <button type="submit"
                name="locale"
                value="{{ $code }}"
                aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}"
                class="rounded-pill px-2.5 py-1 text-caption font-medium text-ink-subtle transition hover:text-ink aria-pressed:bg-surface-raised aria-pressed:text-brand-ink aria-pressed:shadow-xs">
            {{ $name }}
        </button>
    @endforeach
</form>
