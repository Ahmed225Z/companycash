{{--
    Record an expense, or edit one.

    Three groups, in the order somebody with a receipt in their hand fills
    them: what was spent and when, how it was paid and to whom, and the
    receipt itself. The first group is the whole of a quick entry — the two
    below it are what makes the reports able to answer a question.

    The category is picked by searching rather than from a list of forty-one
    indented options: the search runs on the server, over the name in both
    languages, the code and the names of the parents above it, so the tree
    stays the only place those relationships are written down.
--}}
@php
    use App\Support\Format;
    use App\Support\Icon;
@endphp

<div>
    <x-ui.drawer :name="\App\Livewire\Expenses\Form::DIALOG"
                 :title="$heading"
                 :description="__('expenses.form.subtitle')"
                 width="lg">
        <form wire:submit="save" id="expense-form" class="space-y-6">
            {{-- What was spent --------------------------------------- --}}
            <fieldset class="space-y-4">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('expenses.form.sections.expense') }}
                </legend>

                <x-ui.field :label="__('expenses.fields.category')"
                            for="expense-category-search"
                            :required="true"
                            :error="$errors->first('expense_category_id')">
                    @if ($selected)
                        {{-- Chosen: the name, the branch above it, and the
                             way back to the search. --}}
                        <div class="flex items-center gap-3 rounded-control border border-line-strong bg-surface-sunken px-3 py-2">
                            <x-ui.icon name="folder-tree" :size="16" class="shrink-0 text-ink-subtle" />

                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-body text-ink">{{ $selected->name }}</span>

                                @if ($selectedPath !== '')
                                    <span class="block truncate text-caption text-ink-subtle">{{ $selectedPath }}</span>
                                @endif
                            </span>

                            @if (! $selected->is_active)
                                <x-ui.badge size="sm" variant="neutral">
                                    {{ __('expenses.picker.inactive') }}
                                </x-ui.badge>
                            @endif

                            <x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="clearCategory">
                                {{ __('expenses.picker.change') }}
                            </x-ui.button>
                        </div>
                    @else
                        <div class="space-y-2">
                            <x-ui.input type="search"
                                        id="expense-category-search"
                                        icon="search"
                                        :placeholder="__('expenses.picker.search')"
                                        wire:model.live.debounce.250ms="categoryQuery" />

                            <div class="max-h-56 space-y-1 overflow-y-auto rounded-control border border-line bg-surface-sunken p-2">
                                @forelse ($matches as $match)
                                    <button type="button"
                                            wire:key="pick-{{ $match['category']->id }}"
                                            wire:click="pickCategory({{ $match['category']->id }})"
                                            class="flex w-full items-center gap-2 rounded-control px-2 py-1.5 text-start transition hover:bg-surface">
                                        @php
                                            // A category can carry an icon
                                            // the interface no longer ships.
                                            $icon = $match['category']->icon && Icon::exists($match['category']->icon)
                                                ? $match['category']->icon
                                                : 'tag';
                                        @endphp

                                        <x-ui.icon :name="$icon" :size="14" class="shrink-0 text-ink-subtle" />

                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-body text-ink">
                                                {{ $match['category']->name }}
                                            </span>

                                            @if ($match['path'] !== '')
                                                <span class="block truncate text-caption text-ink-subtle">
                                                    {{ $match['path'] }}
                                                </span>
                                            @endif
                                        </span>

                                        @if (filled($match['category']->code))
                                            <span class="shrink-0 text-caption text-ink-subtle" data-numeric>
                                                {{ $match['category']->code }}
                                            </span>
                                        @endif
                                    </button>
                                @empty
                                    <p class="px-2 py-6 text-center text-caption text-ink-subtle">
                                        {{ __('expenses.picker.empty') }}
                                    </p>
                                @endforelse

                                @if ($remaining > 0)
                                    <p class="px-2 pt-1 text-caption text-ink-subtle">
                                        {{ __('expenses.picker.more', ['count' => Format::number($remaining)]) }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    @endif
                </x-ui.field>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.money-input id="expense-amount"
                                      :label="__('expenses.fields.amount')"
                                      :required="true"
                                      :error="$errors->first('amount')"
                                      wire:model="amount" />

                    <x-ui.date-picker id="expense-spent-at"
                                      :label="__('expenses.fields.spent_at')"
                                      :required="true"
                                      :hint="__('expenses.hints.spent_at')"
                                      :error="$errors->first('spent_at')"
                                      wire:model="spent_at" />
                </div>

                <x-ui.input id="expense-title"
                            :label="__('expenses.fields.title')"
                            :hint="__('expenses.hints.title')"
                            :error="$errors->first('title')"
                            wire:model="title" />
            </fieldset>

            {{-- How it was paid -------------------------------------- --}}
            <fieldset class="space-y-4 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('expenses.form.sections.details') }}
                </legend>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input id="expense-beneficiary"
                                :label="__('expenses.fields.beneficiary')"
                                :hint="__('expenses.hints.beneficiary')"
                                :error="$errors->first('beneficiary')"
                                wire:model="beneficiary" />

                    <x-ui.select id="expense-payment-method"
                                 :label="__('expenses.fields.payment_method')"
                                 :options="$methods"
                                 :selected="$payment_method"
                                 :placeholder="__('common.labels.none')"
                                 :error="$errors->first('payment_method')"
                                 wire:model="payment_method" />
                </div>

                <x-ui.input id="expense-reference"
                            :label="__('expenses.fields.reference')"
                            :hint="__('expenses.hints.reference')"
                            :error="$errors->first('reference')"
                            wire:model="reference" />

                <x-ui.textarea id="expense-notes"
                               :label="__('expenses.fields.notes')"
                               :rows="2"
                               :error="$errors->first('notes')"
                               wire:model="notes" />
            </fieldset>

            {{-- The receipt ------------------------------------------ --}}
            <fieldset class="space-y-4 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('expenses.form.sections.attachment') }}
                </legend>

                @if ($attachmentPath !== null && ! $attachment)
                    {{-- Already attached. Opened through the route behind
                         the login, never from a public URL. --}}
                    <div class="flex items-center gap-3 rounded-control border border-line bg-surface-sunken px-3 py-2">
                        <x-ui.icon name="receipt" :size="16" class="shrink-0 text-ink-subtle" />

                        <span class="min-w-0 flex-1 truncate text-caption text-ink-muted">
                            {{ __('expenses.attachment.current') }}
                        </span>

                        @if ($editing)
                            <x-ui.button size="sm"
                                         variant="ghost"
                                         icon="eye"
                                         :href="route('expenses.attachment', $expenseId)">
                                {{ __('expenses.attachment.open') }}
                            </x-ui.button>
                        @endif

                        <x-ui.button size="sm" variant="ghost" icon="x" wire:click="removeAttachment">
                            {{ __('expenses.attachment.remove') }}
                        </x-ui.button>
                    </div>
                @endif

                <x-ui.field :label="__('expenses.fields.attachment')"
                            for="expense-attachment"
                            :hint="__('expenses.attachment.hint', ['size' => Format::number($maxMegabytes)])"
                            :error="$errors->first('attachment')">
                    <input type="file"
                           id="expense-attachment"
                           accept="{{ $accept }}"
                           wire:model="attachment"
                           class="field-control h-auto cursor-pointer px-3 py-2 text-caption file:me-3 file:rounded-control file:border-0 file:bg-surface-sunken file:px-3 file:py-1.5 file:text-caption file:text-ink">

                    <p wire:loading wire:target="attachment" class="text-caption text-ink-subtle">
                        {{ __('expenses.attachment.uploading') }}
                    </p>
                </x-ui.field>
            </fieldset>
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            @unless ($editing)
                {{-- The button that makes a stack of receipts bearable:
                     the category, the day, the method and the beneficiary
                     stay, and the figure is asked for again. --}}
                <x-ui.button variant="secondary"
                             icon="plus"
                             wire:click="saveAndNew"
                             wire:loading.attr="disabled">
                    {{ __('common.actions.save_and_new') }}
                </x-ui.button>
            @endunless

            <x-ui.button type="submit" form="expense-form" icon="check" wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
