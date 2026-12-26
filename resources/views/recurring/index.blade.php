{{-- The bills and the packages that come round by themselves (§3-8, §7). --}}
@extends('layouts.app')

@section('title', __('recurring.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('recurring.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('recurring.subtitle') }}</p>
        </div>

        <livewire:recurring.templates />
    </div>
@endsection
