{{--
    The accounts, one row each, with what has gone out of them.

    Four verbs on a row and each one is refused rather than hidden where
    it would be wrong: an account with spending behind it cannot be
    deleted (switch it off instead), and the default cannot be switched
    off at all. The badge says which one is the default, because that is
    the row every expense that names nothing lands on.
--}}
@php
    use App\Support\Format;

    $columns = [
        'account' => '',
        'type' => 'md:w-40',
        'spending' => 'md:w-48',
        'actions' => 'md:w-56',
    ];
@endphp

<div>
    <x-ui.card :title="__('accounts.title')" icon="wallet">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">{{ __('accounts.subtitle') }}</p>

            <x-ui.button variant="secondary" size="sm" icon="plus" wire:click="create">
                {{ __('accounts.actions.create') }}
            </x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column :class="$columns['account']">
                        {{ __('accounts.columns.account') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['type']">
                        {{ __('accounts.fields.type') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['spending']" align="end" :numeric="true">
                        {{ __('accounts.columns.spending') }}
                    </x-ui.table.column>

                    <x-ui.table.column :class="$columns['actions']" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @foreach ($accounts as $account)
                    @php($paid = $usage[$account->id] ?? null)

                    <x-ui.table.row wire:key="account-{{ $account->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $account->name }}

                                @if ($account->is_default)
                                    <x-ui.badge size="sm" variant="info">
                                        {{ __('accounts.state.default') }}
                                    </x-ui.badge>
                                @endif

                                @unless ($account->is_active)
                                    <x-ui.badge size="sm" variant="neutral">
                                        {{ __('accounts.state.inactive') }}
                                    </x-ui.badge>
                                @endunless
                            </span>
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['type']" :muted="true">
                            {{ $account->type->label() }}
                        </x-ui.table.cell>

                        {{-- What left this account, and how many payments.
                             One side of the balance in §10: what comes in
                             arrives with the income module. --}}
                        <x-ui.table.cell :class="$columns['spending']" align="end" :numeric="true">
                            @if ($paid === null)
                                <span class="text-caption text-ink-subtle">{{ __('accounts.no_spending') }}</span>
                            @else
                                <span class="block text-body">{{ money($paid['total']) }}</span>

                                <span class="block text-caption text-ink-subtle">
                                    {{ trans_choice('dashboard.charts.payments', $paid['count'], [
                                        'count' => Format::number($paid['count']),
                                    ]) }}
                                </span>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell :class="$columns['actions']" align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                <x-ui.button size="sm"
                                             variant="ghost"
                                             icon="pencil"
                                             wire:click="edit({{ $account->id }})">
                                    {{ __('common.actions.edit') }}
                                </x-ui.button>

                                @unless ($account->is_default)
                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="check"
                                                 wire:click="makeDefault({{ $account->id }})">
                                        {{ __('accounts.actions.make_default') }}
                                    </x-ui.button>

                                    <x-ui.button size="sm"
                                                 :variant="$account->is_active ? 'ghost' : 'secondary'"
                                                 :icon="$account->is_active ? 'eye-off' : 'eye'"
                                                 wire:click="toggle({{ $account->id }})">
                                        {{ __($account->is_active ? 'accounts.actions.deactivate' : 'accounts.actions.activate') }}
                                    </x-ui.button>

                                    {{-- Offered only where it can work. An
                                         account with payments behind it is
                                         refused by the action as well, and
                                         the message says to switch it off
                                         instead. --}}
                                    @if ($paid === null)
                                        <x-ui.button size="sm"
                                                     variant="ghost"
                                                     icon="trash-2"
                                                     wire:click="remove({{ $account->id }})"
                                                     wire:confirm="{{ __('accounts.confirm_delete', ['name' => $account->name]) }}">
                                            {{ __('common.actions.delete') }}
                                        </x-ui.button>
                                    @endif
                                @endunless
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </div>
    </x-ui.card>

    {{-- Add an account, or rename one. The flag and the switch are not on
         it: both are changes to the list rather than to this row, and both
         can be refused — see the actions behind them. --}}
    <x-ui.drawer :name="\App\Livewire\Treasury\Accounts::DIALOG"
                 :title="$heading"
                 :description="__('accounts.form.subtitle')"
                 width="sm">
        <form wire:submit="save" id="account-form" class="space-y-6">
            <x-ui.input id="account-name-ar"
                        :label="__('accounts.fields.name_ar')"
                        :required="true"
                        :error="$errors->first('name_ar')"
                        wire:model="name_ar" />

            <x-ui.input id="account-name-en"
                        dir="ltr"
                        :label="__('accounts.fields.name_en')"
                        :required="true"
                        :error="$errors->first('name_en')"
                        wire:model="name_en" />

            <x-ui.select id="account-type"
                         :label="__('accounts.fields.type')"
                         :options="$types"
                         :selected="$type"
                         :required="true"
                         :hint="__('accounts.hints.type')"
                         :error="$errors->first('type')"
                         wire:model="type" />
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="account-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
