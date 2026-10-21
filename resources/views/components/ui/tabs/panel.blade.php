{{--
    A panel names only itself; which group it belongs to and which tab is
    showing both come down from <x-ui.tabs> through @aware, so a panel can
    never be wired to the wrong tab.
--}}
@aware(['name', 'active' => null])

@props(['panel'])

<div role="tabpanel"
     id="tabpanel-{{ $name }}-{{ $panel }}"
     data-tab-panel="{{ $panel }}"
     aria-labelledby="tab-{{ $name }}-{{ $panel }}"
     tabindex="0"
     @if ($panel !== $active) hidden @endif
     {{ $attributes->class('focus-visible:outline-none') }}>
    {{ $slot }}
</div>
