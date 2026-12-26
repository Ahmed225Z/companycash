{{--
    What is waiting for approval (§4 row 3, D-085).
--}}
@extends('layouts.app')

@section('title', __('approvals.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('approvals.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('approvals.subtitle') }}</p>
        </div>

        <livewire:approvals.queue />
    </div>
@endsection
