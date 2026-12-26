{{-- What the clients owe (§7). --}}
@extends('layouts.app')

@section('title', __('receivables.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('receivables.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('receivables.subtitle') }}</p>
        </div>

        <livewire:receivables.table />
    </div>

    {{-- The collection that pays one is recorded in the income's own drawer. --}}
    <livewire:income.form />
@endsection
