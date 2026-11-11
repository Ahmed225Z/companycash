@extends('layouts.app')

@section('title', __('trash.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('trash.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('trash.subtitle') }}</p>
        </div>

        <livewire:trash.bin />
    </div>
@endsection
