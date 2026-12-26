{{--
    Data in and out.

    Two cards and they are the two directions. The screen exists rather
    than these buttons being hung off the settings page because this is
    where the sidebar has been pointing all along: "import and export",
    keywords "backup استيراد تصدير" (D-055).

    The backup is first and the import second, in that order, because the
    backup card is what tells a reader where restoring lives — and
    restoring is the import, which recognises a backup by its contents
    rather than by a tab somebody had to find (D-060).
--}}
@extends('layouts.app')

@section('title', __('exports.title'))

@section('content')
    <div data-motion="card" data-motion-children data-motion-scroll class="space-y-6">
        <h1 class="text-h1">{{ __('exports.title') }}</h1>

        {{-- Row 10 of the matrix is two abilities, and this is the second
             one: the office manager brings a file in, and taking the whole
             database out is the manager's (D-073). The card is not drawn
             at all rather than drawn and refused at the link. --}}
        @can('data.backup')
        <x-ui.card :title="__('exports.backup.title')"
                   :subtitle="__('exports.backup.holds')"
                   icon="database"
                   class="max-w-2xl">
            <div class="space-y-4">
                <p class="text-caption text-ink-subtle">{{ __('exports.backup.excludes') }}</p>

                <p class="text-caption text-ink-subtle">{{ __('exports.backup.restore') }}</p>

                {{-- A plain link: the file is streamed straight out of the
                     database, so nothing here has any state to send with
                     the request. --}}
                <x-ui.button :href="route('data.backup')" icon="download" variant="primary">
                    {{ __('exports.backup.action') }}
                </x-ui.button>

                {{-- The daily ones (§13). When there are none the card says
                     so, because a schedule nobody set up is silent. --}}
                @inject('vault', 'App\Backups\Vault')
                @php($kept = $vault->files())

                <div class="border-t border-line pt-4">
                    <h3 class="text-body font-medium">{{ __('exports.backup.daily.title') }}</h3>

                    @if ($kept === [])
                        <p class="mt-1 text-caption text-ink-subtle">{{ __('exports.backup.daily.empty') }}</p>
                    @else
                        <ul class="mt-2 max-h-56 space-y-1 overflow-y-auto">
                            @foreach ($kept as $file)
                                <li class="flex items-center justify-between gap-3">
                                    <a href="{{ route('data.backups.show', $file['name']) }}"
                                       class="text-body text-brand-ink hover:underline">
                                        {{ \App\Support\Format::dateTime($file['at']) }}
                                    </a>

                                    <span class="text-caption text-ink-subtle" data-numeric>
                                        {{ __('exports.tray.size', ['size' => \App\Support\Format::number(max(1, (int) round($file['size'] / 1024)))]) }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </x-ui.card>
        @endcan

        <x-ui.card :title="__('imports.title')"
                   :subtitle="__('imports.subtitle')"
                   icon="upload">
            <livewire:imports.wizard />
        </x-ui.card>

        @can('settings.manage')
            <x-ui.card :title="__('imports.batches.title')"
                       :subtitle="__('imports.batches.subtitle')"
                       icon="history">
                <livewire:imports.history />
            </x-ui.card>
        @endcan
    </div>
@endsection
