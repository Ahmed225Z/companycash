{{--
    The reports screen.

    It exists because the other screens each answer one question well and
    none of them answers "give me this period grouped by payment method,
    as a file I can send". The seven reports behind it are readings this
    system already has — the whole point is that a report is never a new
    figure (D-067) — and what is new here is the one place where a reader
    chooses a reading, sees it, and takes it away.
--}}
@extends('layouts.app')

@section('title', __('reports.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('reports.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('reports.subtitle') }}</p>
        </div>

        <livewire:reports.builder />
    </div>
@endsection
