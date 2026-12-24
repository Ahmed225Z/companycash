<?php

namespace Database\Factories;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Organization\Models\Department;
use App\Domain\Treasury\Models\Account;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'expense_category_id' => ExpenseCategory::factory(),
            // Read off the category the same way a saved expense gets it,
            // so a fixture cannot be in a state the form could not
            // produce. Resolved after the category above it, which the
            // factory has already turned into an id by this point.
            'department_id' => fn (array $attributes) => Department::forCategory(
                $attributes['expense_category_id'] ?? null
            ),
            'title' => null,
            'amount' => fake()->randomFloat(2, 50, 20000),
            'currency' => 'EGP',
            'spent_at' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            // The default account, the same one CreateExpense would
            // have chosen: a fixture cannot be in a state the form could
            // not produce, and the five rows arrive with the schema so
            // there is always one to find.
            'account_id' => fn () => Account::default()?->getKey(),
            'reference' => null,
            'beneficiary' => null,
            'notes' => null,
            'attachment_path' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }

    public function for_(ExpenseCategory $category): static
    {
        return $this->state(fn () => ['expense_category_id' => $category->getKey()]);
    }

    public function inDepartment(Department|int $department): static
    {
        return $this->state(fn () => [
            'department_id' => $department instanceof Department ? $department->getKey() : $department,
        ]);
    }

    public function on(DateTimeInterface|string $date): static
    {
        return $this->state(fn () => [
            'spent_at' => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date,
        ]);
    }

    public function of(float $amount): static
    {
        return $this->state(fn () => ['amount' => $amount]);
    }

    public function paidTo(string $beneficiary): static
    {
        return $this->state(fn () => ['beneficiary' => $beneficiary]);
    }
}
