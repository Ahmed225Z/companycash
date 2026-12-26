{{--
    Record a collection, or edit one (§6).

    Five sections, in the order somebody fills them in: who paid and for
    what, how much and into which account, what it cost to deliver, the
    invoice, and — last, right above the save — the summary box. The box
    is RecordIncome::settle on what is on this form, the same call the
    save makes, so what it says is what will be stored (P12.10).

    `.live` only where the answer changes something on screen: the client
    (their salesperson and currency), the service (its kinds of cost and
    its rule), the currency and the day (the suggested rate), and the
    figures the summary is worked out from. `.live.blur` on the figures (in
    Livewire 4 `.blur` alone only syncs and sends nothing), so
    the box is not recomputed on every keystroke.
--}}
@php
    use App\Support\Format;
@endphp

<div>
    <x-ui.drawer :name="\App\Livewire\Income\Form::DIALOG"
                 :title="$heading"
                 :description="__('income.form.subtitle')"
                 width="lg">
        <form wire:submit="save" id="income-form" class="space-y-6">
            {{-- The movement ------------------------------------------- --}}
            <fieldset class="space-y-6">
                <legend class="sr-only">{{ __('income.form.sections.movement') }}</legend>

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.select id="income-form-client"
                                 :label="__('income.fields.client')"
                                 :options="$clients"
                                 :selected="$client_id"
                                 :placeholder="__('income.form.choose')"
                                 :required="true"
                                 :error="$errors->first('client_id')"
                                 wire:model.live="client_id" />

                    <x-ui.select id="income-form-service"
                                 :label="__('income.fields.service')"
                                 :options="$services"
                                 :selected="$service_id"
                                 :placeholder="__('income.form.choose')"
                                 :required="true"
                                 :error="$errors->first('service_id')"
                                 wire:model.live="service_id" />
                </div>

                <x-ui.input id="income-form-description"
                            :label="__('income.fields.description')"
                            :required="true"
                            :error="$errors->first('description')"
                            wire:model="description" />

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.date-picker id="income-form-collected-at"
                                      :label="__('income.fields.collected_at')"
                                      :value="$collected_at"
                                      :required="true"
                                      :error="$errors->first('collected_at')"
                                      wire:model.live="collected_at" />

                    <x-ui.select id="income-form-salesperson"
                                 :label="__('income.fields.salesperson')"
                                 :options="$salespeople"
                                 :selected="$sales_employee_id"
                                 :placeholder="__('common.labels.none')"
                                 :hint="__('income.hints.salesperson')"
                                 :error="$errors->first('sales_employee_id')"
                                 wire:model="sales_employee_id" />
                </div>

                @if ($receivables !== [])
                    <x-ui.select id="income-form-receivable"
                                 :label="__('receivables.fields.receivable')"
                                 :options="$receivables"
                                 :selected="$receivable_id"
                                 :placeholder="__('common.labels.none')"
                                 :hint="__('receivables.hints.receivable')"
                                 :error="$errors->first('receivable_id')"
                                 wire:model="receivable_id" />
                @endif

                {{-- Asked for only over a closed month, and only of whoever may
                     change one: everybody else is refused at the date. --}}
                @if ($asksReason)
                    <x-ui.textarea id="income-form-reason"
                                   :label="__('periods.reason.label')"
                                   :hint="__('periods.reason.hint')"
                                   :rows="2"
                                   :required="true"
                                   :error="$errors->first('reason')"
                                   wire:model="reason" />
                @endif
            </fieldset>

            {{-- The money --------------------------------------------- --}}
            <fieldset class="space-y-6 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('income.form.sections.money') }}
                </legend>

                <div class="grid gap-6 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-ui.money-input id="income-form-amount"
                                          :label="__('income.fields.amount')"
                                          :currency="$currency"
                                          :required="true"
                                          :hint="__('income.hints.amount')"
                                          :error="$errors->first('amount')"
                                          wire:model.live.blur="amount" />
                    </div>

                    <x-ui.select id="income-form-currency"
                                 :label="__('income.fields.currency')"
                                 :options="$currencies"
                                 :selected="$currency"
                                 :required="true"
                                 :error="$errors->first('currency')"
                                 wire:model.live="currency" />
                </div>

                {{-- The rate is asked for only where there is something to
                     convert, and it opens on the last one recorded on or
                     before the day — a suggestion, typed over freely. --}}
                @if ($currency !== $base)
                    <x-ui.input id="income-form-fx-rate"
                                type="number"
                                step="0.0001"
                                min="0"
                                dir="ltr"
                                :label="__('income.fields.fx_rate')"
                                :required="true"
                                :hint="$suggestion
                                    ? __('income.hints.fx_rate', ['currency' => $currency, 'rate' => Format::number($suggestion->rate, 4), 'date' => Format::date($suggestion->rate_date, 'short')])
                                    : __('income.hints.fx_rate_none', ['currency' => $currency])"
                                :error="$errors->first('fx_rate')"
                                wire:model.live.blur="fx_rate" />
                @endif

                <div class="grid gap-6 sm:grid-cols-2">
                    <x-ui.select id="income-form-account"
                                 :label="__('income.fields.account')"
                                 :options="$accounts"
                                 :selected="$account_id"
                                 :required="true"
                                 :error="$errors->first('account_id')"
                                 wire:model="account_id" />

                    <div class="sm:pt-6">
                        <x-ui.toggle id="income-form-tax-invoice"
                                     :label="__('income.fields.is_tax_invoice')"
                                     :description="__('income.hints.is_tax_invoice')"
                                     :checked="$is_tax_invoice"
                                     wire:model.live="is_tax_invoice" />
                    </div>
                </div>
            </fieldset>

            {{-- The direct costs -------------------------------------- --}}
            <fieldset class="space-y-4 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('income.form.sections.costs') }}
                </legend>

                <p class="text-caption text-ink-subtle">{{ __('income.hints.costs') }}</p>

                @if ($multiplies && $multiplier !== null)
                    <p class="text-caption text-ink-muted" data-numeric>
                        {{ __('income.hints.multiplier', ['factor' => Format::number($multiplier, 4)]) }}
                    </p>
                @endif

                @forelse ($costs as $index => $line)
                    <div wire:key="income-cost-{{ $index }}" class="space-y-4 rounded-control border border-line p-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-caption font-medium text-ink-muted">
                                {{ __('income.form.cost_line', ['number' => Format::number($index + 1)]) }}
                            </span>

                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="x"
                                         wire:click="removeCost({{ $index }})">
                                {{ __('income.form.remove_cost') }}
                            </x-ui.button>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.select id="income-form-cost-{{ $index }}-type"
                                         :label="__('income.fields.cost_type')"
                                         :options="$costTypes"
                                         :selected="$line['cost_type_id']"
                                         :placeholder="__('income.form.choose')"
                                         :required="true"
                                         :error="$errors->first('costs.'.$index.'.cost_type_id')"
                                         wire:model.live="costs.{{ $index }}.cost_type_id" />

                            <x-ui.select id="income-form-cost-{{ $index }}-account"
                                         :label="__('income.fields.cost_account')"
                                         :options="$accounts"
                                         :selected="$line['account_id']"
                                         :required="true"
                                         :error="$errors->first('costs.'.$index.'.account_id')"
                                         wire:model="costs.{{ $index }}.account_id" />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <x-ui.money-input id="income-form-cost-{{ $index }}-amount"
                                                  :label="__('income.fields.cost_amount')"
                                                  :currency="$line['currency']"
                                                  :required="true"
                                                  :error="$errors->first('costs.'.$index.'.amount')"
                                                  wire:model.live.blur="costs.{{ $index }}.amount" />
                            </div>

                            <x-ui.select id="income-form-cost-{{ $index }}-currency"
                                         :label="__('income.fields.currency')"
                                         :options="$currencies"
                                         :selected="$line['currency']"
                                         :required="true"
                                         :error="$errors->first('costs.'.$index.'.currency')"
                                         wire:model.live="costs.{{ $index }}.currency" />
                        </div>

                        @if ($line['currency'] !== $base)
                            <x-ui.input id="income-form-cost-{{ $index }}-fx-rate"
                                        type="number"
                                        step="0.0001"
                                        min="0"
                                        dir="ltr"
                                        :label="__('income.fields.fx_rate')"
                                        :required="true"
                                        :error="$errors->first('costs.'.$index.'.fx_rate')"
                                        wire:model.live.blur="costs.{{ $index }}.fx_rate" />
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.input id="income-form-cost-{{ $index }}-vendor"
                                        :label="__('income.fields.vendor')"
                                        :error="$errors->first('costs.'.$index.'.vendor')"
                                        wire:model="costs.{{ $index }}.vendor" />

                            <x-ui.input id="income-form-cost-{{ $index }}-note"
                                        :label="__('income.fields.note')"
                                        :error="$errors->first('costs.'.$index.'.note')"
                                        wire:model="costs.{{ $index }}.note" />
                        </div>
                    </div>
                @empty
                    <p class="text-caption text-ink-subtle">{{ __('income.form.no_costs') }}</p>
                @endforelse

                <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="addCost">
                    {{ __('income.form.add_cost') }}
                </x-ui.button>
            </fieldset>

            {{-- The invoice ------------------------------------------- --}}
            <fieldset class="space-y-4 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('income.form.sections.attachment') }}
                </legend>

                @if ($attachmentPath !== null && ! $attachment)
                    <div class="flex items-center gap-3 rounded-control border border-line bg-surface-sunken px-3 py-2">
                        <x-ui.icon name="receipt" :size="16" class="shrink-0 text-ink-subtle" />

                        <span class="min-w-0 flex-1 truncate text-caption text-ink-muted">
                            {{ __('income.attachment.current') }}
                        </span>

                        @if ($editing)
                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="eye"
                                         :href="route('income.attachment', $entryId)">
                                {{ __('income.attachment.open') }}
                            </x-ui.button>
                        @endif

                        <x-ui.button size="sm" variant="ghost" icon="x" wire:click="removeAttachment">
                            {{ __('income.attachment.remove') }}
                        </x-ui.button>
                    </div>
                @endif

                <x-ui.field :label="__('income.fields.attachment')"
                            for="income-form-attachment"
                            :hint="__('income.hints.attachment', ['size' => Format::number($maxMegabytes)])"
                            :error="$errors->first('attachment')">
                    <input type="file"
                           id="income-form-attachment"
                           accept="{{ $accept }}"
                           wire:model="attachment"
                           class="field-control h-auto cursor-pointer px-3 py-2 text-caption file:me-3 file:rounded-control file:border-0 file:bg-surface-sunken file:px-3 file:py-1.5 file:text-caption file:text-ink">

                    <p wire:loading wire:target="attachment" class="text-caption text-ink-subtle">
                        {{ __('income.attachment.uploading') }}
                    </p>
                </x-ui.field>
            </fieldset>

            {{-- The summary box: settle() on this form, the save's own call --}}
            <section class="space-y-3 rounded-card border border-line bg-surface-sunken p-4" aria-live="polite">
                <h3 class="text-caption font-medium text-ink-subtle">{{ __('income.form.sections.summary') }}</h3>

                @if ($figures !== null)
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-body" data-income-summary>
                        <dt class="text-ink-muted">{{ __('income.summary.amount') }}</dt>
                        <dd class="text-end" data-numeric>{{ money($figures->amountEgp) }}</dd>

                        <dt class="text-ink-muted">{{ __('income.summary.costs') }}</dt>
                        <dd class="text-end" data-numeric>− {{ money($figures->directCostEgp) }}</dd>

                        <dt class="text-ink-muted">{{ __('income.summary.tax') }}</dt>
                        <dd class="text-end" data-numeric>− {{ money($figures->taxEgp) }}</dd>

                        <dt class="border-t border-line pt-2 font-medium">{{ __('income.summary.net') }}</dt>
                        <dd class="border-t border-line pt-2 text-end font-medium" data-numeric>{{ money($figures->netEgp) }}</dd>
                    </dl>

                    @if ($waits)
                        <p class="text-caption text-warning-ink">{{ __('income.summary.approval') }}</p>
                    @endif
                @elseif ($problem !== null)
                    <p class="text-caption text-danger-ink">{{ $problem }}</p>
                @else
                    <p class="text-caption text-ink-subtle">{{ __('income.summary.waiting') }}</p>
                @endif

                @error('summary')
                    <p class="text-caption text-danger-ink">{{ $message }}</p>
                @enderror
            </section>
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="income-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
