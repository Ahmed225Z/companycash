{{--
    The income screen (§6, P12.10): the collections, and the drawer that
    records one. Row 1 of the matrix — the same two roles as the expenses.
--}}
@extends('layouts.app')

@section('title', __('income.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('income.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('income.subtitle') }}</p>
        </div>

        <livewire:income.table />
    </div>

    <livewire:income.form />
@endsection
