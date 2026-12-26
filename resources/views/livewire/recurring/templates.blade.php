{{--
    The templates, the ones that still run first. What each raises waits
    for a person: an expense on the approvals screen, a package on the
    receivables.
--}}
@php
    use App\Domain\Recurring\Enums\RecurringKind;
    use App\Domain\Treasury\Models\ExchangeRate;
    use App\Livewire\Recurring\Templates;
    use App\Support\Format;
@endphp

<div class="space-y-6">
    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">{{ __('recurring.how') }}</p>
            <x-ui.button icon="plus" wire:click="create">{{ __('recurring.actions.create') }}</x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column>{{ __('income.fields.description') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-32">{{ __('recurring.fields.frequency') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36">{{ __('recurring.fields.next_on') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-36" align="end">{{ __('receivables.fields.amount') }}</x-ui.table.column>
                    <x-ui.table.column class="md:w-40" align="end">
                        <span class="sr-only">{{ __('common.labels.actions') }}</span>
                    </x-ui.table.column>
                </x-slot:head>

                @forelse ($templates as $template)
                    <x-ui.table.row wire:key="recurring-{{ $template->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">
                                {{ $template->title }}
                                <x-ui.badge size="sm" :variant="$template->kind === RecurringKind::Expense ? 'warning' : 'info'">{{ $template->kind->label() }}</x-ui.badge>

                                @unless ($template->is_active)
                                    <x-ui.badge size="sm" variant="neutral">{{ __('base_data.state.inactive') }}</x-ui.badge>
                                @endunless
                            </span>
                            <span class="block truncate text-caption text-ink-subtle">
                                {{ implode(' · ', array_filter([$template->category?->name, $template->client?->name, $template->service?->name, $template->beneficiary])) }}
                            </span>
                        </x-ui.table.cell>
                        <x-ui.table.cell :muted="true">{{ $template->frequency->label() }}</x-ui.table.cell>
                        <x-ui.table.cell :numeric="true" align="start">{{ Format::date($template->next_on, 'short') }}</x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true">{{ money($template->amount, $template->currency) }}</x-ui.table.cell>
                        <x-ui.table.cell align="end">
                            <span class="flex flex-wrap items-center justify-end gap-1">
                                <x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $template->id }})">{{ __('common.actions.edit') }}</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" icon="trash-2"
                                             wire:click="remove({{ $template->id }})"
                                             wire:confirm="{{ __('recurring.confirm_delete', ['title' => $template->title]) }}">
                                    {{ __('common.actions.delete') }}
                                </x-ui.button>
                            </span>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5">
                            <x-ui.empty-state icon="calendar" :title="__('recurring.empty')" class="border-0" />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
        </div>
    </x-ui.card>

    <x-ui.drawer :name="Templates::DIALOG"
                 :title="__($templateId === null ? 'recurring.actions.create' : 'recurring.actions.edit')"
                 :description="__('recurring.how')"
                 width="md">
        <form wire:submit="save" id="recurring-form" class="space-y-6">
            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.select id="recurring-form-kind"
                             :label="__('recurring.fields.kind')"
                             :options="$kinds"
                             :selected="$kind"
                             :required="true"
                             wire:model.live="kind" />

                <x-ui.select id="recurring-form-frequency"
                             :label="__('recurring.fields.frequency')"
                             :options="$frequencies"
                             :selected="$frequency"
                             :required="true"
                             wire:model="frequency" />
            </div>

            <x-ui.input id="recurring-form-title"
                        :label="__('income.fields.description')"
                        :required="true"
                        :error="$errors->first('title')"
                        wire:model="title" />

            <div class="grid gap-6 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <x-ui.money-input id="recurring-form-amount"
                                      :label="__('receivables.fields.amount')"
                                      :currency="$currency"
                                      :required="true"
                                      :error="$errors->first('amount')"
                                      wire:model="amount" />
                </div>

                @if ($forClient)
                    <x-ui.select id="recurring-form-currency"
                                 :label="__('income.fields.currency')"
                                 :options="$currencies"
                                 :selected="$currency"
                                 :error="$errors->first('currency')"
                                 wire:model.live="currency" />
                @endif
            </div>

            @if ($forClient)
                @if ($currency !== ExchangeRate::base())
                    <p class="text-caption text-ink-subtle">{{ __('recurring.hints.rate') }}</p>
                @endif

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.select id="recurring-form-client"
                                 :label="__('income.fields.client')"
                                 :options="$clients"
                                 :selected="$client_id"
                                 :placeholder="__('income.form.choose')"
                                 :required="true"
                                 :error="$errors->first('client_id')"
                                 wire:model="client_id" />

                    <x-ui.select id="recurring-form-service"
                                 :label="__('income.fields.service')"
                                 :options="$services"
                                 :selected="$service_id"
                                 :placeholder="__('common.labels.none')"
                                 wire:model="service_id" />
                </div>
            @else
                <x-ui.select id="recurring-form-category"
                             :label="__('expenses.fields.category')"
                             :options="$categories"
                             :selected="$expense_category_id"
                             :placeholder="__('income.form.choose')"
                             :required="true"
                             :error="$errors->first('expense_category_id')"
                             wire:model="expense_category_id" />

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.select id="recurring-form-department"
                                 :label="__('expenses.fields.department')"
                                 :options="$departments"
                                 :selected="$department_id"
                                 :placeholder="__('recurring.hints.department')"
                                 wire:model="department_id" />

                    <x-ui.select id="recurring-form-account"
                                 :label="__('expenses.fields.account')"
                                 :options="$accounts"
                                 :selected="$account_id"
                                 :placeholder="__('recurring.hints.account')"
                                 wire:model="account_id" />
                </div>

                <x-ui.input id="recurring-form-beneficiary"
                            :label="__('expenses.fields.beneficiary')"
                            :error="$errors->first('beneficiary')"
                            wire:model="beneficiary" />
            @endif

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.date-picker id="recurring-form-next"
                                  :label="__('recurring.fields.next_on')"
                                  :value="$next_on"
                                  :required="true"
                                  :error="$errors->first('next_on')"
                                  wire:model="next_on" />

                <x-ui.date-picker id="recurring-form-ends"
                                  :label="__('recurring.fields.ends_on')"
                                  :value="$ends_on"
                                  :error="$errors->first('ends_on')"
                                  wire:model="ends_on" />
            </div>

            <x-ui.toggle id="recurring-form-active"
                         :label="__('base_data.fields.is_active')"
                         :checked="$is_active"
                         wire:model="is_active" />
        </form>

        <x-slot:footer>
            <x-dialog-actions form="recurring-form" />
        </x-slot:footer>
    </x-ui.drawer>
</div>
