{{--
    Add a client, or edit one.

    The salesperson field is drawn only for somebody who may manage every
    client. A salesperson adding one is the owner of it — settled by
    App\Domain\Clients\Ownership behind this form, so the importer and the
    API cannot answer differently.

    The duplicate section 5 asks to prevent comes back as an error on the
    name, naming the client already on the list.
--}}
<div>
    <x-ui.drawer :name="\App\Livewire\Clients\Form::DIALOG"
                 :title="$heading"
                 :description="__('clients.form.subtitle')"
                 width="md">
        <form wire:submit="save" id="client-form" class="space-y-6">
            <x-ui.input id="client-form-name"
                        :label="__('clients.fields.name')"
                        :required="true"
                        :error="$errors->first('name')"
                        wire:model="name" />

            <x-ui.input id="client-form-company"
                        :label="__('clients.fields.company')"
                        :hint="__('clients.hints.company')"
                        :error="$errors->first('company')"
                        wire:model="company" />

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.input id="client-form-phone"
                            type="tel"
                            dir="ltr"
                            :label="__('clients.fields.phone')"
                            :hint="__('clients.hints.phone')"
                            :error="$errors->first('phone')"
                            wire:model="phone" />

                <x-ui.input id="client-form-email"
                            type="email"
                            dir="ltr"
                            :label="__('clients.fields.email')"
                            :error="$errors->first('email')"
                            wire:model="email" />
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.input id="client-form-country"
                            :label="__('clients.fields.country')"
                            :error="$errors->first('country')"
                            wire:model="country" />

                <x-ui.select id="client-form-currency"
                             :label="__('clients.fields.default_currency')"
                             :options="$currencies"
                             :selected="$default_currency"
                             :placeholder="__('common.labels.none')"
                             :hint="__('clients.hints.default_currency')"
                             :error="$errors->first('default_currency')"
                             wire:model="default_currency" />
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.select id="client-form-source"
                             :label="__('clients.fields.source')"
                             :options="$sources"
                             :selected="$source_id"
                             :placeholder="__('common.labels.none')"
                             :error="$errors->first('source_id')"
                             wire:model="source_id" />

                <x-ui.date-picker id="client-form-first-deal"
                                  :label="__('clients.fields.first_deal_at')"
                                  :value="$first_deal_at"
                                  :hint="__('clients.hints.first_deal_at')"
                                  :error="$errors->first('first_deal_at')"
                                  wire:model="first_deal_at" />
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                @if ($assigns)
                    <x-ui.select id="client-form-salesperson"
                                 :label="__('clients.fields.salesperson')"
                                 :options="$salespeople"
                                 :selected="$sales_user_id"
                                 :placeholder="__('clients.no_salesperson')"
                                 :hint="__('clients.hints.salesperson')"
                                 :error="$errors->first('sales_user_id')"
                                 wire:model="sales_user_id" />
                @endif

                <x-ui.select id="client-form-status"
                             :label="__('clients.fields.status')"
                             :options="$states"
                             :selected="$status"
                             :required="true"
                             :hint="__('clients.hints.status')"
                             :error="$errors->first('status')"
                             wire:model="status" />
            </div>
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="client-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
