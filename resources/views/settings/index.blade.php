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

        {{-- The rates and the thresholds, which are timelines and not
             values: §2's seventh principle, and §15-4 as a card. They are
             apart from the settings above because the difference is
             real — a value replaces the old one, and a dated rate leaves
             it where it was (P12.8). --}}
        <livewire:settings.dated />

        {{-- The places the money sits (§3-5). On this screen and not in
             the sidebar: the permission matrix has no row for the
             accounts, so they belong with the settings and the tree —
             see App\Livewire\Treasury\Accounts. --}}
        <livewire:treasury.accounts />
    </div>
@endsection
