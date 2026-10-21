@props(['href' => null])

<tr {{ $attributes->class([
    'transition hover:bg-surface-sunken',
    'cursor-pointer' => $href,
]) }}
    @if ($href) onclick="window.location='{{ $href }}'" @endif>
    {{ $slot }}
</tr>
