{{--
    Hire somebody, or edit what is true of them.

    The team is on this form only while the row is being added: it starts
    the history on the first day. Moving an existing employee is a dated
    line of its own, in the drawer beside this one — a field edited here
    would rewrite the months behind it (P12.7).

    The commission is drawn only for somebody who sells, and it is two
    fields: the rate, and the day it starts. A rate is a timeline in this
    system (P12.8), so a rise is a line from the day it was agreed and the
    months behind it keep what they paid. Saving the pair unchanged writes
    nothing at all.

    The action clears the rate when the flag goes off rather than trusting
    the field to stay empty, because a rate on a row that does not sell is
    a number P14.2 would have to decide whether to believe — and it clears
    it from today, not from the beginning.
--}}
<div>
    <x-ui.drawer :name="\App\Livewire\Employees\Form::DIALOG"
                 :title="$heading"
                 :description="__('employees.form.subtitle')"
                 width="md">
        <form wire:submit="save" id="employee-form" class="space-y-6">
            <x-ui.input id="employee-form-name"
                        :label="__('employees.fields.name')"
                        :required="true"
                        :error="$errors->first('name')"
                        wire:model="name" />

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.input id="employee-form-job"
                            :label="__('employees.fields.job_title')"
                            :hint="__('employees.hints.job_title')"
                            :error="$errors->first('job_title')"
                            wire:model="job_title" />

                @unless ($editing)
                    <x-ui.select id="employee-form-department"
                                 :label="__('employees.fields.department')"
                                 :options="$departments"
                                 :selected="$department_id"
                                 :required="true"
                                 :hint="__('employees.hints.department')"
                                 :error="$errors->first('department_id')"
                                 wire:model="department_id" />
                @endunless
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.date-picker id="employee-form-started"
                                  :label="__('employees.fields.started_on')"
                                  :value="$started_on"
                                  :required="true"
                                  :hint="__('employees.hints.started_on')"
                                  :error="$errors->first('started_on')"
                                  wire:model="started_on" />

                <x-ui.date-picker id="employee-form-ended"
                                  :label="__('employees.fields.ended_on')"
                                  :value="$ended_on"
                                  :hint="__('employees.hints.ended_on')"
                                  :error="$errors->first('ended_on')"
                                  wire:model="ended_on" />
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <x-ui.money-input id="employee-form-salary"
                                  :label="__('employees.fields.salary')"
                                  :value="$salary"
                                  :required="true"
                                  :hint="__('employees.hints.salary')"
                                  :error="$errors->first('salary')"
                                  wire:model="salary" />

                <x-ui.select id="employee-form-account"
                             :label="__('employees.fields.account')"
                             :options="$accounts"
                             :selected="$user_id"
                             :placeholder="__('employees.no_account')"
                             :hint="__('employees.hints.account')"
                             :error="$errors->first('user_id')"
                             wire:model="user_id" />
            </div>

            <x-ui.toggle id="employee-form-sales"
                         :label="__('employees.fields.is_sales')"
                         :description="__('employees.hints.is_sales')"
                         :checked="$is_sales"
                         wire:model.live="is_sales" />

            @if ($is_sales)
                <div class="grid gap-4 md:grid-cols-2">
                    <x-ui.input id="employee-form-commission"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                dir="ltr"
                                :label="__('employees.fields.commission_rate')"
                                :hint="__('employees.hints.commission_rate')"
                                :error="$errors->first('commission_rate')"
                                wire:model="commission_rate" />

                    <x-ui.date-picker id="employee-form-commission-from"
                                      :label="__('employees.fields.commission_from')"
                                      :value="$commission_from"
                                      :hint="__('employees.hints.commission_from')"
                                      :error="$errors->first('commission_from')"
                                      wire:model="commission_from" />
                </div>
            @endif
        </form>

        <x-slot:footer>
            <x-ui.button variant="ghost" data-dialog-close>
                {{ __('common.actions.cancel') }}
            </x-ui.button>

            <x-ui.button type="submit"
                         form="employee-form"
                         variant="primary"
                         icon="check"
                         wire:loading.attr="disabled">
                {{ __('common.actions.save') }}
            </x-ui.button>
        </x-slot:footer>
    </x-ui.drawer>
</div>
