<?php

namespace App\Livewire\Employees;

use App\Domain\Access\Enums\Ability;
use App\Domain\Organization\Actions\DeleteEmployee;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The people the company pays, a page at a time.
 *
 * A row says what the payroll will need to know: who they are, what they
 * do, the team they are on *today*, since when, the salary they are on,
 * and whether they sign in. The team is read through the loaded history
 * rather than from a column — Employee::departmentOn — so the figure
 * drawn here is the same figure a report for today would compute.
 *
 * Two of the three states P12.6 left to this phase are visible from here
 * rather than merely tolerated: an employee with no account is ordinary
 * and says so, and somebody who has left while their account is still
 * switched on is flagged, because that account can still sign in and
 * still owns its old clients (D-078).
 */
class Table extends Component
{
    use WithPagination;

    /** How many employees are read at a time. */
    public const PER_PAGE = 15;

    /** The two states worth narrowing to: still here, and gone. */
    public const STATES = ['employed', 'left'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $state = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManageUsers->value);
    }

    #[On('employees-changed')]
    public function refresh(): void
    {
        // The drawer saved; the round trip the event already costs is
        // what redraws the list.
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedState(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->dispatch('employee-create');
    }

    public function edit(int $employee): void
    {
        $this->dispatch('employee-edit', employee: $employee);
    }

    /**
     * The history of one person: where they have been, and the move that
     * sends them somewhere else.
     */
    public function history(int $employee): void
    {
        $this->dispatch('employee-history', employee: $employee);
    }

    public function remove(int $employee, DeleteEmployee $action): void
    {
        $model = Employee::findOrFail($employee);

        $name = $model->name;

        try {
            $action->handle($model);
        } catch (EmployeeException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), variant: 'danger');

            return;
        }

        $this->dispatch('toast', message: __('employees.messages.deleted', ['name' => $name]), variant: 'success');
    }

    public function render(): View
    {
        $employees = $this->employees();

        return view('livewire.employees.table', [
            'employees' => $employees,
            'states' => $this->states(),
            // The commission is a timeline and not a column (P12.8), so
            // the rates in force today arrive for the whole page in one
            // query — the same reason the department history is loaded
            // with the page rather than asked for per row.
            'commissions' => Employee::commissionRatesOn($employees->pluck('id')->all()),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function states(): array
    {
        $options = [];

        foreach (self::STATES as $state) {
            $options[$state] = __('employees.states.'.$state);
        }

        return $options;
    }

    /**
     * @return LengthAwarePaginator<int, Employee>
     */
    private function employees(): LengthAwarePaginator
    {
        return Employee::query()
            // The history comes with the page, so the team on every row
            // is read from memory rather than from a query per person.
            ->with(['account', 'assignments.department'])
            ->matching($this->search)
            ->when($this->state === 'employed', fn (Builder $query) => $query->employedOn())
            ->when($this->state === 'left', fn (Builder $query) => $query->left())
            ->ordered()
            ->paginate(self::PER_PAGE);
    }
}
