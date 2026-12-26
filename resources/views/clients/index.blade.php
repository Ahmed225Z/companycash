{{--
    The clients screen — row 5 of the matrix, and the first screen the
    salesperson has ever had.

    The row splits in two: the manager and the office manager read every
    client, and the salesperson reads the ones that are theirs. The split
    is a WHERE clause in the component and a policy per row, not a hidden
    column here — see App\Livewire\Clients\Table (D-078).
--}}
@extends('layouts.app')

@section('title', __('clients.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('clients.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('clients.subtitle') }}</p>
        </div>

        <livewire:clients.table />
    </div>

    {{-- Beside the table rather than inside it: it is opened from a row,
         and it is not a section of the page. --}}
    <livewire:clients.form />
@endsection
