{{--
    The settings that are a timeline: the rates, the approval ceiling, the
    thresholds the monthly alerts are read against.

    Each row says three things, and the third one is the point of the
    card: what the setting is, what it is today, and since when. A rate
    with no date beside it is a figure nobody can check, and the whole
    reason these are not on the card above is that their old values still
    matter (§2 principle 7, §15-4).

    Nothing here names a setting either. The rows come from
    Settings::DATED, their cards from Settings::GROUPS, their controls
    from Settings::KINDS — so a threshold added in P14.10 turns up here
    with no edit to this file (D-068).
--}}
@php
    use App\Support\Format;
    use App\Support\Settings;
@endphp

<div class="space-y-6">
    @foreach ($groups as $group => $settings)
        <x-ui.card :title="__('settings.groups.'.$group)"
                   :subtitle="__('settings.dated.subtitle')"
                   icon="history"
                   wire:key="dated-group-{{ $group }}">
            <div class="divide-y divide-line">
                @foreach ($settings as $setting)
                    <div wire:key="dated-{{ $setting['key'] }}" class="space-y-2 py-4 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-body">{{ $setting['label'] }}</p>

                                <p class="mt-1 max-w-prose text-caption text-ink-subtle">
                                    {{ $setting['hint'] }}
                                </p>
                            </div>

                            <div class="flex items-center gap-3">
                                <span class="text-end">
                                    <span class="block text-body" dir="ltr">{{ $setting['value'] }}</span>

                                    <span class="block text-caption text-ink-subtle">
                                        {{ $setting['since'] === null
                                            ? __('settings.dated.default')
                                            : __('settings.dated.since', ['date' => Format::date($setting['since'])]) }}
                                    </span>
                                </span>

                                <x-ui.button size="sm"
                                             variant="secondary"
                                             icon="pencil"
                                             wire:click="edit('{{ $setting['key'] }}')">
                                    {{ __('settings.dated.actions.change') }}
                                </x-ui.button>
                            </div>
                        </div>

                        {{-- The timeline itself, where there is one: the
                             line typed with the wrong year is the one
                             somebody has to be able to find again. --}}
                        @if ($setting['lines'] !== [])
                            <ul class="space-y-1">
                                @foreach ($setting['lines'] as $line)
                                    <li wire:key="dated-line-{{ $line['id'] }}"
                                        class="flex flex-wrap items-center gap-2 text-caption text-ink-subtle">
                                        <span dir="ltr">{{ $line['value'] }}</span>

                                        <span>
                                            {{ __('settings.dated.from', ['date' => Format::date($line['from'])]) }}
                                        </span>

                                        <x-ui.button size="sm"
                                                     variant="ghost"
                                                     icon="trash-2"
                                                     wire:click="remove({{ $line['id'] }})"
                                                     wire:confirm="{{ __('settings.dated.confirm_remove', [
                                                         'name' => $setting['label'],
                                                         'date' => Format::date($line['from']),
                                                     ]) }}">
                                            {{ __('common.actions.delete') }}
                                        </x-ui.button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-ui.card>
    @endforeach

    <x-ui.drawer :name="\App\Livewire\Settings\Dated::DIALOG"
                 :title="$heading"
                 :description="__('settings.dated.form.subtitle')"
                 width="sm">
        <form wire:submit="save" id="setting-line-form" class="space-y-6">
            @switch ($kind)
                @case (Settings::CHOICE)
                    <x-ui.select id="setting-line-value"
                                 :label="__('settings.dated.value')"
                                 :options="$options"
                                 :selected="$value"
                                 :required="true"
                                 :error="$errors->first('value')"
                                 wire:model="value" />

                    @break

                @case (Settings::MONEY)
                    <x-ui.money-input id="setting-line-value"
                                      :label="__('settings.dated.value')"
                                      :hint="__('settings.dated.hints.money')"
                                      :error="$errors->first('value')"
                                      wire:model="value" />

                    @break

                @case (Settings::RATE)
                    <x-ui.input id="setting-line-value"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                dir="ltr"
                                :label="__('settings.dated.value')"
                                :required="true"
                                :error="$errors->first('value')"
                                wire:model="value" />

                    @break

                @default
                    <x-ui.input id="setting-line-value"
                                type="number"
                                step="1"
                                min="1"
                                dir="ltr"
                                :label="__('settings.dated.value')"
                                :required="true"
                                :error="$errors->first('value')"
                                wire:model="value" />
            @endswitch

            <x-ui.date-picker id="setting-line-from"
                              :label="__('settings.dated.effective_from')"
                              :value="$effective_from"
                              :required="true"
                              :hint="__('settings.dated.hints.effective_from')"
                              :error="$errors->first('effective_from')"
                              wire:model="effective_from" />

            @error('key')
                <p class="text-caption text-danger-ink">{{ $message }}</p>
            @enderror
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="setting-line-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
