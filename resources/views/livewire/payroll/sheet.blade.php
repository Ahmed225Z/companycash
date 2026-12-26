{{--
    One month, everybody in it. Three boxes a person fills and three
    figures the system reads: the commission, the advance, and the net.
    Approved, the same table is read-only.
--}}
@php
    use App\Livewire\Payroll\Sheet;
    use App\Support\Format;

    $approved = $sheet?->isApproved() ?? false;
@endphp

<div class="space-y-6">
    @if (! $approved && $waiting > 0)
        <x-ui.alert-banner variant="warning">
            {{ __('payroll.waiting', ['count' => Format::number($waiting)]) }}
        </x-ui.alert-banner>
    @endif

    <x-ui.card>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <x-ui.field :label="__('payroll.month')" for="payroll-month">
                <input type="month" id="payroll-month" wire:model.live="month" max="{{ $latest }}" class="field-control h-10 px-3">
            </x-ui.field>

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.badge :variant="$approved ? 'success' : 'warning'">{{ __($approved ? 'payroll.status.approved' : 'payroll.status.draft') }}</x-ui.badge>

                @if ($approved && $sheet->approver)
                    <span class="text-caption text-ink-subtle">{{ __('payroll.approved_by', ['name' => $sheet->approver->name, 'date' => Format::date($sheet->approved_at)]) }}</span>
                @endif
            </div>
        </div>

        @error('lines.*') <p class="mt-3 text-caption text-danger-ink">{{ $message }}</p> @enderror

        <div class="mt-4">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column>{{ __('payroll.columns.employee') }}</x-ui.table.column>
                    {{-- The two whole salaries need the room; the note does not. --}}
                    @foreach (['salary' => 'md:w-40', 'bonus' => 'md:w-28', 'deduction' => 'md:w-28', 'commission' => 'md:w-28', 'advance' => 'md:w-28', 'net' => 'md:w-40'] as $column => $width)
                        <x-ui.table.column :class="$width" align="end">{{ __('payroll.columns.'.$column) }}</x-ui.table.column>
                    @endforeach
                    <x-ui.table.column class="md:w-32">{{ __('payroll.columns.note') }}</x-ui.table.column>
                </x-slot:head>

                @forelse ($rows as $line)
                    <x-ui.table.row wire:key="payroll-{{ $line->id }}">
                        <x-ui.table.cell>
                            <span class="block truncate text-body">{{ $line->employee?->name }}</span>
                            <span class="block truncate text-caption text-ink-subtle">{{ $line->department?->name }}</span>
                        </x-ui.table.cell>

                        @foreach (['salary', 'bonus', 'deduction'] as $field)
                            <x-ui.table.cell align="end" :numeric="true">
                                @if ($approved)
                                    {{ money($line->{$field}) }}
                                @else
                                    <input type="number" step="0.01" min="0" dir="ltr"
                                           aria-label="{{ __('payroll.columns.'.$field) }} — {{ $line->employee?->name }}"
                                           wire:model.live.blur="lines.{{ $line->id }}.{{ $field }}"
                                           class="field-control h-9 w-full px-2 text-end text-caption">
                                @endif
                            </x-ui.table.cell>
                        @endforeach

                        <x-ui.table.cell align="end" :numeric="true">{{ money($line->commission) }}</x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true">{{ money($line->advance) }}</x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true"><span class="font-medium">{{ money($line->net()) }}</span></x-ui.table.cell>
                        <x-ui.table.cell :muted="true">
                            @if ($approved)
                                {{ $line->note }}
                            @else
                                <input type="text" maxlength="255"
                                       aria-label="{{ __('payroll.columns.note') }} — {{ $line->employee?->name }}"
                                       wire:model.live.blur="lines.{{ $line->id }}.note"
                                       class="field-control h-9 w-full px-2 text-caption">
                            @endif
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="8">
                            <x-ui.empty-state icon="users" :title="__('payroll.empty')" class="border-0" />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse

                @if ($rows->isNotEmpty())
                    <x-ui.table.row>
                        <x-ui.table.cell><span class="font-medium">{{ __('payroll.columns.total') }}</span></x-ui.table.cell>
                        @foreach (['salary', 'bonus', 'deduction', 'commission', 'advance', 'net'] as $column)
                            <x-ui.table.cell align="end" :numeric="true"><span class="font-medium">{{ money($totals[$column]) }}</span></x-ui.table.cell>
                        @endforeach
                        <x-ui.table.cell></x-ui.table.cell>
                    </x-ui.table.row>
                @endif
            </x-ui.table>
        </div>

        <div class="mt-4 flex flex-wrap items-end justify-between gap-3 border-t border-line pt-4">
            @if ($approved)
                <p class="max-w-prose text-caption text-ink-subtle">{{ __('payroll.hints.approved') }}</p>

                @if ($mayReopen)
                    <x-ui.button variant="ghost" icon="lock-open" data-dialog-open="{{ Sheet::REOPEN_DIALOG }}">{{ __('payroll.actions.reopen') }}</x-ui.button>
                @endif
            @elseif ($rows->isNotEmpty())
                <div class="grid flex-1 gap-3 sm:max-w-xl sm:grid-cols-2">
                    <x-ui.select id="payroll-account"
                                 :label="__('payroll.account')"
                                 :options="$accounts"
                                 :selected="$account_id"
                                 :error="$errors->first('account_id')"
                                 wire:model="account_id" />

                    @if ($asksReason)
                        <x-ui.textarea id="payroll-reason"
                                       :label="__('periods.reason.label')"
                                       :rows="2"
                                       :required="true"
                                       :error="$errors->first('reason')"
                                       wire:model="reason" />
                    @elseif ($errors->has('reason'))
                        <p class="self-end text-caption text-danger-ink">{{ $errors->first('reason') }}</p>
                    @endif
                </div>

                <x-ui.button icon="check"
                             wire:click="approve"
                             wire:confirm="{{ __('payroll.confirm_approve', ['net' => money($totals['net'])]) }}"
                             wire:loading.attr="disabled">
                    {{ __('payroll.actions.approve') }}
                </x-ui.button>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card :title="__('payroll.advances.title')" icon="wallet">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="max-w-prose text-caption text-ink-subtle">{{ __('payroll.advances.subtitle') }}</p>
            <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="newAdvance">{{ __('payroll.actions.advance') }}</x-ui.button>
        </div>

        <div class="mt-4 grid gap-6 lg:grid-cols-2">
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.column>{{ __('payroll.columns.employee') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('payroll.advances.month') }}</x-ui.table.column>
                    <x-ui.table.column align="end">{{ __('payroll.columns.advance') }}</x-ui.table.column>
                </x-slot:head>

                @forelse ($advances as $advance)
                    <x-ui.table.row wire:key="advance-{{ $advance->id }}">
                        <x-ui.table.cell>
                            {{ $advance->employee?->name }}
                            <span class="block text-caption text-ink-subtle" data-numeric>{{ Format::date($advance->spent_at, 'short') }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell :muted="true">{{ Format::monthYear($advance->advance_month) }}</x-ui.table.cell>
                        <x-ui.table.cell align="end" :numeric="true">{{ money($advance->amount) }}</x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="3" :muted="true">{{ __('payroll.advances.none') }}</x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            @if ($balances !== [])
                <x-ui.table>
                    <x-slot:head>
                        <x-ui.table.column>{{ __('payroll.columns.employee') }}</x-ui.table.column>
                        @foreach (['given', 'settled', 'balance'] as $column)
                            <x-ui.table.column align="end">{{ __('payroll.advances.'.$column) }}</x-ui.table.column>
                        @endforeach
                    </x-slot:head>

                    @foreach ($balances as $balance)
                        <x-ui.table.row>
                            <x-ui.table.cell>{{ $balance['employee'] }}</x-ui.table.cell>
                            @foreach (['given', 'settled', 'balance'] as $column)
                                <x-ui.table.cell align="end" :numeric="true">{{ money($balance[$column]) }}</x-ui.table.cell>
                            @endforeach
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </div>
    </x-ui.card>

    <x-ui.drawer :name="Sheet::ADVANCE_DIALOG" :title="__('payroll.actions.advance')" :description="__('payroll.advances.form')" width="sm">
        <form wire:submit="giveAdvance" id="advance-form" class="space-y-6">
            <x-ui.select id="advance-employee"
                         :label="__('payroll.columns.employee')"
                         :options="$employees"
                         :selected="$advance_employee"
                         :placeholder="__('income.form.choose')"
                         :required="true"
                         :error="$errors->first('advance_employee')"
                         wire:model="advance_employee" />

            <x-ui.money-input id="advance-amount"
                              :label="__('payroll.columns.advance')"
                              :required="true"
                              :error="$errors->first('advance_amount')"
                              wire:model="advance_amount" />

            <x-ui.date-picker id="advance-paid-on"
                              :label="__('payroll.advances.paid_on')"
                              :value="$advance_paid_on"
                              :required="true"
                              :error="$errors->first('advance_paid_on')"
                              wire:model="advance_paid_on" />

            <x-ui.field :label="__('payroll.advances.month')" for="advance-month" :hint="__('payroll.hints.advance_month')" :error="$errors->first('advance_month')">
                <input type="month" id="advance-month" wire:model="advance_month" class="field-control h-10 px-3">
            </x-ui.field>

            <x-ui.select id="advance-account"
                         :label="__('payroll.account')"
                         :options="$accounts"
                         :selected="$advance_account"
                         wire:model="advance_account" />
        </form>

        <x-slot:footer>
            <x-dialog-actions form="advance-form" />
        </x-slot:footer>
    </x-ui.drawer>

    <x-ui.modal :name="Sheet::REOPEN_DIALOG" :title="__('payroll.actions.reopen')" :description="__('payroll.hints.reopen')" size="md">
        <x-ui.textarea id="payroll-reopen-reason"
                       :label="__('periods.reason.label')"
                       :rows="2"
                       :required="$asksReason"
                       :error="$errors->first('reason')"
                       wire:model="reason" />

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>{{ __('common.actions.cancel') }}</x-ui.button>
            <x-ui.button icon="lock-open" wire:click="reopen" wire:loading.attr="disabled">{{ __('payroll.actions.reopen') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
