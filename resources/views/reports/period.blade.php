{{--
    The period, as a document.

    Not a screen printed: a screen is twelve widgets answering twelve
    questions at once, and a report is one reading of one period that
    somebody signs off, files or sends on. So it keeps the order a reader
    of a report expects — who it is from and what it covers, what the
    period came to, the shape of it, what went over, then the detail — and
    the figures in it are the dashboard's own, read rather than recomputed
    (see App\Reports\PeriodReport).

    Everything here is markup and translated text. The styling is in
    resources/reports/document.css, which the PDF engine is handed
    separately — the note at the top of that file says why.
--}}
<htmlpagefooter name="footer">
    <table class="footer">
        <tr>
            <td>{{ __('reports.generated_at', ['date' => $report->printedAt()]) }}</td>
            <td class="page">{{ __('reports.document.page', ['page' => '{PAGENO}', 'total' => '{nbpg}']) }}</td>
        </tr>
    </table>
</htmlpagefooter>

<table class="masthead">
    <tr>
        {{-- The company's mark and the company's name: a report is read
             by whoever it is sent to, and what they have to recognise at
             the top of it is the company, not the software that printed
             it. Both fall back to the system's own when nothing has been
             set (D-068). --}}
        <td class="mark">
            <img src="{{ \App\Support\CompanyMark::source() }}"
                 alt="{{ \App\Support\CompanyMark::name() }}">
        </td>

        <td>
            <div class="name">{{ \App\Support\CompanyMark::name() }}</div>
            <div class="kind">{{ $report->title() }}</div>
        </td>

        <td class="period">
            <div class="headline">{{ $report->period() }}</div>

            @if ($report->dates())
                <div class="dates">{{ $report->dates() }}</div>
            @endif
        </td>
    </tr>
</table>

{{-- What the period came to, and what it is being measured against. --}}
<table class="summary">
    <tr>
        @foreach ($report->summary() as $figure)
            <td>
                <div class="label">{{ $figure['label'] }}</div>

                {{-- The comparison carries the direction as a colour of
                     its own. It is on the span rather than on the figure
                     around it because a colour set on an element always
                     beats one inherited from its parent, whatever the PDF
                     engine makes of two class rules of equal weight. --}}
                <div class="value">
                    @if ($loop->index === 1 && $report->direction() !== 'flat')
                        <span class="{{ $report->direction() === 'up' ? 'rise' : 'fall' }}">{{ $figure['value'] }}</span>
                    @else
                        {{ $figure['value'] }}
                    @endif
                </div>

                @if ($figure['note'])
                    <div class="note">{{ $figure['note'] }}</div>
                @endif
            </td>
        @endforeach
    </tr>
</table>

{{-- The shape of the period. The picture carries the bars and the row
     under it carries the words — an SVG is laid out by the PDF engine's
     own renderer, which does not join Arabic (D-053). --}}
@unless ($report->chart->isEmpty())
    <h2>{{ __('reports.document.sections.chart') }}</h2>

    <div class="scale">{{ __('reports.document.peak', ['value' => \App\Support\Format::money($report->chart->peak())]) }}</div>

    <div class="chart">
        <img src="{{ $report->chart->source() }}" alt="{{ __('reports.document.sections.chart') }}">
    </div>

    <table class="axis">
        <tr>
            @foreach ($report->chart->labels() as $label)
                <td>{{ $label }}</td>
            @endforeach
        </tr>
    </table>
@endunless

{{-- The categories that were over when the period closed. The section
     disappears entirely when there were none: a heading above an empty
     table reads as a system that failed to check. --}}
@if ($report->exceeded() !== [])
    <h2>{{ __('reports.document.sections.exceeded') }}</h2>

    <div class="lede">
        {{ __('reports.document.overspend', [
            'count' => \App\Support\Format::number(count($report->exceeded())),
            'total' => $report->overspend(),
        ]) }}
    </div>

    <table class="grid alarm">
        <thead>
            <tr>
                <th>{{ __('exports.columns.name') }}</th>
                <th class="figure">{{ __('limits.fields.spent') }}</th>
                <th class="figure">{{ __('limits.fields.max') }}</th>
                <th class="figure">{{ __('limits.fields.over_amount') }}</th>
                <th class="figure">{{ __('limits.fields.percent_used') }}</th>
            </tr>
        </thead>

        <tbody>
            @foreach ($report->exceeded() as $row)
                <tr @class(['stripe' => $loop->odd])>
                    <td>{{ $row['name'] }}</td>
                    <td class="figure">{{ $row['spent'] }}</td>
                    <td class="figure">{{ $row['max'] }}</td>
                    <td class="figure over">{{ $row['over'] }}</td>
                    <td class="figure">{{ $row['used'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- The detail: the period export's own sheet, written out for a reader.
     Same rows, same totals, same owner — see App\Reports\ReadableTable. --}}
<h2>{{ __('reports.document.sections.categories') }}</h2>

@if ($report->table->isEmpty())
    <div class="empty">{{ __('reports.no_data') }}</div>
@else
    <table class="grid">
        <thead>
            <tr>
                @foreach ($report->table->headings() as $index => $heading)
                    <th class="{{ $report->table->alignments()[$index] }}">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>

        <tbody>
            @foreach ($report->table->rows() as $row)
                <tr @class(['stripe' => $loop->odd])>
                    @foreach ($row as $index => $cell)
                        <td class="{{ $report->table->alignments()[$index] }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>

        @if ($report->table->hasTotals())
            <tfoot>
                <tr>
                    @foreach ($report->table->totals() as $index => $cell)
                        <td class="{{ $report->table->alignments()[$index] }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
@endif
