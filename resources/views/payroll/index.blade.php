{{-- The month's payroll and the advances (§9). --}}
@extends('layouts.app')

@section('title', __('payroll.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('payroll.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('payroll.subtitle') }}</p>
        </div>

        <livewire:payroll.sheet />
    </div>
@endsection
