@extends('layouts.app')

@section('title', __('indicators.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('indicators.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('indicators.subtitle') }}</p>
        </div>

        <livewire:reporting.indicators />
    </div>
@endsection
