{{--
    The base data screen — section 5 of the specification, in four cards.

    It sits behind the wide half of row 5 of the matrix ("the clients and
    the services"), so the office manager maintains these lists and the
    salesperson never sees the screen. One field inside it is narrower
    still: a service's tax rate is row 8, the manager's alone, which the
    services card draws read-only for anybody else (D-078).

    The accounts are not here. They were built in P12.5 as a card on the
    settings screen because the matrix has no row for them, and moving
    them now would move a screen somebody has already learned.
--}}
@extends('layouts.app')

@section('title', __('base_data.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('base_data.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('base_data.subtitle') }}</p>
        </div>

        <livewire:catalog.services />

        <livewire:catalog.cost-types />

        <livewire:clients.sources />

        <livewire:treasury.rates />
    </div>
@endsection
