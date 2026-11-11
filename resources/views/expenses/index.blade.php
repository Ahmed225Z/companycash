@extends('layouts.app')

@section('title', __('expenses.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('expenses.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('expenses.subtitle') }}</p>
        </div>

        {{-- Above the table, because this is the screen where the expense
             that passed a limit was recorded: the save goes through and
             the warning appears here, where the next one is about to be
             typed. The red one only — the dashboard is where the three
             states are read together. --}}
        <livewire:limits.warnings :exceeded-only="true" />

        <livewire:expenses.table />
    </div>

    {{-- The drawer and the confirmation live beside the table rather than
         inside it: both are opened from a row, and neither wants to be
         re-rendered every time a filter changes.

         And they are outside the group of sections above because
         neither is a section: a dialog is nowhere on the page until it is
         over all of it, so there is no arriving for it to do. --}}
    <livewire:expenses.form />

    <livewire:expenses.delete-dialog />
@endsection
