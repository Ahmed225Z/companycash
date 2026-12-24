<?php

namespace App\Livewire\Categories;

use App\Domain\Expenses\Actions\DeleteCategory;
use App\Domain\Expenses\Enums\CategoryDeletionStrategy;
use App\Domain\Expenses\Exceptions\CategoryException;
use App\Domain\Expenses\Models\ExpenseCategory;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The question asked before a category is deleted.
 *
 * Deleting a parent is two decisions, not one, and the second is the one
 * people get wrong: do the sub-categories move up to take its place, or
 * go with it? So the dialog asks, and before it asks it reads the impact
 * — how many categories, how much spending — because a count arrived at
 * afterwards is no use to anybody.
 *
 * Nothing is erased either way. The delete is soft, the expenses stay
 * where they are, and the trash screen in P6.7 brings the branch back.
 */
class DeleteDialog extends Component
{
    public const DIALOG = 'category-delete';

    public ?int $categoryId = null;

    public string $strategy = CategoryDeletionStrategy::PromoteChildren->value;

    #[On('category-delete')]
    public function confirm(int $category): void
    {
        $model = ExpenseCategory::findOrFail($category);

        // Same reading as the form: the screen does not offer this on a
        // system category, and a stale page is told why rather than being
        // shown a confirmation it cannot go through with.
        if ($model->is_system) {
            $this->dispatch('toast', message: CategoryException::systemCategory($model)->getMessage(), variant: 'warning');

            return;
        }

        $this->categoryId = $model->getKey();
        $this->strategy = CategoryDeletionStrategy::PromoteChildren->value;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function delete(DeleteCategory $action): void
    {
        $category = ExpenseCategory::findOrFail($this->categoryId);
        $name = $category->name;

        $action->handle($category, CategoryDeletionStrategy::from($this->strategy));

        $this->categoryId = null;

        $this->dispatch('categories-changed');
        $this->dispatch('toast', message: __('categories.messages.deleted', ['name' => $name]));
        $this->dispatch('dialog-close', name: self::DIALOG);
    }

    public function render(DeleteCategory $action): View
    {
        $category = $this->categoryId === null ? null : ExpenseCategory::find($this->categoryId);

        return view('livewire.categories.delete-dialog', [
            'category' => $category,
            'impact' => $category === null ? null : $action->impact($category),
            'strategies' => collect(CategoryDeletionStrategy::cases())
                ->mapWithKeys(fn (CategoryDeletionStrategy $case) => [$case->value => $case->label()])
                ->all(),
        ]);
    }
}
