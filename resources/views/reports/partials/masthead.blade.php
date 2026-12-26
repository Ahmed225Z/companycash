{{-- The top of every printed report, and the line at the foot of its pages. --}}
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
