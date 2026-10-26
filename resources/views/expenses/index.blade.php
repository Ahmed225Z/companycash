@extends('layouts.app')

@section('title', __('expenses.title'))

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('expenses.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('expenses.subtitle') }}</p>
        </div>

        <livewire:expenses.table />

        {{-- The drawer and the confirmation live beside the table rather
             than inside it: both are opened from a row, and neither wants
             to be re-rendered every time a filter changes. --}}
        <livewire:expenses.form />

        <livewire:expenses.delete-dialog />
    </div>
@endsection
