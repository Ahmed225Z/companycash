<?php

namespace App\Livewire\Dashboard;

use App\Domain\Expenses\DTOs\CategoryBand;
use App\Domain\Expenses\DTOs\CategoryStack;
use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\TrendSpan;
use App\Domain\Expenses\Services\AnalyticsService;
use App\Livewire\Dashboard\Concerns\ReadsPeriod;
use App\Support\Format;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Two categories or more against each other over six months (§8, 24).
 *
 * It opens on the two that took the most in those months, and the chips
 * put a category in or take it out. The last two stay: one line is not a
 * comparison, and the trend above already draws it.
 */
class Compare extends Component
{
    use ReadsPeriod;

    public const LEAST = 2;

    /** Past five the colours stop telling the lines apart. */
    public const MOST = 5;

    /** @var list<int> */
    public array $chosen = [];

    public function toggle(int $category): void
    {
        $chosen = array_column($this->picked($this->bands()), 'categoryId');

        if (in_array($category, $chosen, true)) {
            if (count($chosen) > self::LEAST) {
                $chosen = array_values(array_diff($chosen, [$category]));
            }
        } elseif (count($chosen) < self::MOST) {
            $chosen[] = $category;
        }

        $this->chosen = $chosen;
    }

    #[On('expenses-changed')]
    #[On('categories-changed')]
    public function reread(): void
    {
        //
    }

    public function render(): View
    {
        $stack = $this->bands();
        $picked = $this->picked($stack);

        return view('livewire.dashboard.compare', [
            'window' => $this->window(),
            'options' => array_map(
                fn (CategoryBand $band) => ['id' => $band->categoryId, 'name' => $band->name],
                $stack->bands,
            ),
            'picked' => array_column($picked, 'categoryId'),
            'full' => count($picked) >= self::MOST,
            'categories' => $stack->labels,
            'series' => array_map(fn (CategoryBand $band) => [
                'name' => $band->name,
                'data' => array_map(fn (string $value) => (float) $value, $band->series->values()),
            ], $picked),
            'formatted' => array_map(fn (CategoryBand $band) => array_map(
                fn (string $value) => Format::money($value),
                $band->series->values(),
            ), $picked),
            'rows' => array_map(fn (CategoryBand $band) => [
                'name' => $band->name,
                'total' => Format::money($band->series->total),
            ], $picked),
        ]);
    }

    /**
     * Every top-level category that spent anything in the window, biggest
     * first: the stack's own reading with no tail gathered, so choosing a
     * line costs nothing the page has not asked already.
     */
    private function bands(): CategoryStack
    {
        return app(AnalyticsService::class)->categories()->stack($this->window(), limit: PHP_INT_MAX);
    }

    /**
     * The categories being compared. The ids come back from the browser,
     * so they are matched against the list on offer rather than trusted.
     *
     * @return list<CategoryBand>
     */
    private function picked(CategoryStack $stack): array
    {
        $picked = array_values(array_filter(
            $stack->bands,
            fn (CategoryBand $band) => in_array($band->categoryId, $this->chosen, true),
        ));

        return count($picked) >= self::LEAST
            ? array_slice($picked, 0, self::MOST)
            : array_slice($stack->bands, 0, self::LEAST);
    }

    private function window(): DateRange
    {
        return TrendSpan::Months6->window($this->range());
    }
}
