@extends('layouts.app')

@section('title', __('categories.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('categories.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('categories.subtitle') }}</p>
        </div>

        {{-- Here too: this is where a limit is set, and setting one below
             what a category has already spent is the other way to end up
             over it. --}}
        <livewire:limits.warnings :exceeded-only="true" />

        <livewire:categories.tree />
    </div>

    {{-- The drawer and the confirmation live beside the tree rather than
         inside it: both are opened from a row, and neither wants to be
         re-rendered every time a filter changes — and neither is a
         section of the page, so neither is in the group of them. --}}
    <livewire:categories.form />

    <livewire:categories.delete-dialog />
@endsection
