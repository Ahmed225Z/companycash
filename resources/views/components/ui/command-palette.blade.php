{{--
    ⌘K. A native <dialog> again, so focus is trapped and Escape closes it
    without a line of our own code, with a filter over a flat list of
    commands on top.

    Matching is done on a lowercased haystack built in PHP — including a
    `keywords` field — so a command can be found by a word that is not in
    its own label, and so the browser never has to normalise Arabic text to
    decide what matches.
--}}
@props([
    'commands' => [],
    'placeholder' => null,
])

<dialog id="dialog-command-palette"
        data-dialog
        data-dialog-light-dismiss
        data-command-palette
        aria-label="{{ __('common.command_palette') }}"
        class="m-auto mt-[12vh] w-[calc(100%-2rem)] max-w-xl self-start rounded-modal border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-black/50 backdrop:backdrop-blur-sm">
    <div class="flex items-center gap-3 border-b border-line px-4">
        <x-ui.icon name="search" :size="18" class="text-ink-subtle" />

        <input type="search"
               data-command-input
               autocomplete="off"
               role="combobox"
               aria-expanded="true"
               aria-controls="command-palette-results"
               aria-autocomplete="list"
               placeholder="{{ $placeholder ?? __('common.command_placeholder') }}"
               class="h-14 w-full border-0 bg-transparent text-body text-ink outline-none placeholder:text-ink-subtle">

        <kbd class="hidden shrink-0 rounded-control border border-line px-1.5 py-0.5 text-caption text-ink-subtle sm:block">
            {{ __('common.key_escape') }}
        </kbd>
    </div>

    <ul id="command-palette-results" role="listbox" class="max-h-80 overflow-y-auto p-2">
        @foreach ($commands as $command)
            <li role="option" aria-selected="false">
                <a href="{{ $command['url'] ?? '#' }}"
                   data-command
                   data-haystack="{{ \Illuminate\Support\Str::lower(($command['label'] ?? '').' '.($command['keywords'] ?? '')) }}"
                   class="flex items-center gap-3 rounded-control px-3 py-2.5 text-body text-ink transition hover:bg-surface-sunken aria-current:bg-surface-sunken">
                    <x-ui.icon :name="$command['icon'] ?? 'arrow-right'" :size="16" class="text-ink-subtle" />

                    <span class="min-w-0 flex-1 truncate">{{ $command['label'] ?? '' }}</span>

                    @if (! empty($command['group']))
                        <span class="shrink-0 text-caption text-ink-subtle">{{ $command['group'] }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>

    <p data-command-empty hidden class="px-4 py-8 text-center text-caption text-ink-subtle">
        {{ __('common.no_results') }}
    </p>
</dialog>
