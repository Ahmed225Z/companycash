{{-- Your own password. Three fields, and the first is the one you have. --}}
<x-ui.card :title="__('account.password.title')" icon="key-round">
    <form wire:submit="save" class="space-y-4">
        <x-ui.input id="password-current"
                    type="password"
                    dir="ltr"
                    autocomplete="current-password"
                    :label="__('account.password.current')"
                    :required="true"
                    :error="$errors->first('current')"
                    wire:model="current" />

        <x-ui.input id="password-new"
                    type="password"
                    dir="ltr"
                    autocomplete="new-password"
                    :label="__('account.password.new')"
                    :hint="__('account.password.hint', ['count' => \App\Support\Format::number(\App\Domain\Access\Passwords::MINIMUM)])"
                    :required="true"
                    :error="$errors->first('password')"
                    wire:model="password" />

        <x-ui.input id="password-confirmation"
                    type="password"
                    dir="ltr"
                    autocomplete="new-password"
                    :label="__('account.password.confirm')"
                    :required="true"
                    wire:model="password_confirmation" />

        <x-ui.button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">
            {{ __('account.password.action') }}
        </x-ui.button>
    </form>
</x-ui.card>
