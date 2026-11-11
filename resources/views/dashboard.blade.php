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

        <p class="mt-2 text-caption text-ink-subtle">
            {{ __('dashboard.subtitle', ['company' => __('common.company')]) }}
        </p>
    </div>

    {{--
        Twelve columns, as the design system says, and every widget states
        how many of them it takes. The rows the specification lists — the
        KPI cards, the charts, the heatmap, the lists — land in this grid
        in P7.2 onwards; what is here now is the frame they land in, and
        the one widget that proves the filter reaches them.
    --}}
    <div class="mt-section grid grid-cols-12 gap-gutter">
        {{-- The standing warning row, above everything: a limit that has
             been passed is the one thing here that needs an answer. --}}
        <div class="col-span-12">
            <livewire:limits.warnings />
        </div>

        <div class="col-span-12 xl:col-span-8">
            <livewire:dashboard.snapshot />
        </div>

        {{-- Recording an expense is what somebody opening the dashboard
             came to do, and this is the same row the expenses table
             carries. --}}
        <div class="col-span-12 xl:col-span-4">
            <livewire:expenses.quick-add />
        </div>
    </div>

    <livewire:expenses.form />
@endsection
