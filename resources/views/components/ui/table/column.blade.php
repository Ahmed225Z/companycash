{{--
    A header cell. Give it a `field` and it becomes a sort control: the link
    keeps every other query parameter, flips the direction when it is already
    the sorted column, and says which way through aria-sort — so the arrow is
    never the only thing carrying that information.
--}}
@aware(['sort' => null, 'direction' => 'asc'])

@props([
    'field' => null,
    'align' => 'start',
    'numeric' => false,
])

@php
    $active = $field && $sort === $field;
    $next = $active && $direction === 'asc' ? 'desc' : 'asc';

    $aria = match (true) {
        ! $active => 'none',
        $direction === 'asc' => 'ascending',
        default => 'descending',
    };

    $alignment = match ($align) {
        'end' => 'text-end',
        'center' => 'text-center',
        default => 'text-start',
    };
@endphp

<th scope="col"
    @if ($field) aria-sort="{{ $aria }}" @endif
    {{ $attributes->class([
        'px-4 py-3 font-medium whitespace-nowrap',
        $numeric ? 'text-end' : $alignment,
    ]) }}>
    @if ($field)
        <a href="{{ request()->fullUrlWithQuery(['sort' => $field, 'direction' => $next]) }}"
           @class([
               'inline-flex items-center gap-1 transition hover:text-ink',
               'text-ink' => $active,
           ])>
            {{ $slot }}

            <x-ui.icon :name="$active ? ($direction === 'asc' ? 'arrow-up' : 'arrow-down') : 'chevrons-up-down'"
                       :size="14"
                       @class(['text-ink-subtle' => ! $active]) />
        </a>
    @else
        {{ $slot }}
    @endif
</th>
