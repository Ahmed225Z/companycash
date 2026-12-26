@extends('layouts.app')

@section('title', __('limits.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('limits.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('limits.subtitle') }}</p>
        </div>

        <livewire:limits.overview />

        <livewire:limits.overrides />
    </div>
@endsection
