<?php

namespace Database\Factories;

use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    /**
     * Somebody still here, on a salary, with no account and no commission.
     *
     * No department either: a row made by the factory has no history, and
     * a test that needs one either goes through CreateEmployee or says
     * `on()` — which is what keeps "every employee has a department" a
     * promise the *action* makes rather than one the factory hides.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->name(),
            'job_title' => fake()->jobTitle(),
            'started_on' => '2026-01-01',
            'ended_on' => null,
            'salary' => fake()->numberBetween(60, 300) * 100,
            'is_sales' => false,
        ];
    }

    /**
     * With their department history started on their first day.
     */
    public function on(Department|int $department): static
    {
        return $this->afterCreating(function (Employee $employee) use ($department) {
            $employee->assignments()->create([
                'department_id' => $department instanceof Department ? $department->getKey() : $department,
                'from_date' => $employee->started_on->toDateString(),
            ]);
        });
    }

    /**
     * The account this person signs in with.
     */
    public function of(User|int $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user instanceof User ? $user->getKey() : $user,
        ]);
    }

    /**
     * A salesperson, with the commission they sell for.
     */
    public function sales(int|float|string $rate = 2.5): static
    {
        // The rate is a dated line and not a column (P12.8), so it is
        // written after the row exists — from the day this person
        // started, which is where CreateEmployee puts a first rate too.
        return $this
            ->state(fn (array $attributes) => ['is_sales' => true])
            ->afterCreating(fn (Employee $employee) => app(RecordSettingValue::class)->handle(
                Employee::COMMISSION_RATE,
                $rate,
                $employee->started_on,
                $employee,
            ));
    }

    /**
     * Somebody who has left.
     */
    public function left(Carbon|string $on = '2026-06-30'): static
    {
        return $this->state(fn (array $attributes) => [
            'ended_on' => $on instanceof Carbon ? $on->toDateString() : $on,
        ]);
    }

    public function startedOn(Carbon|string $on): static
    {
        return $this->state(fn (array $attributes) => [
            'started_on' => $on instanceof Carbon ? $on->toDateString() : $on,
        ]);
    }
}
