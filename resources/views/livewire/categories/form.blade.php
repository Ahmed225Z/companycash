{{--
    Add a category, or edit one.

    Three groups, in the order somebody fills them: what the category is,
    how it looks in the tree, and what it is allowed to spend. The limits
    come last on purpose — they are the part that carries a warning, and a
    warning is easier to read once the thing it is about has a name.
--}}
<div>
    <x-ui.drawer :name="\App\Livewire\Categories\Form::DIALOG"
                 :title="$heading"
                 :description="__('categories.form.subtitle')"
                 width="lg">
        <form wire:submit="save" id="category-form" class="space-y-6">
            {{-- What it is ------------------------------------------- --}}
            <fieldset class="space-y-4">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('categories.form.basics') }}
                </legend>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input id="category-name-ar"
                                :label="__('categories.fields.name_ar')"
                                :required="true"
                                :error="$errors->first('name_ar')"
                                wire:model="name_ar" />

                    <x-ui.input id="category-name-en"
                                :label="__('categories.fields.name_en')"
                                :hint="__('categories.hints.name_en')"
                                :error="$errors->first('name_en')"
                                wire:model="name_en" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select id="category-parent"
                                 :label="__('categories.fields.parent')"
                                 :options="$parents"
                                 :selected="$parent_id"
                                 :placeholder="__('categories.tree.root')"
                                 :hint="__('categories.hints.parent')"
                                 :error="$errors->first('parent_id')"
                                 wire:model="parent_id" />

                    <x-ui.select id="category-type"
                                 :label="__('categories.fields.type')"
                                 :options="$types"
                                 :selected="$type"
                                 :required="true"
                                 :error="$errors->first('type')"
                                 wire:model="type" />
                </div>

                {{-- The team this category's spending usually belongs to.
                     What the expense form fills itself in with, and what
                     the branches underneath inherit when they are
                     created. Left empty, the shared department answers. --}}
                <x-ui.select id="category-department"
                             :label="__('categories.fields.default_department')"
                             :options="$departments"
                             :selected="$default_department_id"
                             :hint="__('categories.hints.default_department')"
                             :placeholder="__('common.labels.none')"
                             :error="$errors->first('default_department_id')"
                             wire:model="default_department_id" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input id="category-code"
                                :label="__('categories.fields.code')"
                                :hint="__('categories.hints.code')"
                                :error="$errors->first('code')"
                                wire:model="code" />
                </div>

                <x-ui.textarea id="category-description"
                               :label="__('categories.fields.description')"
                               :rows="2"
                               :error="$errors->first('description')"
                               wire:model="description" />
            </fieldset>

            {{-- How it looks ----------------------------------------- --}}
            <fieldset class="space-y-4 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('categories.form.presentation') }}
                </legend>

                <x-ui.field :label="__('categories.fields.icon')" :error="$errors->first('icon')">
                    <div class="flex max-h-40 flex-wrap gap-1.5 overflow-y-auto rounded-control border border-line bg-surface-sunken p-2">
                        <button type="button"
                                wire:click="$set('icon', null)"
                                aria-pressed="{{ $icon === null ? 'true' : 'false' }}"
                                title="{{ __('common.labels.none') }}"
                                @class([
                                    'flex size-9 items-center justify-center rounded-control border transition',
                                    'border-brand bg-brand-soft text-brand-ink' => $icon === null,
                                    'border-transparent text-ink-subtle hover:bg-surface' => $icon !== null,
                                ])>
                            <x-ui.icon name="x" :size="16" />
                        </button>

                        @foreach ($icons as $name)
                            <button type="button"
                                    wire:click="$set('icon', '{{ $name }}')"
                                    aria-pressed="{{ $icon === $name ? 'true' : 'false' }}"
                                    title="{{ $name }}"
                                    @class([
                                        'flex size-9 items-center justify-center rounded-control border transition',
                                        'border-brand bg-brand-soft text-brand-ink' => $icon === $name,
                                        'border-transparent text-ink-muted hover:bg-surface' => $icon !== $name,
                                    ])>
                                <x-ui.icon :name="$name" :size="16" />
                            </button>
                        @endforeach
                    </div>
                </x-ui.field>

                <x-ui.field :label="__('categories.fields.color')"
                            :hint="__('categories.hints.color')"
                            :error="$errors->first('color')">
                    <div class="flex items-center gap-2">
                        {{-- The swatch has no value of its own: the colour
                             is the property, and an unset one leaves the
                             picker on whatever the browser opens with. --}}
                        <input type="color"
                               id="category-color"
                               wire:model="color"
                               class="size-10 cursor-pointer rounded-control border border-line-strong bg-surface p-1">

                        <span class="text-caption text-ink-subtle" data-numeric>{{ $color ?? '—' }}</span>

                        @if ($color !== null)
                            <x-ui.button size="sm" variant="ghost" icon="x" wire:click="$set('color', null)">
                                {{ __('common.labels.none') }}
                            </x-ui.button>
                        @endif
                    </div>
                </x-ui.field>

                <x-ui.toggle id="category-active"
                             :label="__('categories.fields.is_active')"
                             :description="__('categories.hints.is_active')"
                             :checked="$is_active"
                             wire:model="is_active" />
            </fieldset>

            {{-- What it may spend ------------------------------------ --}}
            <fieldset class="space-y-4 border-t border-line pt-6">
                <legend class="text-caption font-medium text-ink-subtle">
                    {{ __('categories.form.limits') }}
                </legend>

                <x-ui.alert-banner variant="info" :dismissible="false">
                    {{ __('categories.hints.limits') }}
                </x-ui.alert-banner>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.money-input id="category-min-limit"
                                      :label="__('categories.fields.min_limit')"
                                      :error="$errors->first('min_limit')"
                                      wire:model="min_limit" />

                    <x-ui.money-input id="category-max-limit"
                                      :label="__('categories.fields.max_limit')"
                                      :error="$errors->first('max_limit')"
                                      wire:model="max_limit" />
                </div>

                <x-ui.select id="category-limit-period"
                             :label="__('categories.fields.limit_period')"
                             :options="$periods"
                             :selected="$limit_period"
                             :error="$errors->first('limit_period')"
                             wire:model="limit_period" />

                <x-ui.toggle id="category-limit-children"
                             :label="__('categories.fields.limit_includes_children')"
                             :description="__('categories.hints.limit_includes_children')"
                             :checked="$limit_includes_children"
                             wire:model="limit_includes_children" />
            </fieldset>
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit" form="category-form" icon="check" wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
