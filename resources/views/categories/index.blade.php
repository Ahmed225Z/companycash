@extends('layouts.app')

@section('title', __('categories.title'))

@section('content')
    <div class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('categories.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('categories.subtitle') }}</p>
        </div>

        <livewire:categories.tree />
    </div>
@endsection
