<?php

namespace Database\Factories;

use App\Domain\Expenses\Enums\PaymentMethod;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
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
            'title' => null,
            'amount' => fake()->randomFloat(2, 50, 20000),
            'currency' => 'EGP',
            'spent_at' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            'payment_method' => fake()->randomElement(PaymentMethod::cases()),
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
