{{-- A sheet written out for a reader (see App\Reports\ReadableTable). --}}
@if ($table->isEmpty())
    <div class="empty">{{ __('reports.no_data') }}</div>
@else
    <table class="grid">
        <thead>
            <tr>
                @foreach ($table->headings() as $index => $heading)
                    <th class="{{ $table->alignments()[$index] }}">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>

        <tbody>
            @foreach ($table->rows() as $row)
                <tr @class(['stripe' => $loop->odd])>
                    @foreach ($row as $index => $cell)
                        <td class="{{ $table->alignments()[$index] }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>

        @if ($table->hasTotals())
            <tfoot>
                <tr>
                    @foreach ($table->totals() as $index => $cell)
                        <td class="{{ $table->alignments()[$index] }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
@endif
