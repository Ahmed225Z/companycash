{{-- The owners' money and the assets (§8). The general manager's alone. --}}
@extends('layouts.app')

@section('title', __('capital.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('capital.title') }}</h1>
            <p class="mt-2 max-w-prose text-caption text-ink-subtle">{{ __('capital.subtitle') }}</p>
        </div>

        <livewire:capital.movements />
    </div>
@endsection
