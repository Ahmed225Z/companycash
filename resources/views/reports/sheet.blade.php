{{-- A report that is its table: see App\Reports\SheetReport. --}}
@include('reports.partials.masthead')

@if ($report->type->note() !== null)
    <div class="lede">{{ $report->type->note() }}</div>
@endif

@include('reports.partials.table', ['table' => $report->table])

@include('reports.partials.client-costs', ['table' => $report->clientCosts])
