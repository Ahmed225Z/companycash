@extends('layouts.app')

@section('title', __('dashboard.title'))

{{--
    The period the whole screen is read over. It hangs in the topbar
    because that is where the specification puts it, and it is put there by
    this screen rather than by the layout: it is the dashboard's filter,
    and a screen with its own filters in the query string should not have
    to argue with a second one it never asked for.
--}}
@section('topbar')
    <livewire:dashboard.period />
@endsection

@section('content')
    <div>
        <h1 class="text-h1">{{ __('dashboard.title') }}</h1>

        {{-- Whatever the company calls itself in the settings, and the
             name in the translations until somebody says otherwise. --}}
        <p class="mt-2 text-caption text-ink-subtle">
            {{ __('dashboard.subtitle', ['company' => \App\Support\CompanyMark::name()]) }}
        </p>
    </div>

    {{--
        Twelve columns, as the design system says, and every widget states
        how many of them it takes — and how many of them it takes on a
        tablet, where there is room for two of anything and not for three:
        a widget that is a half or a third of the widest screen is a half
        here, and the four that are the whole width stay whole (P10.3). The screen reads top to bottom as a
        narrowing question: what the figures are, what needs an answer,
        where the money went, which categories are behind it, when it goes
        out, and what changed since last time.
    --}}
    <div data-motion="card" data-motion-children data-motion-scroll
         class="mt-section grid grid-cols-12 gap-gutter [&>*>*:not(.hidden)]:h-full">
        {{-- Row one: the four figures somebody opens the dashboard to
             read. They keep their own periods — see D-039. --}}
        <div class="col-span-12">
            <livewire:dashboard.kpis />
        </div>

        {{-- Row two: a limit that has been passed is the one thing on this
             screen that needs an answer, so it sits above the detail.

             The healthy dashboard is the common case, and on it this row
             has nothing to say: the cell is taken out of the grid when the
             component renders empty, rather than left behind as a gutter
             between the cards and the detail. --}}
        <div class="col-span-12 has-[>.hidden]:hidden">
            <livewire:limits.warnings />
        </div>

        <div class="col-span-12 md:col-span-6 xl:col-span-8">
            <livewire:dashboard.snapshot />
        </div>

        {{-- Recording an expense is what somebody opening the dashboard
             came to do, and this is the same row the expenses table
             carries. --}}
        <div class="col-span-12 md:col-span-6 xl:col-span-4">
            <livewire:expenses.quick-add />
        </div>

        {{-- The rest of the single figures the specification names, and the
             two short lists nobody could see (P11.3). --}}
        <div class="col-span-12">
            <livewire:dashboard.figures />
        </div>

        {{-- Row three: the shape of the spending, and the split behind it.
             Both follow the period filter — a trend and a share have no
             period of their own, which is exactly what makes them the
             widgets the filter was built for (D-041). --}}
        <div class="col-span-12 md:col-span-6 xl:col-span-8">
            <livewire:dashboard.trend />
        </div>

        <div class="col-span-12 md:col-span-6 xl:col-span-4">
            <livewire:dashboard.distribution />
        </div>

        {{-- Row four: the categories against each other. Two halves of one
             question — the stack is the categories over time, the ranking
             is the same categories against their limits — and they share a
             drill-down the ranking owns (D-043), so clicking Advances in
             the list splits the chart beside it by person. --}}
        <div class="col-span-12 md:col-span-6">
            <livewire:dashboard.stack />
        </div>

        {{-- Twice the height of what stands beside it, so it takes two
             rows and the running total comes up into the second one. --}}
        <div class="col-span-12 md:col-span-6 md:row-span-2">
            <livewire:dashboard.ranking />
        </div>

        {{-- The month against the one before it, beside the ranking; then
             any two categories against each other, across the screen. --}}
        <div class="col-span-12 md:col-span-6">
            <livewire:dashboard.cumulative />
        </div>

        <div class="col-span-12">
            <livewire:dashboard.compare />
        </div>

        {{-- Row five: when the money goes out. A year of days, and the
             same grid read along its rows as the seven weekdays — one
             window, two readings, rather than two cards disagreeing about
             which days they counted (D-045). --}}
        <div class="col-span-12">
            <livewire:dashboard.heatmap />
        </div>

        {{-- Row six: how it left, and what is different about it. The
             movers take the wider half because every row of theirs is a
             sentence — a category, where it was, where it is now. --}}
        <div class="col-span-12 md:col-span-6 xl:col-span-4">
            <livewire:dashboard.accounts />
        </div>

        <div class="col-span-12 md:col-span-6 xl:col-span-8">
            <livewire:dashboard.movers />
        </div>

        {{-- Row seven: the ledger, and the two lists that read it by name
             rather than by category.

             The table is where the dashboard stops being figures: ten rows
             of what was actually recorded, with the quick entry at the top
             of them, so typing an expense and seeing it land are one
             glance. It keeps no period of its own choosing — "latest" is
             not a window (D-048). --}}
        <div class="col-span-12">
            <livewire:dashboard.latest />
        </div>

        {{-- Who took the money, and what gets taken again next month. The
             first follows the filter, because who was paid is a question
             about a period; the second does not, because its rate is an
             average the domain owns six months of. --}}
        <div class="col-span-12 md:col-span-6">
            <livewire:dashboard.beneficiaries />
        </div>

        <div class="col-span-12 md:col-span-6">
            <livewire:dashboard.subscriptions />
        </div>
    </div>

    <livewire:expenses.form />
@endsection
