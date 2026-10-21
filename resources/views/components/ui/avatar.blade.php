{{--
    A picture when there is one, the person's initials when there is not.
    Initials are taken with mb_* so an Arabic name does not come back as a
    broken byte.
--}}
@props([
    'name' => '',
    'src' => null,
    'size' => 'md',
])

@php
    $sizes = [
        'sm' => 'size-7 text-[0.6875rem]',
        'md' => 'size-9 text-caption',
        'lg' => 'size-12 text-h4',
    ];

    $initials = collect(preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [])
        ->take(2)
        ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('');
@endphp

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center justify-center overflow-hidden rounded-pill font-semibold',
    'bg-brand-soft text-brand-ink' => ! $src,
    $sizes[$size] ?? $sizes['md'],
]) }}
      @if ($name) title="{{ $name }}" @endif>
    @if ($src)
        <img src="{{ $src }}" alt="{{ $name }}" class="size-full object-cover">
    @else
        <span aria-hidden="true">{{ $initials }}</span>
        <span class="sr-only">{{ $name }}</span>
    @endif
</span>
