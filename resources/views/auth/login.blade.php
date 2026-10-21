@extends('layouts.guest')

@section('title', __('common.login_title'))

@section('content')
    <div class="w-full max-w-md">
        {{-- Before anyone is signed in, and before they can read the form. --}}
        <div class="mb-4 flex justify-center">
            <x-language-switcher />
        </div>

        <div class="rounded-card border border-line bg-surface bg-kpi-sheen p-8 shadow-md">
            <h1 class="text-h1">{{ __('common.login_title') }}</h1>
            <p class="mt-2 text-caption text-ink-subtle">{{ __('common.login_subtitle') }}</p>

            <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
                @csrf

                <div>
                    <label for="email" class="block text-sm font-medium">{{ __('common.email') }}</label>
                    <input id="email"
                           name="email"
                           type="email"
                           value="{{ old('email') }}"
                           required
                           autofocus
                           autocomplete="username"
                           dir="ltr"
                           class="mt-2 block w-full rounded-control border border-line-strong bg-surface-sunken px-3 py-2 text-start outline-none transition focus:border-brand-500">
                    @error('email')
                        <p class="mt-2 text-sm text-danger-ink">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium">{{ __('common.password') }}</label>
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autocomplete="current-password"
                           dir="ltr"
                           class="mt-2 block w-full rounded-control border border-line-strong bg-surface-sunken px-3 py-2 text-start outline-none transition focus:border-brand-500">
                    @error('password')
                        <p class="mt-2 text-sm text-danger-ink">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-center gap-2 text-sm text-ink-muted">
                    <input type="checkbox" name="remember" value="1" class="rounded border-line-strong accent-brand-500">
                    {{ __('common.remember_me') }}
                </label>

                <button type="submit"
                        class="w-full rounded-control bg-brand-gradient px-4 py-2.5 font-medium text-white shadow-glow transition hover:brightness-110">
                    {{ __('common.login') }}
                </button>
            </form>
        </div>
    </div>
@endsection
