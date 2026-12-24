{{--
    The employees, a page at a time.

    The team on a row is read from the loaded history and not from a
    column (Employee::departmentOn), so what is drawn here is what a
    report for today would compute. Two rows carry a word of warning
    rather than a figure: somebody who has left while their account is
    still switched on, and somebody who sells with no commission set —
    both are states P14 would have to guess at.
--}}
@php
    use App\Support\Format;

    $columns = [
        'employee' => '',
        'department' => 'md:w-40',
        'period' => 'md:hidden lg:table-cell lg:w-44',
        'salary' => 'md:w-32',
        'account' => 'md:hidden lg:table-cell lg:w-40',
        'actions' => 'md:w-36',
    ];
@endphp

<div class="space-y-4">
    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-56 flex-1">
                <x-ui.input type="search"
                            id="employee-search"
                            icon="search"
                            :label="__('common.actions.search')"
                            :placeholder="__('employees.filters.search')"
                            wire:model.live.debounce.300ms="search" />
            </div>

            <x-ui.select id="employee-state"
                         class="w-44"
                         :label="__('employees.fields.state')"
                         :options="$states"
                         :selected="$state"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="state" />

            <x-ui.button variant="primary" icon="user-plus" wire:click="create">
                {{ __('employees.actions.create') }}
            </x-ui.button>
        </div>

        <p class="mt-3 text-caption text-ink-subtle">
            {{ trans_choice('employees.count', $employees->total(), ['count' => Format::number($employees->total())]) }}
        </p>
    </x-ui.card>

    <x-ui.table :wire="true">
        <x-slot:head>
            <x-ui.table.column :class="$columns['employee']">
                {{ __('employees.columns.employee') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['department']">
                {{ __('employees.fields.department') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['period']">
                {{ __('employees.columns.period') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['salary']" align="end">
                {{ __('employees.fields.salary') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['account']">
                {{ __('employees.fields.account') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @forelse ($employees as $employee)
            <x-ui.table.row wire:key="employee-{{ $employee->id }}">
                <x-ui.table.cell>
                    <span class="block truncate text-body">{{ $employee->name }}</span>

                    <span class="flex flex-wrap items-center gap-2">
                        @if (filled($employee->job_title))
                            <span class="truncate text-caption text-ink-subtle">{{ $employee->job_title }}</span>
                        @endif

                        @if ($employee->is_sales)
                            <x-ui.badge variant="info">
                                {{ ($commissions[$employee->id] ?? null) === null
                                    ? __('employees.sales_without_rate')
                                    : __('employees.sales_at', ['rate' => Format::percent($commissions[$employee->id], 2)]) }}
                            </x-ui.badge>
                        @endif
                    </span>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['department']" :muted="true">
                    {{ $employee->departmentOn()?->name ?? __('common.labels.none') }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['period']" :muted="true">
                    <span class="block truncate">{{ Format::date($employee->started_on) }}</span>

                    @if ($employee->hasLeft())
                        <span class="block truncate text-caption">
                            {{ __('employees.left_on', ['date' => Format::date($employee->ended_on)]) }}
                        </span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['salary']" align="end">
                    <span data-numeric>{{ Format::money($employee->salary) }}</span>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['account']" :muted="true">
                    @if ($employee->account === null)
                        {{ __('employees.no_account') }}
                    @else
                        <span class="block truncate">{{ $employee->account->name }}</span>

                        @if ($employee->hasLeft() && $employee->account->is_active)
                            <x-ui.badge variant="warning">{{ __('employees.account_still_on') }}</x-ui.badge>
                        @endif
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    <span class="flex flex-wrap items-center justify-end gap-1">
                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="move"
                                     wire:click="history({{ $employee->id }})">
                            {{ __('employees.actions.history') }}
                        </x-ui.button>

                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="pencil"
                                     wire:click="edit({{ $employee->id }})">
                            {{ __('common.actions.edit') }}
                        </x-ui.button>

                        <x-ui.button size="sm"
                                     variant="ghost"
                                     icon="trash-2"
                                     wire:click="remove({{ $employee->id }})"
                                     wire:confirm="{{ __('employees.confirm_delete', ['name' => $employee->name]) }}">
                            {{ __('common.actions.delete') }}
                        </x-ui.button>
                    </span>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="6">
                    @if (filled($search) || filled($state))
                        <x-ui.empty-state icon="search"
                                          :title="__('common.no_results')"
                                          :description="__('employees.empty.no_matches')"
                                          class="border-0" />
                    @else
                        <x-ui.empty-state icon="users"
                                          :title="__('employees.empty.title')"
                                          :description="__('employees.empty.body')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button icon="user-plus" wire:click="create">
                                    {{ __('employees.actions.create') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>

    @if ($employees->total() > 0)
        <x-ui.pagination :paginator="$employees" :wire="true" />
    @endif
</div>
