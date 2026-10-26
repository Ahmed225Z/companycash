@extends('layouts.app')

@section('title', __('categories.title'))

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('categories.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('categories.subtitle') }}</p>
        </div>

        <livewire:categories.tree />

        {{-- The drawer and the confirmation live beside the tree rather
             than inside it: both are opened from a row, and neither wants
             to be re-rendered every time a filter changes. --}}
        <livewire:categories.form />

        <livewire:categories.delete-dialog />
    </div>
@endsection
