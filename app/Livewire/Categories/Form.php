<?php

namespace App\Livewire\Categories;

use App\Domain\Expenses\Actions\CreateCategory;
use App\Domain\Expenses\Actions\MoveCategory;
use App\Domain\Expenses\Actions\UpdateCategory;
use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Exceptions\TreeException;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Support\Icon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The drawer that adds a category or edits one.
 *
 * It writes nothing itself. CreateCategory, UpdateCategory and
 * MoveCategory are the only way into the table — they own the slug, the
 * depth and path columns, and the activity trail — so this component's
 * job is to collect the fields, check them, and hand them over.
 *
 * Placement is the one field that can fail for a reason a form cannot see
 * on its own: a parent that sits inside the category's own branch, or one
 * that would push the branch past the third level. CategoryTreeService
 * already refuses both, with a sentence written for a reader, so the
 * refusal is caught and shown against the parent field rather than
 * reaching anybody as an error page.
 */
class Form extends Component
{
    public const DIALOG = 'category-form';

    public ?int $categoryId = null;

    /**
     * Held as a string because that is what a <select> hands back, empty
     * option and all; normalise() turns that empty option into null.
     */
    public ?string $parent_id = null;

    public string $name_ar = '';

    public string $name_en = '';

    public string $type = 'variable';

    public ?string $code = null;

    public ?string $description = null;

    public ?string $icon = null;

    public ?string $color = null;

    public ?string $min_limit = null;

    public ?string $max_limit = null;

    public string $limit_period = 'monthly';

    public bool $limit_includes_children = true;

    public bool $is_active = true;

    #[On('category-create')]
    public function create(?int $parent = null): void
    {
        $this->blank();

        $model = $parent === null ? null : ExpenseCategory::find($parent);

        if ($model !== null) {
            $this->parent_id = (string) $model->getKey();

            // A person filed under Advances is an advance, and a line under
            // Utilities is whatever Utilities is. The parent's kind is the
            // likeliest answer, offered rather than imposed.
            $this->type = $model->type->value;
        }

        $this->show();
    }

    #[On('category-edit')]
    public function edit(int $category): void
    {
        $model = ExpenseCategory::findOrFail($category);

        $this->blank();

        $this->categoryId = $model->getKey();
        $this->parent_id = $model->parent_id === null ? null : (string) $model->parent_id;
        $this->name_ar = $model->name_ar;
        $this->name_en = $model->name_en;
        $this->type = $model->type->value;
        $this->code = $model->code;
        $this->description = $model->description;
        $this->icon = $model->icon;
        $this->color = $model->color;
        $this->min_limit = $model->min_limit;
        $this->max_limit = $model->max_limit;
        $this->limit_period = $model->limit_period->value;
        $this->limit_includes_children = $model->limit_includes_children;
        $this->is_active = $model->is_active;

        $this->show();
    }

    public function save(
        CreateCategory $create,
        UpdateCategory $update,
        MoveCategory $move,
    ): void {
        $this->normalise();

        $data = $this->validate();

        // The English name is what an English reader sees, and for a person
        // filed under "Advances" the Arabic spelling is the name. Left
        // empty it carries the Arabic over, which is what the model's own
        // fallback would show anyway.
        $data['name_en'] = $data['name_en'] !== '' ? $data['name_en'] : $data['name_ar'];

        $parent = $this->parent_id === null ? null : ExpenseCategory::find($this->parent_id);

        try {
            $category = DB::transaction(function () use ($data, $parent, $create, $update, $move) {
                if ($this->categoryId === null) {
                    return $create->handle($data, $parent);
                }

                $category = ExpenseCategory::findOrFail($this->categoryId);

                if ($category->parent_id !== $parent?->getKey()) {
                    $move->handle($category, $parent);
                }

                return $update->handle($category, $data);
            });
        } catch (TreeException $exception) {
            // The tree's own words, against the field that caused it.
            $this->addError('parent_id', $exception->getMessage());

            return;
        }

        $this->dispatch('categories-changed', category: $category->getKey());

        $this->toast(__(
            $this->categoryId === null ? 'categories.messages.created' : 'categories.messages.updated',
            ['name' => $category->name],
        ));

        $this->dispatch('dialog-close', name: self::DIALOG);
    }

    public function render(CategoryTreeService $tree): View
    {
        return view('livewire.categories.form', [
            'parents' => $this->parentOptions($tree),
            'types' => ExpenseType::options(),
            'periods' => LimitPeriod::options(),
            'icons' => Icon::available(),
            'editing' => $this->categoryId !== null,
            'heading' => $this->heading(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'name_ar' => ['required', 'string', 'max:150'],
            // Optional on the way in, never empty in the table: see save().
            'name_en' => ['nullable', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')],
            'type' => ['required', Rule::enum(ExpenseType::class)],
            // The unique index covers deleted rows too, so this check must.
            'code' => ['nullable', 'string', 'max:30', Rule::unique('expense_categories', 'code')->ignore($this->categoryId)],
            'description' => ['nullable', 'string', 'max:2000'],
            'icon' => ['nullable', Rule::in(Icon::available())],
            'color' => ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/'],
            'min_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'max_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'limit_period' => ['required', Rule::enum(LimitPeriod::class)],
            'limit_includes_children' => ['boolean'],
            'is_active' => ['boolean'],
        ];

        // A ceiling below the floor is a pair of limits nothing can satisfy.
        if (filled($this->min_limit)) {
            $rules['max_limit'][] = 'gte:min_limit';
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        // The same nouns the rest of the system uses for these fields.
        return __('validation.attributes');
    }

    private function heading(): string
    {
        if ($this->categoryId !== null) {
            return __('categories.form.edit', ['name' => $this->name_ar]);
        }

        $parent = $this->parent_id === null ? null : ExpenseCategory::find($this->parent_id);

        return $parent === null
            ? __('categories.form.create')
            : __('categories.form.create_child', ['parent' => $parent->name]);
    }

    /**
     * Every category this one could sit under.
     *
     * A category cannot go inside itself or inside its own branch, and
     * nothing can hang off the third level — so those are not offered at
     * all rather than offered and then refused.
     *
     * @return array<int, string>
     */
    private function parentOptions(CategoryTreeService $tree): array
    {
        $category = $this->categoryId === null ? null : ExpenseCategory::find($this->categoryId);

        $height = 0;

        if ($category !== null) {
            $deepest = $category->descendants()->max('depth');
            $height = $deepest === null ? 0 : (int) $deepest - $category->depth;
        }

        return $tree->flat()
            ->reject(function (ExpenseCategory $option) use ($category, $height): bool {
                if ($option->depth + 1 + $height > ExpenseCategory::MAX_DEPTH) {
                    return true;
                }

                return $category !== null
                    && ($option->is($category) || str_starts_with($option->path.'/', $category->branch_path.'/'));
            })
            ->mapWithKeys(fn (ExpenseCategory $option) => [
                $option->getKey() => str_repeat('— ', $option->depth).$option->name,
            ])
            ->all();
    }

    /**
     * A field a browser left empty is empty, not an empty string.
     *
     * `nullable` only steps aside for null, so "" would reach `numeric`
     * and fail on a limit nobody set — and an empty code would be written
     * to a unique column that already holds one.
     */
    private function normalise(): void
    {
        foreach (['parent_id', 'code', 'description', 'icon', 'color', 'min_limit', 'max_limit'] as $field) {
            if (is_string($this->{$field}) && trim($this->{$field}) === '') {
                $this->{$field} = null;
            }
        }

        $this->name_ar = trim($this->name_ar);
        $this->name_en = trim($this->name_en);
    }

    private function blank(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    private function show(): void
    {
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    private function toast(string $message, string $variant = 'success'): void
    {
        $this->dispatch('toast', message: $message, variant: $variant);
    }
}
