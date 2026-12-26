<?php

namespace App\Livewire\Limits;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\Actions\SaveLimitOverride;
use App\Domain\Expenses\Exceptions\LimitException;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Exports\CategoryNames;
use App\Livewire\Concerns\Toasts;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * The exceptional limits, under the list of what went over.
 *
 * Read by everybody the page is open to, because an override explains why
 * a category is not on the list above. Written by the manager alone: a
 * limit is a setting of the company (§4).
 */
class Overrides extends Component
{
    use Toasts;

    public const DIALOG = 'limit-override-form';

    public ?int $overrideId = null;

    public string $expense_category_id = '';

    public string $period_start = '';

    public string $period_end = '';

    public ?string $min_limit = null;

    public ?string $max_limit = null;

    public string $reason = '';

    public function create(): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $override): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $model = CategoryLimitOverride::findOrFail($override);

        $this->blank();
        $this->overrideId = $model->getKey();
        $this->expense_category_id = (string) $model->expense_category_id;
        $this->period_start = $model->period_start->toDateString();
        $this->period_end = $model->period_end->toDateString();
        $this->min_limit = $model->min_limit;
        $this->max_limit = $model->max_limit;
        $this->reason = (string) $model->reason;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(SaveLimitOverride $action): void
    {
        $this->authorize(Ability::ManageSettings->value);

        try {
            $action->handle(
                $this->validate(),
                $this->overrideId === null ? null : CategoryLimitOverride::findOrFail($this->overrideId),
            );
        } catch (LimitException $exception) {
            $this->addError('period_start', $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__('limits.override.saved'));
        // The list above is measured against the figure that just moved.
        $this->dispatch('categories-changed');
        $this->blank();
    }

    public function remove(int $override, SaveLimitOverride $action): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $action->delete(CategoryLimitOverride::findOrFail($override));

        $this->toast(__('limits.override.deleted'));
        $this->dispatch('categories-changed');
    }

    public function render(): View
    {
        $names = CategoryNames::read(app(CategoryTreeService::class));
        $manages = auth()->user()?->allows(Ability::ManageSettings) ?? false;

        return view('livewire.limits.overrides', [
            'manages' => $manages,
            'rows' => CategoryLimitOverride::query()
                ->whereHas('category')
                ->orderByDesc('period_start')
                ->get()
                ->map(fn (CategoryLimitOverride $override) => [
                    'model' => $override,
                    'name' => $names->path($override->expense_category_id),
                    'active' => today()->betweenIncluded($override->period_start, $override->period_end),
                ])
                ->all(),
            'categories' => $manages ? $this->categories($names) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $figure = ['nullable', 'numeric', 'gte:0', 'max:9999999999999.99'];

        return [
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->whereNull('deleted_at')],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'min_limit' => $figure,
            'max_limit' => ['required_without:min_limit', ...$figure],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'expense_category_id' => __('expenses.fields.category'),
            'period_start' => __('limits.override.from'),
            'period_end' => __('limits.override.to'),
            'min_limit' => __('limits.fields.min'),
            'max_limit' => __('limits.fields.max'),
            'reason' => __('limits.override.reason'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function categories(CategoryNames $names): array
    {
        return ExpenseCategory::query()
            ->pluck('id')
            ->mapWithKeys(fn (int $id) => [$id => $names->path($id)])
            ->sort()
            ->all();
    }

    private function blank(): void
    {
        $this->reset(['overrideId', 'expense_category_id', 'min_limit', 'max_limit', 'reason']);
        $this->period_start = today()->startOfMonth()->toDateString();
        $this->period_end = today()->endOfMonth()->toDateString();
        $this->resetValidation();
    }
}
