@extends('layouts.app')

@section('title', __('common.dashboard'))

@section('content')
    <h1 class="text-h1">{{ __('common.dashboard') }}</h1>

    <p class="mt-2 text-caption text-ink-subtle">
        {{ __('common.dashboard_placeholder') }}
    </p>

    {{-- The standing warning row. The spec puts it here, above everything
         the dashboard will eventually show, because a limit that has been
         passed is the one thing on this screen that needs an answer. --}}
    <div class="mt-6">
        <livewire:limits.warnings />
    </div>

    {{-- The figures themselves are P7. This is here because recording an
         expense is what somebody opening the dashboard came to do, and the
         row is the same component the expenses table carries. --}}
    <div class="mt-6">
        <livewire:expenses.quick-add />
    </div>

    <livewire:expenses.form />
@endsection
