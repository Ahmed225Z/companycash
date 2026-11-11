{{--
    The settings screen — the last destination in the sidebar to be built,
    and the one that makes two of its own fields mean something: until it
    existed there was nowhere to put a company's name or its logo, and
    nothing read either of them (D-068).
--}}
@extends('layouts.app')

@section('title', __('settings.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="mx-auto max-w-3xl space-y-6">
        <div>
            <h1 class="text-h1">{{ __('settings.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('settings.subtitle') }}</p>
        </div>

        <livewire:settings.panel />
    </div>
@endsection
