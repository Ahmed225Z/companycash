{{--
    The person's own screen.

    It exists because §4 made the settings the manager's alone, and the one
    card on that screen which was never a system setting — the language
    this browser reads in — belongs to whoever is reading it (D-073). It is
    also where a salesperson lands until the clients and the commission
    have screens of their own (P12.6, P14.2), which is why it says in full
    what this account may do rather than leaving them at an empty page.

    No Livewire here: nothing on it is a round trip. The language switcher
    posts a form of its own, and the password field arrives with P12.15 —
    §13's "changed by the person themselves" — as a component beside these
    cards. Until then a new password comes from the manager, through the
    reset on the accounts screen.
--}}
@php
    use App\Domain\Access\Enums\Ability;

    $user = auth()->user();
    $role = $user->role;
@endphp

@extends('layouts.app')

@section('title', __('account.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="mx-auto max-w-3xl space-y-6">
        <div>
            <h1 class="text-h1">{{ __('account.title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('account.subtitle') }}</p>
        </div>

        <x-ui.card :title="__('account.who.title')" icon="user">
            <div class="flex items-start gap-4">
                <x-ui.avatar :name="$user->name" size="lg" />

                <div class="min-w-0 space-y-1">
                    <p class="text-h3">{{ $user->name }}</p>

                    <p class="truncate text-caption text-ink-subtle" dir="ltr">{{ $user->email }}</p>

                    @if ($role !== null)
                        <p class="pt-1">
                            <x-ui.badge variant="neutral">{{ $role->label() }}</x-ui.badge>
                        </p>
                    @endif
                </div>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('account.abilities.title')" icon="shield-check">
            @if ($role === null)
                <x-ui.alert-banner variant="warning">
                    {{ __('account.abilities.none') }}
                </x-ui.alert-banner>
            @else
                <p class="mb-3 text-caption text-ink-subtle">{{ $role->description() }}</p>

                <ul class="space-y-2">
                    @foreach ($role->abilities() as $ability)
                        <li class="flex items-center gap-2 text-body">
                            <x-ui.icon name="check" :size="16" class="shrink-0 text-success-ink" />

                            {{ $ability->label() }}
                        </li>
                    @endforeach
                </ul>

                @if ($role->allows(Ability::ModifyEntry) && $role->modifyWindowDays() !== null)
                    <p class="mt-3 text-caption text-ink-subtle">
                        {{ __('account.abilities.window', [
                            'days' => \App\Support\Format::number($role->modifyWindowDays()),
                        ]) }}
                    </p>
                @endif
            @endif
        </x-ui.card>

        {{-- The one control that was on the settings screen and was never
             a system setting: it writes this browser's session, so it
             changes what this person reads and nobody else (D-068). --}}
        <x-ui.card :title="__('account.preferences.title')" icon="languages">
            <x-ui.field :label="__('account.preferences.language')"
                        :hint="__('account.preferences.language_hint')">
                <x-language-switcher />
            </x-ui.field>
        </x-ui.card>
    </div>
@endsection
