{{--
    The accounts screen — row 9 of the matrix, and the only screen that can
    change who reaches every other one.

    The permission table underneath is not documentation that somebody has
    to remember to update: it is the matrix itself, read out of
    App\Domain\Access\Enums\Role, which is the same list the Gates answer
    from. So "what will this person be able to do?" is answered on the
    screen where the question is asked, and it cannot drift from what the
    system actually does (D-073).
--}}
@php
    use App\Domain\Access\Enums\Ability;
    use App\Domain\Access\Enums\Role;

    $roles = Role::cases();
@endphp

@extends('layouts.app')

@section('title', __('users.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <div>
            <h1 class="text-h1">{{ __('users.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('users.subtitle') }}</p>
        </div>

        <livewire:users.table />

        <x-ui.card :title="__('users.matrix.title')" icon="shield-check">
            <p class="mb-4 text-caption text-ink-subtle">{{ __('users.matrix.subtitle') }}</p>

            <div class="grid gap-3 sm:grid-cols-3">
                @foreach ($roles as $role)
                    <div class="rounded-control border border-line bg-surface-sunken p-3">
                        <p class="text-body font-medium">{{ $role->label() }}</p>
                        <p class="mt-1 text-caption text-ink-subtle">{{ $role->description() }}</p>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                <x-ui.table :zebra="false">
                    <x-slot:head>
                        <x-ui.table.column>
                            {{ __('users.matrix.ability') }}
                        </x-ui.table.column>

                        @foreach ($roles as $role)
                            <x-ui.table.column align="center" class="md:w-32">
                                {{ $role->label() }}
                            </x-ui.table.column>
                        @endforeach
                    </x-slot:head>

                    @foreach (Ability::cases() as $ability)
                        <x-ui.table.row wire:key="ability-{{ $ability->value }}">
                            <x-ui.table.cell>
                                <span class="text-body">{{ $ability->label() }}</span>
                            </x-ui.table.cell>

                            @foreach ($roles as $role)
                                <x-ui.table.cell align="center">
                                    @if ($role->allows($ability))
                                        <x-ui.icon name="check" :size="16" class="text-success-ink" />

                                        <span class="sr-only">{{ __('users.matrix.allowed') }}</span>
                                    @else
                                        <x-ui.icon name="minus" :size="16" class="text-ink-subtle" />

                                        <span class="sr-only">{{ __('users.matrix.denied') }}</span>
                                    @endif
                                </x-ui.table.cell>
                            @endforeach
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            </div>

            <p class="mt-4 text-caption text-ink-subtle">
                {{ __('users.matrix.window', ['days' => \App\Support\Format::number(Role::OFFICE_MANAGER_WINDOW_DAYS)]) }}
            </p>
        </x-ui.card>
    </div>

    {{-- Beside the table rather than inside it: it is opened from a row,
         and it is not a section of the page. --}}
    <livewire:users.form />
@endsection
