{{--
    The expenses table.

    Seven columns, six of them sortable, and a row of totals under them
    that belongs to the whole filtered result rather than to the page on
    screen — which is why the footnote under the table says so.

    Nothing here loops over anything but the page: the paths next to the
    category names were worked out against the tree the component read
    once, and the total came from the database. A row is a row, however
    many of them there are.

    Every figure and date is written by App\Support\Format through
    `money()` and the components, so the Arabic numerals setting reaches
    this screen like it reaches the others.
--}}
@php
    use App\Domain\Approvals\Enums\ApprovalStatus;
    use App\Support\Format;

    // Column widths and the breakpoints each one survives to, in one place
    // so the head, the body and the totals row cannot drift apart.
    $columns = [
        // A width is a table's business, so every one of them waits for
        // the table to exist (P10.3). Below that the cells are lines in a
        // card and a line is as wide as the card: the two columns a narrow
        // table used to drop are dropped from the table only — on a phone
        // the card carries all seven.
        'date' => 'md:w-32',
        'description' => '',
        'beneficiary' => 'md:hidden lg:table-cell lg:w-40',
        'account' => 'md:w-36',
        'amount' => 'md:w-36',
        'actions' => 'md:w-12',
    ];
@endphp

<div class="space-y-4">
    {{-- What is on screen ---------------------------------------------- --}}
    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-56 flex-1">
                <x-ui.input type="search"
                            id="expense-search"
                            icon="search"
                            :label="__('common.actions.search')"
                            :placeholder="__('expenses.filters.search')"
                            wire:model.live.debounce.300ms="search" />
            </div>

            <x-ui.select id="expense-period"
                         class="w-44"
                         :label="__('expenses.filters.period')"
                         :options="$periods"
                         :selected="$period"
                         wire:model.live="period" />

            @if ($custom)
                {{-- Only when the reader asked for a period of their own.
                     Either end stands alone: a start with no end means
                     "everything since". --}}
                <x-ui.input type="date"
                            id="expense-from"
                            class="w-40"
                            :label="__('common.date_from')"
                            wire:model.live="from" />

                <x-ui.input type="date"
                            id="expense-to"
                            class="w-40"
                            :label="__('common.date_to')"
                            wire:model.live="to" />
            @endif

            <x-ui.select id="expense-category"
                         class="w-56"
                         :label="__('expenses.filters.category')"
                         :options="$categories"
                         :selected="$category"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="category" />

            <x-ui.select id="expense-department"
                         class="w-44"
                         :label="__('expenses.filters.department')"
                         :options="$departments"
                         :selected="$department"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="department" />

            <x-ui.select id="expense-account"
                         class="w-40"
                         :label="__('expenses.filters.account')"
                         :options="$accounts"
                         :selected="$account"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="account" />

            <x-ui.select id="expense-status"
                         class="w-44"
                         :label="__('income.fields.status')"
                         :options="$statuses"
                         :selected="$status"
                         :placeholder="__('common.labels.all')"
                         wire:model.live="status" />

            @if (filled($beneficiaries))
                <x-ui.select id="expense-beneficiary"
                             class="w-48"
                             :label="__('expenses.filters.beneficiary')"
                             :options="$beneficiaries"
                             :selected="$beneficiary"
                             :placeholder="__('common.labels.all')"
                             wire:model.live="beneficiary" />
            @endif

            <x-ui.input type="number"
                        id="expense-amount-from"
                        class="w-32"
                        :label="__('expenses.filters.amount_from')"
                        wire:model.live.debounce.500ms="amountFrom" />

            <x-ui.input type="number"
                        id="expense-amount-to"
                        class="w-32"
                        :label="__('expenses.filters.amount_to')"
                        wire:model.live.debounce.500ms="amountTo" />
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
            {{-- Only means anything while a category is picked, so it is
                 only offered then. --}}
            @if ($category !== '')
                <x-ui.toggle id="expense-with-children"
                             :label="__('expenses.filters.include_children')"
                             :checked="$withChildren"
                             wire:model.live="withChildren" />
            @else
                <span></span>
            @endif

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button size="sm" icon="plus" wire:click="$dispatch('expense-create')">
                    {{ __('expenses.actions.add') }}
                </x-ui.button>

                {{-- Carries the filters above it, not the whole table. --}}
                <x-export-menu />

                @if ($filtering)
                    <x-ui.button size="sm" variant="ghost" icon="x" wire:click="clearFilters">
                        {{ __('common.actions.clear_filters') }}
                    </x-ui.button>
                @endif
            </div>
        </div>
    </x-ui.card>

    {{-- The way back from a delete ------------------------------------ --}}
    @if ($deleted !== null)
        {{-- A deleted row leaves the table, so unlike a move this does
             need to say that something happened — and it has to stay,
             because an undo nobody can reach five seconds later is not an
             undo. The trash screen (P6.7) is the longer way back. --}}
        <x-ui.alert-banner variant="info" icon="trash-2">
            {{ __('expenses.messages.deleted_undo', [
                'amount' => money($deleted['amount'], $deleted['currency']),
                'category' => $deleted['category'],
            ]) }}

            <x-slot:actions>
                <x-ui.button size="sm" variant="secondary" icon="rotate-ccw" wire:click="restoreDeleted">
                    {{ __('common.actions.restore') }}
                </x-ui.button>

                <x-ui.button size="sm" variant="ghost" wire:click="dismissDeleted">
                    {{ __('common.dismiss') }}
                </x-ui.button>
            </x-slot:actions>
        </x-ui.alert-banner>
    @endif

    {{-- The table ------------------------------------------------------- --}}
    <x-ui.table :sort="$sort" :direction="$direction" :wire="true">
        <x-slot:head>
            <x-ui.table.column field="spent_at" :class="$columns['date']">
                {{ __('expenses.columns.date') }}
            </x-ui.table.column>

            <x-ui.table.column field="category">
                {{ __('expenses.columns.category') }}
            </x-ui.table.column>

            <x-ui.table.column field="title" :class="$columns['description']">
                {{ __('expenses.columns.description') }}
            </x-ui.table.column>

            <x-ui.table.column field="beneficiary" :class="$columns['beneficiary']">
                {{ __('expenses.columns.beneficiary') }}
            </x-ui.table.column>

            <x-ui.table.column field="account" :class="$columns['account']">
                {{ __('expenses.columns.account') }}
            </x-ui.table.column>

            <x-ui.table.column field="amount" :class="$columns['amount']" align="end" :numeric="true">
                {{ __('expenses.columns.amount') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        {{-- The quick entry, aligned with the columns it writes into. Its
             own component, so the dashboard can carry the same row. --}}
        <livewire:expenses.quick-add :row="true" wire:key="expense-quick-add" />

        @forelse ($rows as $expense)
            @php
                $label = $labels[$expense->expense_category_id]
                    ?? ['name' => '', 'path' => '', 'report' => null];
            @endphp

            <x-ui.table.row wire:key="expense-{{ $expense->id }}">
                <x-ui.table.cell :class="$columns['date']" :numeric="true" align="start">
                    {{ Format::date($expense->spent_at, 'short') }}
                </x-ui.table.cell>

                <x-ui.table.cell>
                    {{-- The branch above the category, so a row reads the
                         same whether or not the reader knows the tree. --}}
                    <span class="flex min-w-0 items-center gap-1.5">
                        <span class="truncate text-body">{{ $label['name'] }}</span>

                        {{-- A category over its limit, or close to it, is
                             marked wherever it appears — here as a dot,
                             with the sentence itself on the limits page. --}}
                        @if ($label['report'] !== null)
                            <x-ui.badge :variant="$label['report']->tone()" :dot="true" size="sm">
                                {{ $label['report']->status->label() }}
                            </x-ui.badge>
                        @endif
                    </span>

                    @if ($expense->status === ApprovalStatus::Draft)
                        <x-ui.badge size="sm" variant="warning" class="mt-1">{{ $expense->status->label() }}</x-ui.badge>
                    @endif

                    @if ($expense->is_imported)
                        <x-ui.badge size="sm" variant="neutral" class="mt-1">{{ __('imports.mark') }}</x-ui.badge>
                    @endif

                    {{-- The branch above the category and the team the
                         money was spent for, on one line: both say where
                         a row belongs, and neither is worth a column of
                         its own on a table that already has seven. --}}
                    @php
                        $filing = array_filter([
                            $label['path'],
                            $departments[$expense->department_id] ?? '',
                        ]);
                    @endphp

                    @if ($filing !== [])
                        <span class="block truncate text-caption text-ink-subtle">
                            {{ implode(' · ', $filing) }}
                        </span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['description']">
                    <span class="block truncate">{{ $expense->title }}</span>

                    @if (filled($expense->reference))
                        <span class="block truncate text-caption text-ink-subtle" data-numeric>
                            {{ $expense->reference }}
                        </span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['beneficiary']" :muted="true">
                    {{ $expense->beneficiary }}
                </x-ui.table.cell>

                {{-- Read off the list above rather than through the
                     relation: a name per row would be a query per row,
                     the same reason the departments are handed down. --}}
                <x-ui.table.cell :class="$columns['account']">
                    @if (filled($accounts[$expense->account_id] ?? null))
                        <x-ui.badge size="sm" variant="neutral">
                            {{ $accounts[$expense->account_id] }}
                        </x-ui.badge>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['amount']" align="end" :numeric="true">
                    {{ money($expense->amount, $expense->currency) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    {{-- The verbs this screen offers. Each one raises a
                         Livewire event from the browser, so the form opens
                         without a trip to the server first — P6.5 is what
                         listens for them. --}}
                    <x-ui.dropdown align="end" width="w-56" size="sm" variant="ghost">
                        <x-slot:trigger>
                            <x-ui.icon name="ellipsis" :size="16" />
                            <span class="sr-only">{{ __('common.labels.actions') }}</span>
                        </x-slot:trigger>

                        {{-- Row 2 of the permission matrix, read against
                             this row: the office manager's window has an
                             edge, and a movement on the far side of it
                             has no edit button rather than one that
                             answers with a refusal (D-073). --}}
                        @can('approve', $expense)
                            <x-ui.dropdown-item icon="check"
                                                wire:click="approve({{ $expense->id }})"
                                                wire:confirm="{{ __('expenses.confirm_approve', ['amount' => money($expense->amount, $expense->currency)]) }}">
                                {{ __('income.actions.approve') }}
                            </x-ui.dropdown-item>
                        @endcan

                        @can('update', $expense)
                            <x-ui.dropdown-item icon="pencil"
                                                wire:click="$dispatch('expense-edit', { expense: {{ $expense->id }} })">
                                {{ __('expenses.actions.edit') }}
                            </x-ui.dropdown-item>
                        @endcan

                        @can('delete', $expense)
                            <x-ui.dropdown-item icon="trash-2"
                                                variant="danger"
                                                wire:click="$dispatch('expense-delete', { expense: {{ $expense->id }} })">
                                {{ __('common.actions.delete') }}
                            </x-ui.dropdown-item>
                        @endcan
                    </x-ui.dropdown>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="7" class="py-0">
                    @if ($anyExpenses)
                        <x-ui.empty-state icon="search"
                                          :title="__('common.no_results')"
                                          :description="__('expenses.empty.no_matches')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button variant="secondary" icon="x" wire:click="clearFilters">
                                    {{ __('common.actions.clear_filters') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @else
                        <x-ui.empty-state icon="receipt"
                                          :title="__('expenses.empty.title')"
                                          :description="__('expenses.empty.body')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button icon="plus" wire:click="$dispatch('expense-create')">
                                    {{ __('expenses.actions.add') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse

        @if ($rows->total() > 0)
            <x-slot:foot>
                <tr class="block p-3 md:table-row md:p-0">
                    <x-ui.table.cell colspan="5" class="font-medium">
                        {{ __('expenses.table.matching', ['count' => Format::number($rows->total())]) }}

                        @if ($waiting['count'] > 0)
                            <span class="block text-caption font-normal text-warning-ink" data-numeric>
                                {{ trans_choice('expenses.waiting', $waiting['count'], [
                                    'count' => Format::number($waiting['count']),
                                    'amount' => money($waiting['amount']),
                                ]) }}
                            </span>
                        @endif
                    </x-ui.table.cell>

                    <x-ui.table.cell :class="$columns['amount'].' text-h4'"
                                     align="end"
                                     :numeric="true">
                        {{ money($total) }}
                    </x-ui.table.cell>

                    <x-ui.table.cell :class="$columns['actions']" />
                </tr>
            </x-slot:foot>
        @endif
    </x-ui.table>

    {{-- How much of it to read at a time ------------------------------- --}}
    @if ($rows->total() > 0)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <x-ui.select id="expense-per-page"
                         class="w-24"
                         size="sm"
                         :label="__('expenses.table.per_page')"
                         :options="$perPages"
                         :selected="$perPage"
                         wire:model.live="perPage" />

            <x-ui.pagination :paginator="$rows" :wire="true" />
        </div>

        <p class="text-caption text-ink-subtle">{{ __('expenses.table.footnote') }}</p>
    @endif
</div>
