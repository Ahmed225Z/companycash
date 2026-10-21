{{--
    A Lucide icon, inlined. The file gives the shape; everything else —
    size, stroke, colour — is decided here, so one icon can sit in a button
    and in a heading without two copies of it existing.

    An icon with a label is announced; one without is decoration and stays
    hidden from assistive technology, because the text beside it already
    says what it means.
--}}
@props([
    'name',
    'size' => 20,
    'stroke' => 2,
    'label' => null,
])

<svg xmlns="http://www.w3.org/2000/svg"
     width="{{ $size }}"
     height="{{ $size }}"
     viewBox="0 0 24 24"
     fill="none"
     stroke="currentColor"
     stroke-width="{{ $stroke }}"
     stroke-linecap="round"
     stroke-linejoin="round"
     @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif
     {{ $attributes->merge(['class' => 'shrink-0']) }}>
    {!! \App\Support\Icon::body($name) !!}
</svg>
