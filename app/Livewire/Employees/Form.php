<?php

namespace App\Livewire\Employees;

use App\Domain\Access\Enums\Ability;
use App\Domain\Organization\Actions\CreateEmployee;
use App\Domain\Organization\Actions\UpdateEmployee;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Timeline;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The drawer that hires somebody, or edits what is true of them.
 *
 * The department is on this form only while the employee is being added,
 * and that is the point of the phase rather than a simplification. A new
 * row starts a history on its first day; an existing one is *moved*,
 * which is a dated line of its own (see Departments and MoveEmployee). A
 * drawer that let the team be edited here would rewrite the months behind
 * it, which is the one thing the history exists to prevent.
 *
 * The account is a plain field with one rule behind it: one account is one
 * employee, refused by the action naming whoever already holds it, because
 * the commission in P14.2 travels from a client through that account to
 * this row (D-078).
 */
class Form extends Component
{
    public const DIALOG = 'employee-form';

    public ?int $employeeId = null;

    public string $name = '';

    public string $job_title = '';

    public string $user_id = '';

    public string $department_id = '';

    public string $started_on = '';

    public string $ended_on = '';

    public string $salary = '';

    public bool $is_sales = false;

    public string $commission_rate = '';

    /**
     * The day the commission starts being the commission.
     *
     * On the form because the rate is a timeline and not a field (P12.8):
     * a rise agreed in July is a line from July, and the months before it
     * keep what they paid. It opens on the day the rate in force started,
     * so saving the form back unchanged writes nothing.
     */
    public string $commission_from = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageUsers->value);
    }

    #[On('employee-create')]
    public function create(): void
    {
        $this->blank();
        $this->show();
    }

    #[On('employee-edit')]
    public function edit(int $employee): void
    {
        $model = Employee::findOrFail($employee);

        $this->blank();

        $this->employeeId = $model->getKey();
        $this->name = $model->name;
        $this->job_title = (string) $model->job_title;
        $this->user_id = (string) $model->user_id;
        $this->started_on = $model->started_on->toDateString();
        $this->ended_on = $model->ended_on?->toDateString() ?? '';
        $this->salary = (string) $model->salary;
        $this->is_sales = $model->is_sales;
        $rate = $model->commissionRateOn();

        $this->commission_rate = $rate ?? '';
        $this->commission_from = Timeline::startOf(Employee::COMMISSION_RATE, $model)
            ?? now()->toDateString();

        $this->show();
    }

    public function save(CreateEmployee $create, UpdateEmployee $update): void
    {
        $data = $this->validate();

        // Empty strings are what an untouched field hands back; the
        // columns hold null.
        foreach (['job_title', 'user_id', 'ended_on', 'commission_rate', 'commission_from'] as $field) {
            $data[$field] = $data[$field] === '' ? null : $data[$field];
        }

        try {
            if ($this->employeeId === null) {
                $employee = $create->handle($data);
            } else {
                $employee = $update->handle(Employee::findOrFail($this->employeeId), $data);
            }
        } catch (EmployeeException $exception) {
            // Against the field the refusal names, so the form keeps the
            // row while the reader fixes it.
            $this->addError($exception->field, $exception->getMessage());

            return;
        }

        $this->dispatch('employees-changed');
        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->dispatch('toast', message: __($this->employeeId === null
            ? 'employees.messages.created'
            : 'employees.messages.saved', ['name' => $employee->name]), variant: 'success');

        $this->blank();
    }

    public function render(): View
    {
        return view('livewire.employees.form', [
            'departments' => $this->departmentOptions(),
            'accounts' => $this->accountOptions(),
            'editing' => $this->employeeId !== null,
            'heading' => __($this->employeeId === null ? 'employees.form.create' : 'employees.form.edit'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            // Only read while adding: an existing employee is moved from
            // a date rather than edited into another team.
            'department_id' => [
                $this->employeeId === null ? 'required' : 'nullable',
                'integer',
                Rule::exists('departments', 'id'),
            ],
            'started_on' => ['required', 'date'],
            'ended_on' => ['nullable', 'date', 'after_or_equal:started_on'],
            'salary' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'is_sales' => ['boolean'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            // Required with a rate rather than always: somebody who does
            // not sell has no date to give.
            'commission_from' => ['required_with:commission_rate', 'nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => __('employees.fields.name'),
            'job_title' => __('employees.fields.job_title'),
            'user_id' => __('employees.fields.account'),
            'department_id' => __('employees.fields.department'),
            'started_on' => __('employees.fields.started_on'),
            'ended_on' => __('employees.fields.ended_on'),
            'salary' => __('employees.fields.salary'),
            'is_sales' => __('employees.fields.is_sales'),
            'commission_rate' => __('employees.fields.commission_rate'),
            'commission_from' => __('employees.fields.commission_from'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function departmentOptions(): array
    {
        return Department::query()
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Department $department) => [$department->getKey() => $department->name])
            ->all();
    }

    /**
     * The accounts that may be tied to this employee: the ones nobody
     * else holds, plus whoever is already on this row.
     *
     * A switched-off account is still offered. Somebody who has left has
     * both — a row with a leaving date and an account that was switched
     * off (P12.1) — and taking the account out of the list would make
     * their own row unsavable.
     *
     * @return array<int, string>
     */
    private function accountOptions(): array
    {
        $taken = Employee::query()
            ->whereNotNull('user_id')
            ->when($this->employeeId !== null, fn ($query) => $query->whereKeyNot($this->employeeId))
            ->pluck('user_id')
            ->all();

        return User::query()
            ->whereNotIn('id', $taken)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user) => [$user->getKey() => $user->name])
            ->all();
    }

    private function blank(): void
    {
        $this->employeeId = null;
        $this->name = '';
        $this->job_title = '';
        $this->user_id = '';
        // The shared department, which is also what the action falls
        // back to: a select that shows the first team while it holds
        // nothing would refuse a form the reader can see is filled in.
        $this->department_id = (string) (Department::shared()?->getKey() ?? '');
        $this->started_on = now()->toDateString();
        $this->ended_on = '';
        $this->salary = '';
        $this->is_sales = false;
        $this->commission_rate = '';
        // A new hire's rate starts the day they start, which is what the
        // date field opens on — the same day the department history does.
        $this->commission_from = now()->toDateString();

        $this->resetValidation();
    }

    private function show(): void
    {
        $this->dispatch('dialog-open', name: self::DIALOG);
    }
}
