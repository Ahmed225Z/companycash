{{--
    The months and their locks (§4 row 4, P12.11).
--}}
@extends('layouts.app')

@section('title', __('periods.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('periods.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('periods.subtitle') }}</p>
        </div>

        <livewire:periods.table />
    </div>
@endsection
