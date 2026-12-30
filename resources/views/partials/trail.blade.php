{{--
    Where this is, in the bar: the way home, then the screen being read.

    Both ends come from the map the sidebar draws, so a person who may not
    open the dashboard is offered their own first screen as home instead.
    It waits for a wide bar — below that the page's own heading says it.
--}}
@php
    $home = collect(\App\Support\Navigation::items())->firstWhere('available', true);
    $here = \App\Support\Navigation::current();
@endphp

@if ($home !== null && $here !== null)
    <div class="hidden items-center gap-2 lg:flex">
        <x-ui.icon name="house" :size="18" class="text-ink-subtle" />

        <x-ui.breadcrumbs :items="$home['key'] === $here['key']
            ? [['label' => $here['label']]]
            : [['label' => $home['label'], 'url' => $home['url']], ['label' => $here['label']]]" />
    </div>
@endif
