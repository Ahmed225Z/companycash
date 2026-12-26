{{-- What was spent on clients (§3-4). It is under the company's spending
     and in none of its totals, and the line above it says so. --}}
@unless ($table === null || $table->isEmpty())
    <h2>{{ __('reports.client_costs.title') }}</h2>

    <div class="lede">{{ __('reports.client_costs.note') }}</div>

    @include('reports.partials.table', ['table' => $table])
@endunless
