{{-- Cancel and save, at the foot of a drawer or a dialog. --}}
@props(['form'])

<x-ui.button variant="ghost" data-dialog-close>
    {{ __('common.actions.cancel') }}
</x-ui.button>

<x-ui.button type="submit" :form="$form" variant="primary" icon="check" wire:loading.attr="disabled">
    {{ __('common.actions.save') }}
</x-ui.button>
