{{--
    The trail back. The last item is where you are, so it is text with
    aria-current rather than a link to the page you are already on.
--}}
@props(['items' => []])

@php
    $items = array_values($items);
    $last = count($items) - 1;
@endphp

<nav aria-label="{{ __('common.breadcrumbs') }}" {{ $attributes }}>
    <ol class="flex flex-wrap items-center gap-1.5 text-caption">
        @foreach ($items as $index => $item)
            <li class="flex items-center gap-1.5">
                @if ($index === $last || empty($item['url']))
                    <span class="font-medium text-ink" @if ($index === $last) aria-current="page" @endif>
                        {{ $item['label'] }}
                    </span>
                @else
                    <a href="{{ $item['url'] }}" class="text-ink-subtle transition hover:text-ink">
                        {{ $item['label'] }}
                    </a>
                @endif

                @if ($index !== $last)
                    <x-ui.icon name="chevron-right" :size="14" class="text-ink-subtle rtl:rotate-180" />
                @endif
            </li>
        @endforeach
    </ol>
</nav>
