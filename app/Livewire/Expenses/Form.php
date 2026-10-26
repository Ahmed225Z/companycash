<?php

namespace App\Livewire\Expenses;

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\Enums\PaymentMethod;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The drawer that records an expense or edits one.
 *
 * It writes nothing itself: CreateExpense and UpdateExpense are the only
 * way into the table, and they own the currency default, the activity
 * trail and — the reason they exist — the limit reading that comes back
 * with the saved row. A warning never stops a save, so this form never
 * asks whether to go ahead; it hands the fields over and reports.
 *
 * Two things here are not in the other forms. The category is chosen by
 * searching the tree rather than from a list of forty-one indented
 * options: the name in both languages, the code, and the names of the
 * parents above it are all searched, so "ahmed" finds "Advances / Ahmed
 * Ashraf". And a receipt can be attached — kept on the private disk and
 * read back through a route behind the login, never from a public URL.
 */
class Form extends Component
{
    use WithFileUploads;

    public const DIALOG = 'expense-form';

    /**
     * Where a receipt is kept.
     *
     * The private disk, whose root is storage/app/private: an invoice with
     * a supplier's bank details on it has no business sitting under a URL
     * anybody can guess. ExpenseAttachmentController is the only way back
     * out, and it is behind the login.
     */
    public const DISK = 'local';

    public const DIRECTORY = 'expense-attachments';

    /** Kilobytes: big enough for a photographed receipt, small enough to send from a phone. */
    public const MAX_KILOBYTES = 5120;

    /** @var list<string> */
    public const MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /**
     * How many categories the picker lists at once.
     *
     * The rest are counted rather than listed: a search matching half the
     * tree needs another word, and a list nobody scrolls to the end of is
     * no easier to read than the tree it came from.
     */
    private const MATCHES = 12;

    public ?int $expenseId = null;

    /** Held as a string: it comes back from a list of buttons. */
    public ?string $expense_category_id = null;

    public string $categoryQuery = '';

    public string $title = '';

    public ?string $amount = null;

    public string $spent_at = '';

    public ?string $payment_method = null;

    public ?string $reference = null;

    public ?string $beneficiary = null;

    public ?string $notes = null;

    /** The file being uploaded right now, before anything has been saved. */
    public mixed $attachment = null;

    /** The attachment as the form has it — null once the reader removes it. */
    public ?string $attachmentPath = null;

    /** The attachment as the table has it, so a replaced file can be cleaned up. */
    public ?string $storedPath = null;

    #[On('expense-create')]
    public function create(?int $category = null, ?string $date = null): void
    {
        $this->blank();

        $this->spent_at = $this->day($date) ?? today()->toDateString();

        if ($category !== null && ExpenseCategory::whereKey($category)->exists()) {
            $this->expense_category_id = (string) $category;
        }

        $this->show();
    }

    #[On('expense-edit')]
    public function edit(int $expense): void
    {
        $model = Expense::findOrFail($expense);

        $this->blank();

        $this->expenseId = $model->getKey();
        $this->expense_category_id = (string) $model->expense_category_id;
        $this->title = (string) $model->title;
        $this->amount = $model->amount;
        $this->spent_at = $model->spent_at->toDateString();
        $this->payment_method = $model->payment_method?->value;
        $this->reference = $model->reference;
        $this->beneficiary = $model->beneficiary;
        $this->notes = $model->notes;
        $this->attachmentPath = $model->attachment_path;
        $this->storedPath = $model->attachment_path;

        $this->show();
    }

    public function pickCategory(int $category): void
    {
        $this->expense_category_id = (string) $category;
        $this->categoryQuery = '';
        $this->resetValidation('expense_category_id');
    }

    /**
     * Hand the search back, so another category can be chosen.
     */
    public function clearCategory(): void
    {
        $this->expense_category_id = null;
    }

    /**
     * Take the attachment off this expense.
     *
     * Nothing on disk changes yet: the file is only deleted when the form
     * is saved, so a removal the reader thinks better of leaves the
     * receipt where it was.
     */
    public function removeAttachment(): void
    {
        $this->attachment = null;
        $this->attachmentPath = null;
    }

    public function save(CreateExpense $create, UpdateExpense $update): void
    {
        $this->persist($create, $update);
    }

    /**
     * Save this one and leave the form open for the next.
     *
     * What carries over is what a run of receipts has in common — the
     * category, the day, how it was paid and who it went to. The figure,
     * the description, the reference and the attachment are the expense
     * itself, so they are cleared.
     */
    public function saveAndNew(CreateExpense $create, UpdateExpense $update): void
    {
        if (! $this->persist($create, $update, keepOpen: true)) {
            return;
        }

        $this->expenseId = null;
        $this->title = '';
        $this->amount = null;
        $this->reference = null;
        $this->notes = null;
        $this->attachment = null;
        $this->attachmentPath = null;
        $this->storedPath = null;

        $this->resetValidation();
    }

    public function render(CategoryTreeService $tree): View
    {
        $categories = $tree->flat();

        return view('livewire.expenses.form', [
            'selected' => $this->selected($categories),
            'selectedPath' => $this->selectedPath($categories),
            'matches' => $this->matches($categories),
            'remaining' => max(0, $this->matching($categories)->count() - self::MATCHES),
            'methods' => PaymentMethod::options(),
            'editing' => $this->expenseId !== null,
            'heading' => __($this->expenseId === null ? 'expenses.form.create' : 'expenses.form.edit'),
            'maxMegabytes' => intdiv(self::MAX_KILOBYTES, 1024),
            'accept' => '.'.implode(',.', self::MIMES),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->whereNull('deleted_at')],
            // Optional: a row under "Electricity" on a date for an amount
            // already says what it is, and the table falls back to the
            // category name.
            'title' => ['nullable', 'string', 'max:200'],
            // The same rule the action enforces, in the one place where it
            // can be shown against the field that broke it.
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'spent_at' => ['required', 'date'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'beneficiary' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => [
                'nullable',
                'file',
                'mimes:'.implode(',', self::MIMES),
                'max:'.self::MAX_KILOBYTES,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('validation.attributes');
    }

    /**
     * Hand the fields to the action and report what came back.
     *
     * Returns false when nothing was written, so saveAndNew() does not
     * clear a form the reader still has to fix.
     */
    private function persist(CreateExpense $create, UpdateExpense $update, bool $keepOpen = false): bool
    {
        $this->normalise();

        $data = $this->validate();

        // An expense left without a description has none, rather than
        // having an empty one — the table falls back to the category.
        if (($data['title'] ?? '') === '') {
            $data['title'] = null;
        }

        unset($data['attachment']);

        $data['attachment_path'] = $this->attachmentFor();

        $creating = $this->expenseId === null;

        try {
            $result = $creating
                ? $create->handle($data)
                : $update->handle(Expense::findOrFail($this->expenseId), $data);
        } catch (ExpenseException $exception) {
            // Both of this exception's cases are fields on this form, and
            // the amount is the one a person can get wrong twice.
            $this->addError('amount', $exception->getMessage());

            // A file stored for a save that did not happen is a file
            // nothing points at.
            $this->discard($data['attachment_path'], keeping: $this->storedPath);

            return false;
        }

        $this->discard($this->storedPath, keeping: $data['attachment_path']);

        $this->storedPath = $data['attachment_path'];
        $this->attachmentPath = $data['attachment_path'];
        $this->attachment = null;

        $this->dispatch('expenses-changed', expense: $result->expense->getKey());

        $this->dispatch('toast', message: __(match (true) {
            $keepOpen => 'expenses.form.saved_and_new',
            $creating => 'expenses.messages.created',
            default => 'expenses.messages.updated',
        }), variant: 'success');

        if (! $keepOpen) {
            $this->dispatch('dialog-close', name: self::DIALOG);
        }

        return true;
    }

    /**
     * The path the expense should carry after this save.
     *
     * A new upload is stored and wins; an attachment the reader removed
     * leaves null behind; anything else keeps what is already there.
     */
    private function attachmentFor(): ?string
    {
        if ($this->attachment instanceof TemporaryUploadedFile) {
            return $this->attachment->store(self::DIRECTORY, self::DISK);
        }

        return $this->attachmentPath;
    }

    /**
     * Delete a file nothing points at any more.
     */
    private function discard(?string $path, ?string $keeping): void
    {
        if ($path === null || $path === $keeping) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
    }

    /**
     * The category this expense is filed under, while one is chosen.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     */
    private function selected(Collection $categories): ?ExpenseCategory
    {
        if ($this->expense_category_id === null) {
            return null;
        }

        return $categories->firstWhere('id', (int) $this->expense_category_id);
    }

    /**
     * @param  Collection<int, ExpenseCategory>  $categories
     */
    private function selectedPath(Collection $categories): string
    {
        $selected = $this->selected($categories);

        return $selected === null ? '' : $this->path($selected, $categories->keyBy('id'));
    }

    /**
     * The categories the search found, in tree order.
     *
     * Stopped categories are left out: they still hold what they were
     * charged, but nothing new should be filed against them. The one
     * exception is the category an expense already sits under, which
     * stays visible while that expense is being edited.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return Collection<int, ExpenseCategory>
     */
    private function matching(Collection $categories): Collection
    {
        $needle = Str::lower(trim($this->categoryQuery));
        $byId = $categories->keyBy('id');

        return $categories
            ->filter(fn (ExpenseCategory $category) => $category->is_active
                || (string) $category->getKey() === $this->expense_category_id)
            ->filter(fn (ExpenseCategory $category) => $needle === ''
                || Str::contains(Str::lower($this->haystack($category, $byId)), $needle))
            ->values();
    }

    /**
     * The matches the picker draws, each with the branch above it.
     *
     * @param  Collection<int, ExpenseCategory>  $categories
     * @return Collection<int, array{category: ExpenseCategory, path: string}>
     */
    private function matches(Collection $categories): Collection
    {
        $byId = $categories->keyBy('id');

        return $this->matching($categories)
            ->take(self::MATCHES)
            ->map(fn (ExpenseCategory $category) => [
                'category' => $category,
                'path' => $this->path($category, $byId),
            ])
            ->values();
    }

    /**
     * Everything about a category a search is allowed to match.
     *
     * Both names of the category and both names of every parent above it,
     * so the branch is searchable in either language however the page is
     * being read — "advances" has to find Ahmed Ashraf on the Arabic
     * screen too, because that is the word the code and the ledger use.
     *
     * @param  Collection<int, ExpenseCategory>  $byId
     */
    private function haystack(ExpenseCategory $category, Collection $byId): string
    {
        $ancestors = collect($category->ancestorIds())
            ->map(fn (int $ancestor) => $byId->get($ancestor))
            ->filter()
            ->flatMap(fn (ExpenseCategory $each) => [$each->name_ar, $each->name_en]);

        return implode(' ', array_filter([
            $category->name_ar,
            $category->name_en,
            $category->code,
            ...$ancestors->all(),
        ]));
    }

    /**
     * The branch above a category, as one line.
     *
     * @param  Collection<int, ExpenseCategory>  $byId
     */
    private function path(ExpenseCategory $category, Collection $byId): string
    {
        return collect($category->ancestorIds())
            ->map(fn (int $ancestor) => $byId->get($ancestor)?->name)
            ->filter()
            ->implode(' / ');
    }

    /**
     * A date that reached this form from somewhere else, or null.
     */
    private function day(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * An empty optional field is empty, not an empty string: `nullable`
     * only steps aside for null, and a reference of "" would be written
     * to the column as one.
     */
    private function normalise(): void
    {
        foreach (['reference', 'beneficiary', 'notes', 'payment_method', 'amount'] as $field) {
            if (is_string($this->{$field}) && trim($this->{$field}) === '') {
                $this->{$field} = null;
            }
        }

        $this->title = trim($this->title);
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
}
