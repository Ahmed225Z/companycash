{{--
    A report, assembled above and read below.

    The form is three fields and two of them are conditional, because
    which filters a report has is part of the report: the subscriptions
    are a rate and have no period, and only the expenses report asks what
    its rows should be (see App\Reports\ReportType).

    The table underneath is not built here. It is the export sheet with
    its figures written out — the same object the workbook and the CSV are
    written from — so the heading row, the cells, the alignment of each
    column and the totals row are all read off it. Nothing in this file
    knows what a report contains, which is why adding one is a case in an
    enum and not a template (D-067).
--}}
<div class="space-y-6">
    <x-ui.card>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-ui.select name="report-type"
                         wire:model.live="type"
                         :label="__('reports.title')"
                         :options="collect($reports)->mapWithKeys(fn ($one) => [$one->value => $one->label()])->all()"
                         :selected="$report->value" />

            @if ($report->usesPeriod())
                <x-ui.select name="report-period"
                             wire:model.live="preset"
                             :label="__('reports.filters.period')"
                             :options="collect($presets)->mapWithKeys(fn ($one) => [$one->value => $one->label()])->all()"
                             :selected="$preset" />
            @endif

            {{-- Only the one report that asks. --}}
            @if ($report->chooses())
                <x-ui.select name="report-group"
                             wire:model.live="group"
                             :label="__('reports.filters.group_by')"
                             :options="collect($groupings)->mapWithKeys(fn ($one) => [$one->value => $one->label()])->all()"
                             :selected="$group" />
            @endif

            @if ($report->filtersIncome())
                <x-ui.select name="report-service"
                             wire:model.live="service"
                             :label="__('reports.columns.service')"
                             :options="$services"
                             :selected="$service"
                             :placeholder="__('reports.filters.all')" />

                <x-ui.select name="report-seller"
                             wire:model.live="seller"
                             :label="__('reports.filters.seller')"
                             :options="$sellers"
                             :selected="$seller"
                             :placeholder="__('reports.filters.all')" />
            @endif

            {{-- The two ends stand on their own: "since March" is a period
                 somebody asks for. --}}
            @if ($report->usesPeriod() && $custom)
                <x-ui.field :label="__('common.date_from')" for="report-from">
                    <input type="date"
                           id="report-from"
                           wire:model.live="from"
                           class="field-control h-10 px-3">
                </x-ui.field>

                <x-ui.field :label="__('common.date_to')" for="report-to">
                    <input type="date"
                           id="report-to"
                           wire:model.live="to"
                           class="field-control h-10 px-3">
                </x-ui.field>
            @endif
        </div>

        {{-- What a reader has to know to read this one, where there is
             something: the window behind a monthly average, or that the
             limits are read as of today. --}}
        @if ($report->note() !== null)
            <p class="mt-4 flex items-start gap-2 text-caption text-ink-subtle">
                <x-ui.icon name="info" :size="14" class="mt-0.5 shrink-0" />
                {{ $report->note() }}
            </p>
        @endif
    </x-ui.card>

    <section class="space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-h4">{{ $report->label() }}</h2>

                {{-- What this report covers and how much of it there is.
                     Both are conditional — two of the reports have no
                     period and an empty one has no rows — so the line is
                     assembled rather than written out, and a report with
                     neither has no line at all instead of a stray dot. --}}
                @php
                    $facts = array_values(array_filter([
                        $report->usesPeriod() ? $period : null,
                        $rows,
                    ]));
                @endphp

                @if ($facts !== [])
                    <p class="mt-1 text-caption text-ink-subtle">
                        @foreach ($facts as $fact)
                            @if (! $loop->first)
                                <span class="mx-1" aria-hidden="true">·</span>
                            @endif

                            {{ $fact }}
                        @endforeach
                    </p>
                @endif
            </div>

            {{-- The report in force, as a file or as a printed page. --}}
            <x-export-menu :report="true" />
        </div>

        @if ($table->isEmpty())
            <x-ui.empty-state icon="file-chart-column" :title="__('reports.no_data')" />
        @else
            <x-report-table :table="$table" :key="'report-'.$report->value" />
        @endif
    </section>

    {{-- §3-4: what was spent on clients, beside the company's spending and
         never inside it. A table of its own, with a line saying so. --}}
    @if ($costs !== null)
        <section class="space-y-3">
            <div>
                <h2 class="text-h4">{{ __('reports.client_costs.title') }}</h2>
                <p class="mt-1 text-caption text-ink-subtle">{{ __('reports.client_costs.note') }}</p>
            </div>

            <x-report-table :table="$costs" key="client-costs" />
        </section>
    @endif
</div>
