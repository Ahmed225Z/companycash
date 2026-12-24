<?php

namespace App\Livewire\Employees;

use App\Domain\Access\Enums\Ability;
use App\Domain\Organization\Actions\CancelEmployeeMove;
use App\Domain\Organization\Actions\MoveEmployee;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Organization\Models\EmployeeDepartment;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Where one person has worked, and the move that sends them somewhere
 * else.
 *
 * This drawer is the acceptance criterion of P12.7 with a door on it:
 * every line is a team and the day it started, nothing already written is
 * touched by a new move, and that is what keeps last March reading as
 * March. Which is also why the move asks for a date rather than taking
 * today: somebody is moved on the first of the month more often than on
 * the day the paperwork is done.
 *
 * A line can be taken back out, for the move that was typed by mistake —
 * except the first, which is the day they started and the reason no month
 * of theirs is ever without a department (CancelEmployeeMove).
 */
class Departments extends Component
{
    public const DIALOG = 'employee-departments';

    public ?int $employeeId = null;

    public string $department_id = '';

    public string $from_date = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageUsers->value);
    }

    #[On('employee-history')]
    public function open(int $employee): void
    {
        $model = Employee::findOrFail($employee);

        $this->employeeId = $model->getKey();
        $this->department_id = '';
        // The first of this month: where a transfer is nearly always
        // dated, and a date the reader changes rather than types.
        $this->from_date = now()->startOfMonth()->toDateString();

        $this->resetValidation();

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function move(MoveEmployee $action): void
    {
        $employee = Employee::findOrFail($this->employeeId);

        $data = $this->validate();

        try {
            $action->handle($employee, (int) $data['department_id'], $data['from_date']);
        } catch (EmployeeException $exception) {
            $this->addError($exception->field, $exception->getMessage());

            return;
        }

        $this->department_id = '';

        $this->dispatch('employees-changed');
        $this->dispatch('toast', message: __('employees.messages.moved', [
            'name' => $employee->name,
        ]), variant: 'success');
    }

    public function cancel(int $move, CancelEmployeeMove $action): void
    {
        $employee = Employee::findOrFail($this->employeeId);
        $line = $employee->assignments()->whereKey($move)->firstOrFail();

        try {
            $action->handle($employee, $line);
        } catch (EmployeeException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('employees-changed');
        $this->dispatch('toast', message: __('employees.messages.move_cancelled'), variant: 'success');
    }

    public function render(): View
    {
        $employee = $this->employeeId === null ? null : Employee::find($this->employeeId);
        $history = $this->history($employee);

        return view('livewire.employees.departments', [
            'employee' => $employee,
            'history' => $history,
            // The day they started, which is the one line that stays.
            'firstMove' => $history->last()?->getKey(),
            'departments' => Department::query()
                ->ordered()
                ->get()
                ->mapWithKeys(fn (Department $department) => [$department->getKey() => $department->name])
                ->all(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'from_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'department_id' => __('employees.fields.department'),
            'from_date' => __('employees.fields.from_date'),
        ];
    }

    /**
     * The history as the drawer lists it: newest move first, so the team
     * they are on now is the line at the top.
     *
     * @return Collection<int, EmployeeDepartment>
     */
    private function history(?Employee $employee): Collection
    {
        if ($employee === null) {
            return new Collection;
        }

        return $employee->assignments()->with('department')->get();
    }
}
