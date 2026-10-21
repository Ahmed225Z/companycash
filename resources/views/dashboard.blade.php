@extends('layouts.app')

@section('title', __('common.dashboard'))

@section('content')
    <h1 class="text-h1">{{ __('common.dashboard') }}</h1>

    <p class="mt-2 text-caption text-ink-subtle">
        {{ __('common.dashboard_placeholder') }}
    </p>
@endsection
