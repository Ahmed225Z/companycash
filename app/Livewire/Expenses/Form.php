<?php

namespace App\Livewire\Expenses;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Actions\UpdateExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Expenses\Services\KnownCategories;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Treasury\Models\Account;
use App\Support\ActivityLogger;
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
     * Where a receipt is kept: the private disk, named on the model.
     *
     * ExpenseAttachmentController is the only way back out, and it is
     * behind the login.
     */
    public const DISK = Expense::ATTACHMENT_DISK;

    public const DIRECTORY = Expense::ATTACHMENT_DIRECTORY;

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

    /**
     * The team the money was spent for.
     *
     * Filled in from the category the moment one is chosen, and editable
     * after that: the category knows where its spending usually belongs,
     * and only the person recording the movement knows where this one
     * did. Left empty it is not a gap — CreateExpense reads the category
     * again, which is the same answer.
     */
    public ?string $department_id = null;

    public string $title = '';

    public ?string $amount = null;

    public string $spent_at = '';

    /**
     * Where the money came out of: the safe, a bank account, the card,
     * the wallet (§3-5).
     *
     * Opened on the default account rather than empty — every expense has
     * one and the system already knows which it would choose, so the
     * field shows the answer instead of asking the question (blank()).
     */
    public ?string $account_id = null;

    /**
     * Paid straight out of capital rather than out of the company's own
     * money (§8).
     *
     * It is still a cost of the company and still counts in every total
     * here — the mark is what lets "صافي وضع الشركة" (P13.3) tell the
     * two apart, and it is off unless somebody says otherwise.
     */
    public bool $is_capital_funded = false;

    public ?string $reference = null;

    public ?string $beneficiary = null;

    /**
     * Whose salary or advance it is, asked for in those two branches
     * alone (P14.3): the reports by employee need the person, and a name
     * typed three ways is three people.
     */
    public ?string $employee_id = null;

    public ?string $notes = null;

    /**
     * Why a closed month is being changed. Asked for only when the
     * expense sits in one or is being dated into one (P12.11).
     */
    public string $reason = '';

    /** The day the expense has in the table, while one is being edited. */
    public ?string $storedDate = null;

    /** The file being uploaded right now, before anything has been saved. */
    public mixed $attachment = null;

    /** The attachment as the form has it — null once the reader removes it. */
    public ?string $attachmentPath = null;

    /** The attachment as the table has it, so a replaced file can be cleaned up. */
    public ?string $storedPath = null;

    #[On('expense-create')]
    public function create(?int $category = null, ?string $date = null): void
    {
        $this->authorize('create', Expense::class);

        $this->blank();

        $this->spent_at = $this->day($date) ?? today()->toDateString();

        if ($category !== null && ExpenseCategory::whereKey($category)->exists()) {
            $this->expense_category_id = (string) $category;
            $this->department_id = $this->departmentFor($category);
        }

        $this->show();
    }

    #[On('expense-edit')]
    public function edit(int $expense): void
    {
        $model = Expense::findOrFail($expense);

        // Row 2 of the matrix, on this movement: the manager edits any of
        // them, the office manager the last thirty days (ExpensePolicy).
        $this->authorize('update', $model);

        $this->blank();

        $this->expenseId = $model->getKey();
        $this->expense_category_id = (string) $model->expense_category_id;
        // What this expense was actually filed under, not what its
        // category would suggest today: a department somebody chose by
        // hand is not re-decided every time the drawer opens.
        $this->department_id = (string) $model->department_id;
        $this->title = (string) $model->title;
        $this->amount = $model->amount;
        $this->spent_at = $model->spent_at->toDateString();
        $this->storedDate = $this->spent_at;
        $this->account_id = (string) $model->account_id;
        $this->is_capital_funded = (bool) $model->is_capital_funded;
        $this->reference = $model->reference;
        $this->beneficiary = $model->beneficiary;
        $this->employee_id = $model->employee_id === null ? null : (string) $model->employee_id;
        $this->notes = $model->notes;
        $this->attachmentPath = $model->attachment_path;
        $this->storedPath = $model->attachment_path;

        $this->show();
    }

    public function pickCategory(int $category): void
    {
        $this->expense_category_id = (string) $category;
        $this->categoryQuery = '';

        // Choosing the category answers the department as well, which is
        // the point of keeping one on the category at all. It is the
        // field below that answers it finally, and it is still open.
        $this->department_id = $this->departmentFor($category);

        $this->resetValidation(['expense_category_id', 'department_id']);
    }

    /**
     * The person answers the beneficiary and the team as well, the way a
     * category answers its department — and both fields stay open.
     */
    public function updatedEmployeeId(): void
    {
        $employee = Employee::query()->find((int) $this->employee_id);

        if ($employee === null) {
            return;
        }

        $this->beneficiary = $employee->name;
        $this->department_id = (string) ($employee->departmentOn(Carbon::parse($this->day($this->spent_at) ?? today()))?->getKey()
            ?? $this->department_id);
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
        $this->reason = '';
        $this->storedDate = null;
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
            // The account this expense names is always offered, even if
            // it has since been switched off: a drawer that could not
            // show where the money came from would move it on save.
            'accounts' => Account::options($this->account_id === null ? null : (int) $this->account_id),
            'departments' => $this->departmentOptions(),
            'employees' => $this->namesEmployee() ? $this->employees() : [],
            'editing' => $this->expenseId !== null,
            'asksReason' => PeriodGuard::asksReason($this->storedDate, $this->spent_at),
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
            // Optional on the form and never empty in the table: left
            // alone it is read off the category by the action, which is
            // the same answer this form would have filled in.
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            // Optional: a row under "Electricity" on a date for an amount
            // already says what it is, and the table falls back to the
            // category name.
            'title' => ['nullable', 'string', 'max:200'],
            // The same rule the action enforces, in the one place where it
            // can be shown against the field that broke it.
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'spent_at' => ['required', 'date'],
            // Optional here and never empty in the table, exactly like
            // the department: left alone, the action fills in the default
            // account. Any account passes, switched off ones included —
            // see the drawer's own note.
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'is_capital_funded' => ['boolean'],
            'reference' => ['nullable', 'string', 'max:100'],
            'beneficiary' => ['nullable', 'string', 'max:150'],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:'.ActivityLogger::REASON_LIMIT],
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
        // Asked again at the door and not only when the drawer opened: a
        // form that has been sitting open is a request like any other.
        $this->expenseId === null
            ? $this->authorize('create', Expense::class)
            : $this->authorize('update', Expense::findOrFail($this->expenseId));

        $this->normalise();

        $data = $this->validate();

        // An expense left without a description has none, rather than
        // having an empty one — the table falls back to the category.
        if (($data['title'] ?? '') === '') {
            $data['title'] = null;
        }

        unset($data['attachment'], $data['reason']);

        // An advance comes off the salary of the month it was given in, or
        // the first one after it that is still open (P13.5). The month is
        // kept where it was already set: GiveAdvance may have named a
        // later one.
        if (! $this->namesEmployee()) {
            $data['employee_id'] = null;
        }

        $advance = $data['employee_id'] !== null && in_array((int) $data['expense_category_id'], KnownCategories::under(KnownCategories::ADVANCES), true);
        $kept = $this->expenseId === null ? null : Expense::query()->find($this->expenseId)?->advance_month?->toDateString();

        $data['advance_month'] = $advance ? ($kept ?? substr($data['spent_at'], 0, 7).'-01') : null;

        $data['attachment_path'] = $this->attachmentFor();

        $creating = $this->expenseId === null;

        try {
            $result = $creating
                ? $create->handle($data, $this->reason)
                : $update->handle(Expense::findOrFail($this->expenseId), $data, $this->reason);
        } catch (PeriodException $exception) {
            $this->addError($exception->needsReason ? 'reason' : 'spent_at', $exception->getMessage());
            $this->discard($data['attachment_path'], keeping: $this->storedPath);

            return false;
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
            $result->expense->status === ApprovalStatus::Draft => 'expenses.messages.waiting',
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
     * The department a category suggests, as this form holds it.
     *
     * The rule itself is the domain's (Department::forCategory) — the
     * form shows the answer the action would reach on its own, so what
     * is on screen before the save is what lands in the column.
     */
    private function departmentFor(int $category): ?string
    {
        $department = Department::forCategory($category);

        return $department === null ? null : (string) $department;
    }

    /**
     * @return array<int, string>
     */
    private function departmentOptions(): array
    {
        return Department::query()
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Department $department) => [$department->getKey() => $department->name])
            ->all();
    }

    private function namesEmployee(): bool
    {
        return $this->expense_category_id !== null && in_array(
            (int) $this->expense_category_id,
            KnownCategories::under(KnownCategories::SALARIES, KnownCategories::ADVANCES),
            true,
        );
    }

    /**
     * Everybody, the ones who left included: a last salary is paid after
     * the last day.
     *
     * @return array<int, string>
     */
    private function employees(): array
    {
        return Employee::query()
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Employee $employee) => [$employee->getKey() => $employee->name])
            ->all();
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
            // The system band is not filed into by hand: it holds what
            // another module posts (P12.4). An expense already sitting in
            // one still shows, so editing it does not lose its category.
            ->filter(fn (ExpenseCategory $category) => ! $category->is_system
                || (string) $category->getKey() === $this->expense_category_id)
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
        foreach (['reference', 'beneficiary', 'notes', 'account_id', 'amount', 'department_id', 'employee_id'] as $field) {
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

        // The one field that starts with an answer rather than empty.
        // The rule is the domain's (Account::default), so what is on
        // screen is what the action would have written anyway.
        $default = Account::default();

        $this->account_id = $default === null ? null : (string) $default->getKey();
    }

    private function show(): void
    {
        $this->dispatch('dialog-open', name: self::DIALOG);
    }
}
