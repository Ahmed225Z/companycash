{{-- A sheet, read out on screen. Nothing here knows which report it is. --}}
@props(['table', 'key'])

<x-ui.table :wire="true">
    <x-slot:head>
        @foreach ($table->headings() as $index => $heading)
            <x-ui.table.column wire:key="{{ $key }}-head-{{ $index }}"
                               :numeric="$table->alignments()[$index] === 'figure'">
                {{ $heading }}
            </x-ui.table.column>
        @endforeach
    </x-slot:head>

    @foreach ($table->rows() as $index => $row)
        <x-ui.table.row wire:key="{{ $key }}-row-{{ $index }}">
            @foreach ($row as $cell => $value)
                <x-ui.table.cell :numeric="$table->alignments()[$cell] === 'figure'"
                                 @class(['font-medium' => $cell === 0])>
                    {{ $value }}
                </x-ui.table.cell>
            @endforeach
        </x-ui.table.row>
    @endforeach

    @if ($table->hasTotals())
        <x-slot:foot>
            <tr class="block p-3 md:table-row md:p-0">
                @foreach ($table->totals() as $cell => $value)
                    <td @class([
                            'block px-0 py-1 font-semibold md:table-cell md:px-4 md:py-3',
                            'text-end' => $table->alignments()[$cell] === 'figure',
                        ])
                        @if ($table->alignments()[$cell] === 'figure') data-numeric @endif>
                        {{ $value }}
                    </td>
                @endforeach
            </tr>
        </x-slot:foot>
    @endif
</x-ui.table>
