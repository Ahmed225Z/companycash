{{--
    Add an account, or edit one.

    Four fields on the way in and three afterwards: a password is set once
    here and changed from the row behind this drawer, never typed into an
    edit form by somebody who meant to change a name.
--}}
<div>
    <x-ui.drawer :name="\App\Livewire\Users\Form::DIALOG"
                 :title="$heading"
                 :description="__('users.form.subtitle')"
                 width="md">
        <form wire:submit="save" id="user-form" class="space-y-6">
            <x-ui.input id="user-name"
                        :label="__('users.fields.name')"
                        :required="true"
                        :error="$errors->first('name')"
                        wire:model="name" />

            <x-ui.input id="user-email"
                        type="email"
                        dir="ltr"
                        :label="__('users.fields.email')"
                        :required="true"
                        :error="$errors->first('email')"
                        wire:model="email" />

            <x-ui.select id="user-role"
                         :label="__('users.fields.role')"
                         :options="$roles"
                         :selected="$role"
                         :required="true"
                         :hint="__('users.hints.role')"
                         :error="$errors->first('role')"
                         wire:model="role" />

            @unless ($editing)
                <x-ui.input id="user-password"
                            type="password"
                            dir="ltr"
                            :label="__('users.fields.password')"
                            :required="true"
                            :hint="__('users.hints.password', ['minimum' => $minimum])"
                            :error="$errors->first('password')"
                            wire:model="password" />
            @endunless
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="user-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
