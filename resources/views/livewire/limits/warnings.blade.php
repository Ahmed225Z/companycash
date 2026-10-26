{{--
    The persistent limit warnings.

    Banners rather than toasts, because what they report is still true
    after the message would have faded: the expense that caused it is
    saved, and so is the overspend. The red one has no dismiss button at
    all — see the component.
--}}
<div class="space-y-3">
    @foreach ($banners as $banner)
        <x-ui.alert-banner wire:key="limit-banner-{{ $banner['key'] }}"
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
                     an icon pointing the way is not. --}}
                <x-ui.button size="sm" variant="secondary" :href="route('limits.index')">
                    {{ __('limits.actions.details') }}
                </x-ui.button>
            </x-slot:actions>
        </x-ui.alert-banner>
    @endforeach
</div>
