{{--
    The persistent limit warnings.

    Banners rather than toasts, because what they report is still true
    after the message would have faded: the expense that caused it is
    saved, and so is the overspend. The red one has no dismiss button at
    all — see the component.

    With nothing to report the root is `hidden` rather than absent: a
    Livewire component has to render a root element, and an element with no
    height still takes a gap from the stack it sits in. The dashboard
    collapses its whole row off this class — see dashboard.blade.php.
--}}
<div @class(['space-y-3', 'hidden' => $banners === []])>
    @foreach ($banners as $banner)
        {{-- One beat the first time this banner is seen (P9.4), and never
             again: it is keyed, so a round trip about something else
             leaves the element — and the layer's memory of it — alone. A
             limit passed just now is a banner that was not here before,
             and that one beats. --}}
        <x-ui.alert-banner wire:key="limit-banner-{{ $banner['key'] }}"
                           data-motion-pulse
                           :variant="$banner['variant']"
                           :icon="$banner['icon']"
                           :title="$banner['title']"
                           :dismissible="$banner['dismissible']">
            <ul class="space-y-1">
                @foreach ($banner['lines'] as $line)
                    <li>{{ $line }}</li>
                @endforeach

                @if ($banner['more'] !== null)
                    <li class="opacity-80">{{ $banner['more'] }}</li>
                @endif
            </ul>

            @if ($banner['reassure'])
                {{-- Said out loud, because somebody who has just seen a red
                     banner appear after pressing Save needs to know that
                     the save went through. --}}
                <p class="mt-2 opacity-80">{{ __('limits.not_blocking') }}</p>
            @endif

            <x-slot:actions>
                {{-- No arrow on it: the button is mirrored by the layout,
                     an icon pointing the way is not.

                     The link carries the state the banner is about: "view
                     details" after "3 categories are over their maximum"
                     is the question "which three", and the page it opens
                     answers that one rather than all three states. --}}
                <x-ui.button size="sm" variant="secondary"
                             :href="route('limits.index', ['state' => $banner['key']])">
                    {{ __('limits.actions.details') }}
                </x-ui.button>
            </x-slot:actions>
        </x-ui.alert-banner>
    @endforeach
</div>
