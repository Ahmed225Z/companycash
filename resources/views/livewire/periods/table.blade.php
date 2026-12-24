{{--
    A year of months, newest first.

    A month that is still running, or that has a collection waiting for
    approval, has no close button: the reason is on the row where the
    button would have been, and LockPeriod refuses it anyway.
--}}
@php
    use App\Domain\Access\Enums\Ability;
    use App\Domain\Income\Enums\IncomeStatus;
    use App\Support\Format;

    $columns = [
        'month' => '',
        'count' => 'md:w-36',
        'status' => 'md:w-72',
        'actions' => 'md:w-44',
    ];
@endphp

<div class="space-y-4">
    <x-ui.card>
        <div class="flex">
            <x-ui.select id="periods-year"
                         class="w-36"
                         :label="__('periods.year')"
                         :options="$years"
                         :selected="$shown"
                         wire:model.live="year" />
        </div>
    </x-ui.card>

    <x-ui.table :wire="true">
        <x-slot:head>
            <x-ui.table.column :class="$columns['month']">{{ __('periods.columns.month') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['count']" align="end">{{ __('periods.columns.expenses') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['count']" align="end">{{ __('periods.columns.income') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['status']">{{ __('periods.columns.status') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @foreach ($months as $month)
            <x-ui.table.row wire:key="period-{{ $month['key'] }}">
                <x-ui.table.cell>{{ Format::monthYear($month['start']) }}</x-ui.table.cell>

                <x-ui.table.cell :class="$columns['count']" :numeric="true">
                    {{ Format::number($month['expenses']) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['count']" :numeric="true">
                    {{ Format::number($month['income']) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['status']">
                    @if ($month['lock'])
                        <x-ui.badge size="sm" variant="success" icon="lock">{{ __('periods.status.closed') }}</x-ui.badge>

                        <span class="mt-1 block text-caption text-ink-subtle">
                            {{ $month['lock']->closer === null
                                ? __('periods.status.closed_at', ['date' => Format::date($month['lock']->created_at)])
                                : __('periods.status.closed_by', [
                                    'name' => $month['lock']->closer->name,
                                    'date' => Format::date($month['lock']->created_at),
                                ]) }}
                        </span>
                    @elseif (! $month['over'])
                        <x-ui.badge size="sm">{{ __('periods.status.running') }}</x-ui.badge>
                    @else
                        <x-ui.badge size="sm" variant="info">{{ __('periods.status.open') }}</x-ui.badge>
                    @endif

                    @if ($month['waiting'] > 0)
                        <a href="{{ route('income.index', ['status' => IncomeStatus::Draft->value]) }}"
                           class="mt-1 block text-caption text-warning-ink underline">
                            {{ trans_choice('periods.status.waiting', $month['waiting'], [
                                'count' => Format::number($month['waiting']),
                            ]) }}
                        </a>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    @if ($month['lock'])
                        @can(Ability::UnlockPeriod->value)
                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="lock-open"
                                         wire:click="confirmUnlock('{{ $month['key'] }}')">
                                {{ __('periods.actions.unlock') }}
                            </x-ui.button>
                        @endcan
                    @elseif ($month['over'] && $month['waiting'] === 0)
                        <x-ui.button size="sm"
                                     variant="secondary"
                                     icon="lock"
                                     wire:click="lock('{{ $month['key'] }}')"
                                     wire:confirm="{{ __('periods.confirm_lock', ['month' => Format::monthYear($month['start'])]) }}">
                            {{ __('periods.actions.lock') }}
                        </x-ui.button>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforeach
    </x-ui.table>

    <x-ui.modal :name="\App\Livewire\Periods\Table::DIALOG"
                :title="$unlocking === '' ? __('periods.actions.unlock') : __('periods.unlock.title', ['month' => Format::monthYear($unlocking.'-01')])"
                :description="__('periods.unlock.description')"
                size="md">
        <x-ui.textarea id="period-unlock-reason"
                       :label="__('periods.unlock.reason')"
                       :rows="2"
                       :required="true"
                       :error="$errors->first('reason')"
                       wire:model="reason" />

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button icon="lock-open" wire:click="unlock" wire:loading.attr="disabled">
                {{ __('periods.actions.unlock') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
