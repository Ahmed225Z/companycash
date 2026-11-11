{{--
    The ledger, ten rows deep, with the quick entry at the top of it.

    Seven columns, the same seven the expenses table carries and in the
    same widths â€” because the entry row above them is that table's own
    component, and a field has to sit under the column it writes into
    wherever the row is drawn. Changing a width here means changing it in
    `expenses/table.blade.php` and `expenses/quick-add-row.blade.php` too;
    the three are one table in two places.

    None of these columns sorts. Newest first is the whole point of the
    widget, and a sort control here would offer to take away the one thing
    it says; the table with every sort on it is one link away.
--}}
@php
    use App\Support\Format;

    $columns = [
        // A width is a table's business, so every one of them waits for
        // the table to exist (P10.3). Below that the cells are lines in a
        // card and a line is as wide as the card: the two columns a narrow
        // table used to drop are dropped from the table only â€” on a phone
        // the card carries all seven.
        'date' => 'md:w-32',
        'description' => '',
        'beneficiary' => 'md:hidden lg:table-cell lg:w-40',
        'method' => 'md:w-36',
        'amount' => 'md:w-36',
        'actions' => 'md:w-12',
    ];
@endphp

<div>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-h4">{{ __('dashboard.sections.latest_expenses') }}</h2>

            <p class="mt-1 text-caption text-ink-subtle">
                {{ __('dashboard.latest.subtitle', ['count' => Format::number($size)]) }}
            </p>
        </div>

        {{-- The way out of ten rows: the table that has all of them, with
             its own filters. --}}
        <a href="{{ route('expenses.index') }}"
           class="inline-flex items-center gap-1.5 text-caption text-ink-subtle underline-offset-4 transition hover:text-ink hover:underline">
            {{ __('dashboard.latest.all') }}

            <x-ui.icon name="arrow-right" :size="14" class="rtl:rotate-180" />
        </a>
    </div>

    <x-ui.table class="mt-4" :sticky="false">
        <x-slot:head>
            <x-ui.table.column :class="$columns['date']">
                {{ __('expenses.columns.date') }}
            </x-ui.table.column>

            <x-ui.table.column>
                {{ __('expenses.columns.category') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['description']">
                {{ __('expenses.columns.description') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['beneficiary']">
                {{ __('expenses.columns.beneficiary') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['method']">
                {{ __('expenses.columns.payment_method') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['amount']" align="end" :numeric="true">
                {{ __('expenses.columns.amount') }}
            </x-ui.table.column>

            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        {{-- The same quick entry the expenses table carries, so there is
             one answer to what a three-field expense means. Its own key,
             because the expenses screen has an instance of its own. --}}
        <livewire:expenses.quick-add :row="true" wire:key="dashboard-quick-add" />

        @forelse ($rows as $expense)
            @php
                $label = $labels[$expense->expense_category_id] ?? ['name' => '', 'path' => ''];
            @endphp

            <x-ui.table.row wire:key="latest-{{ $expense->id }}">
                <x-ui.table.cell :class="$columns['date']" :numeric="true" align="start">
                    {{ Format::date($expense->spent_at, 'short') }}
                </x-ui.table.cell>

                <x-ui.table.cell>
                    <span class="block truncate text-body">{{ $label['name'] }}</span>

                    @if ($label['path'] !== '')
                        <span class="block truncate text-caption text-ink-subtle">{{ $label['path'] }}</span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['description']">
                    <span class="block truncate">{{ $expense->title }}</span>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['beneficiary']" :muted="true">
                    {{ $expense->beneficiary }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['method']">
                    @if ($expense->payment_method !== null)
                        <x-ui.badge size="sm" variant="neutral">
                            {{ $expense->payment_method->label() }}
                        </x-ui.badge>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['amount']" align="end" :numeric="true">
                    {{ money($expense->amount, $expense->currency) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    {{-- One verb, not a menu: the drawer is already on this
                         screen for the quick entry to expand into, and a
                         delete belongs where the undo banner is. --}}
                    <x-ui.button size="sm"
                                 variant="ghost"
                                 icon="pencil"
                                 wire:click="$dispatch('expense-edit', { expense: {{ $expense->id }} })">
                        <span class="sr-only">{{ __('expenses.actions.edit') }}</span>
                    </x-ui.button>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="7" class="py-0">
                    <x-ui.empty-state icon="receipt"
                                      :title="__('expenses.empty.title')"
                                      :description="__('expenses.empty.body')"
                                      class="border-0" />
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>
</div>
