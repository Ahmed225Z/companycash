{{--
    The trail: every change the system has recorded, newest first.

    One screen, one table, and nothing on it that can be clicked to change
    anything — the whole value of a record is that it is not an interface
    to the thing it records.
--}}
@extends('layouts.app')

@section('title', __('audit.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('audit.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('audit.subtitle') }}</p>
        </div>

        <livewire:audit.table />
    </div>
@endsection
