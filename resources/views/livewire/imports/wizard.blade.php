{{--
    The import, step by step.

    Four screens and not one screen with parts of it disabled: each step
    asks one question, and the answer decides what the next one shows. The
    third is the point of the whole thing — nothing has been written when
    it is on screen, and the counts on it are counts of the reader's own
    file.

    A backup takes a fifth path of its own. It is recognised by its
    contents on upload (D-060), so there is no second upload box and no
    choice to get wrong: a file that replaces everything cannot be
    something somebody reaches by picking the wrong tab.

    Every figure on this screen was formatted in the component. Not for
    tidiness: `Format` owns how a number and a date are written, and a
    Blade file doing its own would be a second owner of the house style.
--}}
@php
    use App\Imports\Field;
    use App\Imports\ImportKind;
    use App\Livewire\Imports\Wizard;
    use App\Support\Format;
@endphp

<div class="space-y-6">
    {{-- Where the reader is, when there is a path to be along. --}}
    @unless (in_array($step, [Wizard::RESTORE], true))
        <ol class="flex flex-wrap items-center gap-x-2 gap-y-1 text-caption text-ink-subtle">
            @foreach ($chosen === ImportKind::Expenses ? ['upload', 'map', 'preview', 'done'] : ['upload', 'preview', 'done'] as $name)
                <li @class([
                    'flex items-center gap-2',
                    'font-semibold text-brand-ink' => $step === $name,
                    'text-ink-muted' => $step !== $name,
                ])>
                    @unless ($loop->first)
                        <x-ui.icon name="chevron-right" :size="14" class="rtl:rotate-180" aria-hidden="true" />
                    @endunless

                    <span @if ($step === $name) aria-current="step" @endif>{{ __('imports.steps.'.$name) }}</span>
                </li>
            @endforeach
        </ol>
    @endunless

    {{-- The file ------------------------------------------------------ --}}
    @if ($step === Wizard::UPLOAD)
        <div class="space-y-4">
            <x-ui.select id="import-kind"
                         :label="__('imports.kinds.title')"
                         :options="$kinds"
                         :selected="$kind"
                         :hint="$chosen->hint()"
                         wire:model.live="kind" />

            <x-ui.field :label="__('imports.upload.title')"
                        for="import-file"
                        :hint="__('imports.upload.hint', ['count' => Format::number($maxMegabytes)])"
                        :error="$errors->first('file')">
                <input type="file"
                       id="import-file"
                       accept="{{ $accept }}"
                       wire:model="file"
                       class="field-control h-auto cursor-pointer px-3 py-2 text-caption file:me-3 file:rounded-control file:border-0 file:bg-surface-sunken file:px-3 file:py-1.5 file:text-caption file:text-ink">

                <p wire:loading wire:target="file" class="flex items-center gap-2 text-caption text-ink-subtle">
                    <x-ui.icon name="loader-circle" :size="14" class="animate-spin" />
                    {{ __('imports.upload.reading') }}
                </p>
            </x-ui.field>

            <div class="rounded-card border border-line bg-surface-sunken p-4">
                <p class="text-body font-medium text-ink">{{ __('imports.upload.template') }}</p>

                <p class="mt-1 text-caption text-ink-subtle">{{ __('imports.upload.template_hint') }}</p>

                <p class="mt-1 text-caption text-ink-subtle" dir="auto">
                    {{ __('imports.columns_line', ['columns' => implode(', ', $columnNames)]) }}
                </p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <x-ui.button size="sm" variant="secondary" icon="file-spreadsheet" :href="$templates['xlsx']">
                        {{ __('imports.formats.xlsx') }}
                    </x-ui.button>

                    <x-ui.button size="sm" variant="ghost" icon="file-text" :href="$templates['csv']">
                        {{ __('imports.formats.csv') }}
                    </x-ui.button>
                </div>
            </div>

            <p class="flex items-start gap-2 text-caption text-ink-subtle">
                <x-ui.icon name="database" :size="14" class="mt-0.5 shrink-0" />
                {{ __('imports.upload.backup') }}
            </p>
        </div>
    @endif

    {{-- The columns --------------------------------------------------- --}}
    @if ($step === Wizard::MAP)
        <div class="space-y-5">
            <div>
                <h3 class="text-h4">{{ __('imports.map.title') }}</h3>

                <p class="mt-1 text-caption text-ink-subtle">{{ __('imports.map.subtitle') }}</p>

                <p class="mt-2 flex items-center gap-2 text-caption text-ink-muted">
                    <x-ui.icon name="file-spreadsheet" :size="14" />
                    <span class="truncate">{{ $fileName }}</span>
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($fields as $field)
                    <x-ui.select :label="$field->label()"
                                 :id="'import-map-'.$field->value"
                                 :options="$headings"
                                 :selected="$columns[$field->value] ?? ''"
                                 :placeholder="__('imports.map.ignore')"
                                 :required="$field->required()"
                                 :hint="$field->hint()"
                                 :error="$errors->first('columns.'.$field->value)"
                                 wire:model="columns.{{ $field->value }}" />
                @endforeach
            </div>

            <x-ui.toggle :label="__('imports.map.create_missing')"
                         :description="__('imports.map.create_missing_hint')"
                         id="import-create-missing"
                         wire:model.live="createMissing" />

            <div class="flex flex-wrap items-center gap-2 border-t border-line pt-4">
                <x-ui.button icon="eye" wire:click="toPreview" wire:loading.attr="disabled">
                    {{ __('imports.map.action') }}
                </x-ui.button>

                <x-ui.button variant="ghost" icon="x" wire:click="startOver">
                    {{ __('common.actions.cancel') }}
                </x-ui.button>
            </div>
        </div>
    @endif

    {{-- The preview --------------------------------------------------- --}}
    @if ($step === Wizard::PREVIEW)
        <div class="space-y-5">
            <div>
                <h3 class="text-h4">{{ __('imports.preview.title') }}</h3>

                <p class="mt-1 text-caption text-ink-subtle">
                    {{ $chosen === ImportKind::Expenses
                        ? __('imports.preview.subtitle', ['count' => Format::number(count($sample))])
                        : __('imports.template_preview.subtitle') }}
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                {{-- Exact rather than abbreviated: "12.5K rows would be
                     imported" is not a number anybody can check a file
                     against. --}}
                <x-ui.stat-card :label="__('imports.preview.rows')" :value="$summary['rows']" icon="file-spreadsheet" :compact="false" />
                <x-ui.stat-card :label="__('imports.preview.valid')" :value="$summary['valid']" icon="circle-check" :compact="false" />
                <x-ui.stat-card :label="__('imports.preview.invalid')" :value="$summary['invalid']" icon="circle-alert" :compact="false" />
            </div>

            @if (($summary['new_clients'] ?? 0) > 0)
                <x-ui.alert-banner variant="info" icon="briefcase">
                    {{ __('imports.template_preview.new_clients', [
                        'count' => Format::number($summary['new_clients']),
                        'names' => implode(__('imports.errors.separator'), $summary['client_names']),
                    ]) }}
                </x-ui.alert-banner>
            @endif

            @if (($summary['conflicts'] ?? []) !== [])
                <div class="space-y-3 rounded-card border border-line p-4">
                    <p class="text-body font-medium">{{ __('imports.template_preview.conflicts') }}</p>

                    <ul class="space-y-1 text-caption text-ink-subtle">
                        @foreach ($summary['conflicts'] as $conflict)
                            <li>{{ $conflict }}</li>
                        @endforeach

                        @if ($summary['more_conflicts'] > 0)
                            <li>{{ __('imports.template_preview.more', ['count' => Format::number($summary['more_conflicts'])]) }}</li>
                        @endif
                    </ul>

                    <x-ui.toggle id="import-replace"
                                 :label="__('imports.template_preview.replace')"
                                 :description="__('imports.template_preview.replace_hint')"
                                 :checked="$replace"
                                 wire:model.live="replace" />
                </div>
            @endif

            @if ($reconciliation !== [])
                @include('livewire.imports.reconciliation')
            @endif

            @if (($summary['new_categories'] ?? 0) > 0)
                <x-ui.alert-banner variant="info" icon="folder-tree">
                    {{ __('imports.preview.new_categories', ['count' => Format::number($summary['new_categories'])]) }}
                    <span class="mt-1 block text-ink">
                        {{ implode(__('imports.errors.separator'), $summary['new_paths']) }}
                        @if ($summary['new_remaining'] > 0)
                            {{ __('imports.preview.new_remaining', ['count' => Format::number($summary['new_remaining'])]) }}
                        @endif
                    </span>
                </x-ui.alert-banner>
            @endif

            @if ($chosen !== ImportKind::Expenses)
                <x-ui.table :sticky="false">
                    <x-slot:head>
                        <x-ui.table.column>{{ __('imports.preview.status') }}</x-ui.table.column>
                        @foreach ($columnNames as $column)
                            <x-ui.table.column>{{ $column }}</x-ui.table.column>
                        @endforeach
                    </x-slot:head>

                    @foreach ($sample as $row)
                        <x-ui.table.row>
                            <x-ui.table.cell>
                                <x-ui.badge :variant="$row['ok'] ? 'success' : 'danger'">{{ __($row['ok'] ? 'imports.preview.ok' : 'imports.preview.bad') }}</x-ui.badge>
                                <span class="text-caption text-ink-subtle" data-numeric>{{ $row['number'] }}</span>

                                @unless ($row['ok'])
                                    <span class="mt-1 block text-caption text-danger-ink">{{ $row['reason'] }}</span>
                                @endunless
                            </x-ui.table.cell>

                            @foreach ($row['cells'] as $cell)
                                <x-ui.table.cell :muted="true">{{ $cell }}</x-ui.table.cell>
                            @endforeach
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @else
            <x-ui.table :sticky="false">
                <x-slot:head>
                    <x-ui.table.column>{{ __('imports.preview.status') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('expenses.fields.spent_at') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('expenses.fields.category') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('expenses.fields.title') }}</x-ui.table.column>
                    <x-ui.table.column>{{ __('expenses.fields.beneficiary') }}</x-ui.table.column>
                    <x-ui.table.column align="end">{{ __('expenses.fields.amount') }}</x-ui.table.column>
                </x-slot:head>

                @foreach ($sample as $row)
                    <x-ui.table.row>
                        <x-ui.table.cell>
                            <span class="flex items-center gap-2">
                                <x-ui.badge :variant="$row['ok'] ? 'success' : 'danger'">
                                    {{ $row['ok'] ? __('imports.preview.ok') : __('imports.preview.bad') }}
                                </x-ui.badge>

                                <span class="text-caption text-ink-subtle" data-numeric>{{ $row['number'] }}</span>
                            </span>

                            @unless ($row['ok'])
                                <span class="mt-1 block text-caption text-danger-ink">{{ $row['reason'] }}</span>
                            @endunless
                        </x-ui.table.cell>

                        <x-ui.table.cell numeric>{{ $row['date'] }}</x-ui.table.cell>

                        <x-ui.table.cell>
                            <span class="flex flex-wrap items-center gap-2">
                                <span>{{ $row['category'] }}</span>

                                @if ($row['new'])
                                    <x-ui.badge variant="info">{{ __('imports.preview.new') }}</x-ui.badge>
                                @endif
                            </span>
                        </x-ui.table.cell>

                        <x-ui.table.cell muted>{{ $row['title'] }}</x-ui.table.cell>
                        <x-ui.table.cell muted>{{ $row['beneficiary'] }}</x-ui.table.cell>
                        <x-ui.table.cell numeric>{{ $row['amount'] }}</x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
            @endif

            @if ($summary['invalid'] > 0)
                <div class="space-y-3">
                    <x-ui.alert-banner variant="warning">
                        {{ __('imports.preview.dirty', ['count' => Format::number($summary['invalid'])]) }}
                    </x-ui.alert-banner>

                    <div class="rounded-card border border-line p-4">
                        <p class="text-body font-medium text-ink">{{ __('imports.preview.refused') }}</p>

                        <p class="mt-1 text-caption text-ink-subtle">
                            {{ __('imports.preview.listed', ['count' => Format::number(count($failures))]) }}
                        </p>

                        <ul class="mt-3 space-y-1 text-caption">
                            @foreach ($failures as $failure)
                                <li class="flex gap-2">
                                    <span class="shrink-0 font-medium text-ink" data-numeric>{{ $failure['row'] }}</span>
                                    <span class="text-ink-subtle">{{ $failure['reason'] }}</span>
                                </li>
                            @endforeach
                        </ul>

                        @if ($errorFile !== null)
                            <x-ui.button class="mt-3" size="sm" variant="ghost" icon="download" :href="$errorFile">
                                {{ __('imports.preview.error_file') }}
                            </x-ui.button>
                        @endif
                    </div>
                </div>
            @else
                <x-ui.alert-banner variant="success">
                    {{ __('imports.preview.clean') }}
                </x-ui.alert-banner>
            @endif

            {{-- The choice the acceptance criterion is about, made here
                 rather than before the file was read: the count of bad
                 rows is on the screen above it (D-058). --}}
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="mb-2 text-caption font-medium text-ink">{{ __('imports.preview.status') }}</legend>

                @foreach ($modes as $option)
                    <label class="flex cursor-pointer items-start gap-3 rounded-card border border-line p-4 transition hover:bg-surface-sunken has-checked:border-brand-500">
                        <input type="radio"
                               name="import-mode"
                               value="{{ $option->value }}"
                               wire:model="mode"
                               class="mt-0.5 size-4 shrink-0 accent-brand-500">

                        <span class="min-w-0">
                            <span class="block text-body font-medium text-ink">{{ $option->label() }}</span>
                            <span class="block text-caption text-ink-subtle">{{ $option->description() }}</span>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <div class="flex flex-wrap items-center gap-2 border-t border-line pt-4">
                <x-ui.button icon="upload" wire:click="confirm" wire:loading.attr="disabled">
                    {{ __('imports.preview.action') }}
                </x-ui.button>

                @if ($chosen === ImportKind::Expenses)
                    <x-ui.button variant="ghost" wire:click="backToMapping">
                        {{ __('imports.preview.back') }}
                    </x-ui.button>
                @endif

                <x-ui.button variant="ghost" icon="x" wire:click="startOver">
                    {{ __($chosen === ImportKind::Expenses ? 'common.actions.cancel' : 'imports.template_preview.back') }}
                </x-ui.button>
            </div>
        </div>
    @endif

    {{-- A backup, which is not an import ------------------------------ --}}
    @if ($step === Wizard::RESTORE)
        <div class="space-y-4">
            <div>
                <h3 class="text-h4">{{ __('imports.restore.title') }}</h3>

                <p class="mt-1 text-caption text-ink-subtle">{{ __('imports.restore.subtitle') }}</p>
            </div>

            <x-ui.alert-banner variant="danger" :title="__('imports.restore.holds', ['file' => $fileName])">
                {{ __('imports.restore.warning') }}
            </x-ui.alert-banner>

            @error('file')
                <p class="text-caption text-danger-ink">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="danger" icon="rotate-ccw" wire:click="restore" wire:loading.attr="disabled">
                    {{ __('imports.restore.action') }}
                </x-ui.button>

                <x-ui.button variant="ghost" icon="x" wire:click="startOver">
                    {{ __('imports.restore.cancel') }}
                </x-ui.button>
            </div>
        </div>
    @endif

    {{-- The result ---------------------------------------------------- --}}
    @if ($step === Wizard::DONE)
        <div class="space-y-4">
            @if (($result['kind'] ?? '') === 'backup')
                <x-ui.alert-banner variant="success" :title="__('imports.done.restored')">
                    {{ __('imports.done.restored_counts', [
                        'accounts' => Format::number($result['accounts'] ?? 0),
                        'categories' => Format::number($result['categories']),
                        'expenses' => Format::number($result['expenses']),
                        'overrides' => Format::number($result['overrides']),
                        'settings' => Format::number($result['settings']),
                        'clients' => Format::number($result['clients'] ?? 0),
                        'income' => Format::number($result['income'] ?? 0),
                    ]) }}
                </x-ui.alert-banner>
            @else
                <x-ui.alert-banner :variant="$result['rolled_back'] ? 'danger' : 'success'"
                                   :title="__($result['rolled_back'] ? 'imports.done.rolled_back' : 'imports.done.imported')">
                    {{ $result['rolled_back'] ? __('imports.done.rolled_back_why') : __('imports.done.partial_why') }}
                </x-ui.alert-banner>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.stat-card :label="__('imports.done.rows')" :value="$result['rows']" icon="file-spreadsheet" :compact="false" />
                    <x-ui.stat-card :label="__('imports.done.written')" :value="$result['imported']" icon="circle-check" :compact="false" />
                    <x-ui.stat-card :label="__('imports.done.failed')" :value="$result['failed']" icon="circle-alert" :compact="false" />
                    @isset ($result['categories'])
                        <x-ui.stat-card :label="__('imports.done.categories')" :value="$result['categories']" icon="folder-tree" :compact="false" />
                    @endisset
                </div>

                @if ($reconciliation !== [])
                    @include('livewire.imports.reconciliation')
                @endif

                @if ($failures !== [])
                    <div class="rounded-card border border-line p-4">
                        <p class="text-body font-medium text-ink">{{ __('imports.preview.refused') }}</p>

                        <ul class="mt-3 space-y-1 text-caption">
                            @foreach ($failures as $failure)
                                <li class="flex gap-2">
                                    <span class="shrink-0 font-medium text-ink" data-numeric>{{ $failure['row'] }}</span>
                                    <span class="text-ink-subtle">{{ $failure['reason'] }}</span>
                                </li>
                            @endforeach
                        </ul>

                        @if ($errorFile !== null)
                            <x-ui.button class="mt-3" size="sm" variant="ghost" icon="download" :href="$errorFile">
                                {{ __('imports.preview.error_file') }}
                            </x-ui.button>
                        @endif
                    </div>
                @endif
            @endif

            <x-ui.button variant="secondary" icon="upload" wire:click="startOver">
                {{ __('imports.done.again') }}
            </x-ui.button>
        </div>
    @endif
</div>
