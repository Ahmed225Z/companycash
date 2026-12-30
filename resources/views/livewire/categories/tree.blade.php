{{--
    The category tree.

    It is a table, not a list of nested elements: seven columns of figures
    belong in columns, and the hierarchy is carried by the indent on the
    first cell plus `aria-level` on each row. The open and closed state
    lives on the component rather than in the markup, so a filter can open
    the way down to what it found instead of fighting the browser over it.

    Every figure here — the totals, the percentages, the dates — is written
    by App\Support\Format through `money()` and the components, so the
    Arabic numerals setting reaches this screen like any other.

    Rows are dragged by the grip in the first cell. The markup only says
    which row is which (`data-category`) and where the draggable region
    begins; sortable.js reads the drop out of the pointer and the component
    decides what it meant.
--}}
@php
    use App\Domain\Expenses\Models\ExpenseCategory;
    use App\Support\Format;
    use App\Support\Icon;

    // Column widths live here once so the head and the body cannot drift.
    $columns = [
        'type' => 'hidden w-28 lg:table-cell',
        'total' => 'w-36',
        'limit' => 'hidden w-40 md:table-cell',
        'status' => 'hidden w-36 sm:table-cell',
        'count' => 'hidden w-20 lg:table-cell',
        'actions' => 'w-12',
    ];
@endphp

<div class="space-y-4">
    {{-- What is on screen ---------------------------------------------- --}}
    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-56 flex-1">
                <x-ui.input type="search"
                            id="category-search"
                            icon="search"
                            :label="__('common.actions.search')"
                            :placeholder="__('categories.filters.search')"
                            wire:model.live.debounce.300ms="search" />
            </div>

            <x-ui.select id="category-period"
                         class="w-44"
                         :label="__('categories.filters.period')"
                         :options="$periods"
                         :selected="$period"
                         wire:model.live="period" />

            <x-ui.select id="category-type"
                         class="w-40"
                         :label="__('categories.fields.type')"
                         :options="$types"
                         :selected="$type"
                         :placeholder="__('categories.filters.type')"
                         wire:model.live="type" />

            <x-ui.select id="category-status"
                         class="w-44"
                         :label="__('categories.filters.status_label')"
                         :options="$statuses"
                         :selected="$status"
                         :placeholder="__('categories.filters.status')"
                         wire:model.live="status" />

            <x-ui.select id="category-activity"
                         class="w-36"
                         :label="__('categories.filters.activity_label')"
                         :options="$activities"
                         :selected="$activity"
                         :placeholder="__('categories.filters.activity')"
                         wire:model.live="activity" />
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
            {{-- Cumulative or direct: the one choice that changes what
                 every total on the screen means. --}}
            <div class="inline-flex rounded-pill border border-line bg-surface-sunken p-0.5"
                 role="group"
                 aria-label="{{ __('categories.filters.view') }}">
                @foreach ([true => 'rollup', false => 'own'] as $value => $key)
                    <button type="button"
                            wire:click="$set('rollup', {{ $value ? 'true' : 'false' }})"
                            aria-pressed="{{ $rollup === (bool) $value ? 'true' : 'false' }}"
                            title="{{ __('categories.tree.'.$key.'_total') }}"
                            @class([
                                'rounded-pill px-3 py-1.5 text-caption font-medium transition',
                                'bg-primary text-primary-ink shadow-sm' => $rollup === (bool) $value,
                                'text-ink-muted hover:text-ink' => $rollup !== (bool) $value,
                            ])>
                        {{ __('categories.tree.'.$key) }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button size="sm" icon="plus" wire:click="$dispatch('category-create')">
                    {{ __('categories.actions.add') }}
                </x-ui.button>

                {{-- The rows the filters leave, with the period's figures
                     beside each one. --}}
                <x-export-menu />

                @if ($filtering)
                    <x-ui.button size="sm" variant="ghost" icon="x" wire:click="clearFilters">
                        {{ __('common.actions.clear_filters') }}
                    </x-ui.button>
                @endif

                <x-ui.button size="sm" variant="secondary" icon="chevron-down" wire:click="expandAll">
                    {{ __('categories.actions.expand_all') }}
                </x-ui.button>

                <x-ui.button size="sm" variant="secondary" icon="chevron-up" wire:click="collapseAll">
                    {{ __('categories.actions.collapse_all') }}
                </x-ui.button>
            </div>
        </div>
    </x-ui.card>

    {{-- The last move, and the way back ------------------------------- --}}
    @if ($undo !== null)
        {{-- A move is its own confirmation — the row is visibly somewhere
             else — so what this says is not "saved" but "here is the way
             back". That is also why it stays instead of fading: an undo
             nobody can reach five seconds later is not an undo. --}}
        <x-ui.alert-banner variant="info" icon="move">
            @if ($undo['reordered'])
                {{ __('categories.tree.moved_within', ['name' => $undo['name']]) }}
            @elseif ($undo['parent'] === null)
                {{ __('categories.tree.moved_to_root', ['name' => $undo['name']]) }}
            @else
                {{ __('categories.tree.moved_under', ['name' => $undo['name'], 'parent' => $undo['parent']]) }}
            @endif

            <x-slot:actions>
                <x-ui.button size="sm" variant="secondary" icon="rotate-ccw" wire:click="undoMove">
                    {{ __('common.actions.undo') }}
                </x-ui.button>

                <x-ui.button size="sm" variant="ghost" wire:click="dismissUndo">
                    {{ __('common.dismiss') }}
                </x-ui.button>
            </x-slot:actions>
        </x-ui.alert-banner>
    @endif

    {{-- The tree -------------------------------------------------------- --}}
    <x-ui.table :zebra="false" :cards="false" data-sortable-tree>
        <x-slot:head>
            <x-ui.table.column>{{ __('categories.columns.name') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['type']">{{ __('categories.columns.type') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['total']" align="end" :numeric="true">
                {{ __('categories.columns.total') }}
            </x-ui.table.column>
            <x-ui.table.column :class="$columns['limit']">{{ __('categories.columns.limit') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['status']">{{ __('categories.columns.status') }}</x-ui.table.column>
            <x-ui.table.column :class="$columns['count']" align="end" :numeric="true">
                {{ __('categories.columns.count') }}
            </x-ui.table.column>
            <x-ui.table.column :class="$columns['actions']" align="end">
                <span class="sr-only">{{ __('common.labels.actions') }}</span>
            </x-ui.table.column>
        </x-slot:head>

        @forelse ($rows as $row)
            @php
                /** @var ExpenseCategory $category */
                $category = $row['category'];
                $report = $row['report'];
                $icon = $category->icon && Icon::exists($category->icon)
                    ? $category->icon
                    : ($row['branch'] ? 'folder-tree' : 'tag');

                // The bar is drawn against the limit's own period, which is
                // not the period the totals are read over — so it says which.
                $limitUsage = $report?->max === null ? null : __('categories.tree.limit_usage', [
                    'spent' => money($report->spent),
                    'max' => money($report->max),
                    'period' => $report->period->label(),
                ]);
            @endphp

            {{-- aria-level carries the hierarchy a table cannot; the open
                 state belongs to the button that controls it, below. --}}
            <x-ui.table.row wire:key="category-{{ $category->id }}"
                            data-category="{{ $category->id }}"
                            aria-level="{{ $category->depth + 1 }}">
                <x-ui.table.cell>
                    <div class="flex min-w-0 items-center gap-2"
                         style="padding-inline-start: {{ $category->depth * 1.5 }}rem">
                        {{-- The only draggable part of the row, so dragging
                             never competes with selecting a name or
                             reaching a button. It is not in the tab order:
                             a keyboard cannot drive a drag at all, and the
                             two moves it stands for are in the row's menu
                             below instead. --}}
                        <span data-tree-grip
                              draggable="true"
                              aria-hidden="true"
                              title="{{ __('categories.actions.reorder') }}"
                              class="flex size-5 shrink-0 items-center justify-center rounded-control text-ink-subtle transition hover:text-ink">
                            <x-ui.icon name="grip-vertical" :size="14" />
                        </span>

                        @if ($row['branch'])
                            <button type="button"
                                    wire:click="toggle({{ $category->id }})"
                                    class="flex size-6 shrink-0 items-center justify-center rounded-control text-ink-subtle transition hover:bg-surface-sunken hover:text-ink"
                                    aria-expanded="{{ $row['expanded'] ? 'true' : 'false' }}"
                                    aria-label="{{ __($row['expanded'] ? 'categories.tree.collapse' : 'categories.tree.expand', ['name' => $category->name]) }}">
                                <x-ui.icon name="chevron-right" :size="14"
                                           @class([
                                               'transition-transform rtl:-scale-x-100',
                                               'rotate-90' => $row['expanded'],
                                           ]) />
                            </button>
                        @else
                            {{-- Keeps names in one column whether or not a
                                 row has anything under it. --}}
                            <span class="size-6 shrink-0" aria-hidden="true"></span>
                        @endif

                        <span @class([
                            'flex size-7 shrink-0 items-center justify-center rounded-control',
                            'bg-brand-soft text-brand-ink' => $category->depth === 0,
                            'text-ink-subtle' => $category->depth > 0,
                        ])>
                            <x-ui.icon :name="$icon" :size="15" />
                        </span>

                        <span class="min-w-0">
                            <span class="block truncate text-body">{{ $category->name }}</span>

                            @if (filled($category->code))
                                <span class="block truncate text-caption text-ink-subtle" data-numeric>
                                    {{ $category->code }}
                                </span>
                            @endif
                        </span>

                        @if ($category->is_system)
                            {{-- Written by the receivables and the capital
                                 screens, so the row's verbs are not offered
                                 below. The badge is why. --}}
                            <x-ui.badge size="sm" variant="neutral"
                                        :title="__('categories.tree.system_hint')">
                                {{ __('categories.tree.system') }}
                            </x-ui.badge>
                        @endif

                        @unless ($category->is_active)
                            <x-ui.badge size="sm" variant="neutral">
                                {{ __('common.labels.inactive') }}
                            </x-ui.badge>
                        @endunless
                    </div>
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['type']" :muted="true">
                    {{ $category->type?->label() }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['total']" align="end" :numeric="true">
                    {{ money($row['total']) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['limit']">
                    @if ($limitUsage !== null)
                        <x-ui.progress size="sm"
                                       :value="$report->spent"
                                       :max="$report->max"
                                       :status="$report->status"
                                       :title="$limitUsage" />
                    @else
                        <span class="text-caption text-ink-subtle">{{ __('categories.tree.no_limit') }}</span>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['status']">
                    @if ($report?->hasLimits())
                        <x-ui.badge :variant="$report->tone()" :dot="true" size="sm">
                            {{ $report->status->label() }}
                        </x-ui.badge>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['count']" align="end" :numeric="true" :muted="true">
                    {{ Format::number($row['count']) }}
                </x-ui.table.cell>

                <x-ui.table.cell :class="$columns['actions']" align="end">
                    {{-- The verbs this screen offers. $dispatch raises a
                         Livewire event in the browser, so the drawer opens
                         without a trip to the server and back first.

                         Adding a sub-category is the one that earns a
                         button of its own: it is how a tree grows, and the
                         parent is already decided by the row it sits on. --}}
                    <div class="flex items-center justify-end gap-0.5">
                        @if ($category->is_system)
                            {{-- Nothing here. A system category is named,
                                 placed and kept by the module that writes
                                 into it, and the actions refuse all three
                                 (CategoryException) — so the menu that
                                 offered them is not drawn at all. --}}
                            <span class="pe-2 text-caption text-ink-subtle">
                                {{ __('categories.tree.system_locked') }}
                            </span>
                        @else
                        @if ($category->depth < ExpenseCategory::MAX_DEPTH)
                            <button type="button"
                                    wire:click="$dispatch('category-create', { parent: {{ $category->id }} })"
                                    class="flex size-8 items-center justify-center rounded-control text-ink-subtle transition hover:bg-surface-sunken hover:text-ink"
                                    aria-label="{{ __('categories.actions.add_child') }}"
                                    title="{{ __('categories.actions.add_child') }}">
                                <x-ui.icon name="plus" :size="16" />
                            </button>
                        @endif

                        <x-ui.dropdown align="end" width="w-56" size="sm" variant="ghost">
                            <x-slot:trigger>
                                <x-ui.icon name="ellipsis" :size="16" />
                                <span class="sr-only">{{ __('common.labels.actions') }}</span>
                            </x-slot:trigger>

                            <x-ui.dropdown-item icon="pencil"
                                                wire:click="$dispatch('category-edit', { category: {{ $category->id }} })">
                                {{ __('categories.actions.edit') }}
                            </x-ui.dropdown-item>

                            {{-- What the grip does, for anyone not using a
                                 pointer. Changing the parent is the form's
                                 job, which offers only the parents that
                                 would be accepted. --}}
                            <x-ui.dropdown-item icon="arrow-up" wire:click="moveUp({{ $category->id }})">
                                {{ __('categories.actions.move_up') }}
                            </x-ui.dropdown-item>

                            <x-ui.dropdown-item icon="arrow-down" wire:click="moveDown({{ $category->id }})">
                                {{ __('categories.actions.move_down') }}
                            </x-ui.dropdown-item>

                            <x-ui.dropdown-item icon="trash-2"
                                                variant="danger"
                                                wire:click="$dispatch('category-delete', { category: {{ $category->id }} })">
                                {{ __('common.actions.delete') }}
                            </x-ui.dropdown-item>
                        </x-ui.dropdown>
                        @endif
                    </div>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="7" class="py-0">
                    @if ($anyCategories)
                        <x-ui.empty-state icon="search"
                                          :title="__('common.no_results')"
                                          :description="__('categories.empty.no_matches')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button variant="secondary" icon="x" wire:click="clearFilters">
                                    {{ __('common.actions.clear_filters') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @else
                        <x-ui.empty-state icon="folder-tree"
                                          :title="__('categories.empty.title')"
                                          :description="__('categories.empty.body')"
                                          class="border-0">
                            <x-slot:actions>
                                <x-ui.button icon="plus" wire:click="$dispatch('category-create')">
                                    {{ __('categories.actions.add') }}
                                </x-ui.button>
                            </x-slot:actions>
                        </x-ui.empty-state>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>

    {{-- What the figures above actually mean, in a sentence. --}}
    <p class="text-caption text-ink-subtle">
        {{ __('categories.tree.reading_'.($rollup ? 'rollup' : 'own'), ['period' => $rangeLabel]) }}
    </p>
</div>
