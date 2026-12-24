{{--
    The employees screen — the people the company pays, and the team each
    of them was on in each month (P12.7).

    The matrix in §4 has no row for the payroll, so the screen opens
    behind row 9, the same permission the accounts and the trail are
    behind: a salary and a hiring date belong to whoever decides who the
    people are. The month's payroll sheet itself is P14.1 (D-079).

    The department history is not a column on this screen; it is a drawer
    of its own, because a move is a dated line and not an edit.
--}}
@extends('layouts.app')

@section('title', __('employees.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('employees.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('employees.subtitle') }}</p>
        </div>

        <livewire:employees.table />
    </div>

    {{-- Beside the table rather than inside it: both are opened from a
         row, and neither is a section of the page. --}}
    <livewire:employees.form />

    <livewire:employees.departments />
@endsection
