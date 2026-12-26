@extends('layouts.app')

@section('title', __('my_sales.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('my_sales.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('my_sales.subtitle') }}</p>
        </div>

        <livewire:reporting.my-sales />
    </div>
@endsection
