{{--
    Where one person has worked, and the move that sends them somewhere
    else.

    Every line is a team and the day it started, newest first, so the top
    line is where they are now. A new move adds a line and changes none of
    the ones above it — which is what keeps a report for last March on
    March's department (P12.7).

    The oldest line carries no "take it back": it is the day they started,
    and without it the months before the next transfer would have no
    department at all.
--}}
@php
    use App\Support\Format;
@endphp

<div>
    <x-ui.drawer :name="\App\Livewire\Employees\Departments::DIALOG"
                 :title="__('employees.history.title')"
                 :description="$employee?->name ?? __('employees.history.subtitle')"
                 width="md">
        @if ($employee !== null)
            <div class="space-y-6">
                <form wire:submit="move" id="employee-move-form" class="space-y-6">
                    <div class="grid gap-6 sm:grid-cols-2">
                        <x-ui.select id="employee-move-department"
                                     :label="__('employees.fields.department')"
                                     :options="$departments"
                                     :selected="$department_id"
                                     :required="true"
                                     :placeholder="__('employees.history.choose')"
                                     :error="$errors->first('department_id')"
                                     wire:model="department_id" />

                        <x-ui.date-picker id="employee-move-from"
                                          :label="__('employees.fields.from_date')"
                                          :value="$from_date"
                                          :required="true"
                                          :hint="__('employees.hints.from_date')"
                                          :error="$errors->first('from_date')"
                                          wire:model="from_date" />
                    </div>

                    <x-ui.button type="submit"
                                 form="employee-move-form"
                                 variant="primary"
                                 icon="move"
                                 wire:loading.attr="disabled">
                        {{ __('employees.actions.move') }}
                    </x-ui.button>
                </form>

                <div class="space-y-2">
                    <h3 class="text-h3">{{ __('employees.history.heading') }}</h3>

                    <ul class="divide-y divide-line">
                        @foreach ($history as $line)
                            <li class="flex items-center justify-between gap-3 py-3"
                                wire:key="employee-move-{{ $line->id }}">
                                <span>
                                    <span class="block text-body">{{ $line->department?->name }}</span>
                                    <span class="block text-caption text-ink-subtle">
                                        {{ __('employees.history.from', ['date' => Format::date($line->from_date)]) }}
                                    </span>
                                </span>

                                @if ($line->id === $firstMove)
                                    <x-ui.badge variant="neutral">
                                        {{ __('employees.history.first_day') }}
                                    </x-ui.badge>
                                @else
                                    <x-ui.button size="sm"
                                                 variant="ghost"
                                                 icon="rotate-ccw"
                                                 wire:click="cancel({{ $line->id }})"
                                                 wire:confirm="{{ __('employees.history.confirm_cancel') }}">
                                        {{ __('employees.actions.cancel_move') }}
                                    </x-ui.button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.close') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
