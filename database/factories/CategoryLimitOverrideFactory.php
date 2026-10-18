<?php

namespace Database\Factories;

use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\ExpenseCategory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CategoryLimitOverride>
 */
class CategoryLimitOverrideFactory extends Factory
{
    protected $model = CategoryLimitOverride::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'expense_category_id' => ExpenseCategory::factory(),
            'period_start' => today()->startOfMonth()->toDateString(),
            'period_end' => today()->endOfMonth()->toDateString(),
            'min_limit' => null,
            'max_limit' => null,
            'reason' => null,
        ];
    }

    public function for_(ExpenseCategory $category): static
    {
        return $this->state(fn () => ['expense_category_id' => $category->getKey()]);
    }

    public function covering(DateTimeInterface|string $start, DateTimeInterface|string $end): static
    {
        return $this->state(fn () => [
            'period_start' => $start instanceof DateTimeInterface ? $start->format('Y-m-d') : $start,
            'period_end' => $end instanceof DateTimeInterface ? $end->format('Y-m-d') : $end,
        ]);
    }

    public function withLimits(?float $min, ?float $max): static
    {
        return $this->state(fn () => ['min_limit' => $min, 'max_limit' => $max]);
    }
}
