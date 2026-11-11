{{--
    The settings, a card per group.

    Nothing here names a setting. The cards come from Settings::GROUPS,
    the fields from Settings::KINDS, and each one is drawn by what kind of
    value it holds — so adding a setting is an entry in those constants
    and a line of translation, never an edit to this file (D-068).

    The logo is the one field that saves itself: a file is chosen rather
    than typed, and the picture above the control is the file that is
    actually stored.
--}}
<div class="space-y-6">
    <form wire:submit="save" class="space-y-6">
        @foreach ($groups as $group => $fields)
            <x-ui.card :title="__('settings.groups.'.$group)" wire:key="group-{{ $group }}">
                <div class="space-y-6">
                    @foreach ($fields as $field)
                        @php($name = 'values.'.$field['key'])

                        <div wire:key="field-{{ $field['key'] }}" class="space-y-2">
                            @switch ($field['kind'])
                                @case (\App\Support\Settings::IMAGE)
                                    <x-ui.field :label="$field['label']"
                                                for="company-logo"
                                                :hint="$field['hint']"
                                                :error="$errors->first('logo')">
                                        <div class="flex flex-wrap items-center gap-4">
                                            {{-- What is stored, not what was
                                                 picked: the two are the same
                                                 thing here, because picking
                                                 stores it. --}}
                                            <span class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-control border border-line bg-surface-sunken">
                                                @if ($logoUrl !== null)
                                                    <img src="{{ $logoUrl }}"
                                                         alt="{{ $field['label'] }}"
                                                         class="size-full object-contain">
                                                @else
                                                    <x-ui.icon name="image" :size="20" class="text-ink-subtle" />
                                                @endif
                                            </span>

                                            <div class="min-w-0 flex-1 space-y-2">
                                                {{-- The same control the
                                                     expenses form uses for
                                                     a receipt, down to the
                                                     classes. --}}
                                                <input type="file"
                                                       id="company-logo"
                                                       wire:model="logo"
                                                       accept="{{ $accept }}"
                                                       class="field-control h-auto cursor-pointer px-3 py-2 text-caption file:me-3 file:rounded-control file:border-0 file:bg-surface-sunken file:px-3 file:py-1.5 file:text-caption file:text-ink">

                                                <p class="text-caption text-ink-subtle">{{ $logoHint }}</p>
                                            </div>

                                            @if ($logoUrl !== null)
                                                <x-ui.button type="button"
                                                             size="sm"
                                                             variant="ghost"
                                                             icon="trash-2"
                                                             wire:click="removeLogo">
                                                    {{ __('common.actions.delete') }}
                                                </x-ui.button>
                                            @endif
                                        </div>
                                    </x-ui.field>

                                    @break

                                @case (\App\Support\Settings::CHOICE)
                                    <x-ui.select :name="$name"
                                                 :id="$field['key']"
                                                 wire:model="{{ $name }}"
                                                 :label="$field['label']"
                                                 :hint="$field['hint']"
                                                 :options="$field['options']"
                                                 :selected="$values[$field['key']]"
                                                 :error="$errors->first($name)" />

                                    @break

                                @case (\App\Support\Settings::FLAG)
                                    <x-ui.toggle :id="$field['key']"
                                                 :label="$field['label']"
                                                 :description="$field['hint']"
                                                 wire:model.live="{{ $name }}" />

                                    @break

                                @case (\App\Support\Settings::MONEY)
                                    <x-ui.money-input :name="$name"
                                                      :id="$field['key']"
                                                      wire:model="{{ $name }}"
                                                      :label="$field['label']"
                                                      :hint="$field['hint']"
                                                      :error="$errors->first($name)" />

                                    @break

                                @case (\App\Support\Settings::PERCENT)
                                    <x-ui.input type="number"
                                                min="1"
                                                max="100"
                                                step="1"
                                                :name="$name"
                                                :id="$field['key']"
                                                wire:model="{{ $name }}"
                                                :label="$field['label']"
                                                :hint="$field['hint']"
                                                :error="$errors->first($name)" />

                                    @break

                                @default
                                    <x-ui.input :name="$name"
                                                :id="$field['key']"
                                                wire:model="{{ $name }}"
                                                :label="$field['label']"
                                                :hint="$field['hint']"
                                                :error="$errors->first($name)" />
                            @endswitch

                            {{-- Offered only where there is something to
                                 undo: a setting sitting on its default has
                                 nothing to be put back to. --}}
                            @if ($field['changed'])
                                <x-ui.button type="button"
                                             size="sm"
                                             variant="ghost"
                                             icon="rotate-ccw"
                                             class="-ms-3"
                                             wire:click="restore('{{ $field['key'] }}')">
                                    {{ __('common.actions.reset') }}
                                </x-ui.button>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endforeach

        <div class="flex justify-end">
            <x-ui.button type="submit" variant="primary" icon="check">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </div>
    </form>

    {{--
        What belongs to the person rather than to the system.

        One control, and the language is the right one to be here: the
        switch writes the session, so it changes what this browser reads
        without touching the language the system opens in for everybody
        else. The appearance is not here, because it is not a personal
        override — the switch in the topbar writes the very setting above,
        and drawing one value as two controls on one screen is how two
        controls come to disagree (D-068).
    --}}
    <x-ui.card :title="__('settings.account.title')" icon="user">
        <x-ui.field :label="__('settings.account.language')">
            <x-language-switcher />
        </x-ui.field>
    </x-ui.card>
</div>
