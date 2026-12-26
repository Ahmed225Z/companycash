<?php

namespace App\Livewire\Recurring;

use App\Domain\Access\Enums\Ability;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Expenses\Services\CategoryTreeService;
use App\Domain\Organization\Models\Department;
use App\Domain\Recurring\Actions\RunRecurring;
use App\Domain\Recurring\Actions\SaveTemplate;
use App\Domain\Recurring\Enums\Frequency;
use App\Domain\Recurring\Enums\RecurringKind;
use App\Domain\Recurring\Models\RecurringTemplate;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Exports\CategoryNames;
use App\Livewire\Concerns\Toasts;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * What comes round by itself: the company's bills and the clients'
 * packages (§3-8, §7).
 */
class Templates extends Component
{
    use Toasts;

    public const DIALOG = 'recurring-form';

    public ?int $templateId = null;

    public string $kind = '';

    public string $frequency = '';

    public string $title = '';

    public ?string $amount = null;

    public string $currency = '';

    public string $expense_category_id = '';

    public string $department_id = '';

    public string $account_id = '';

    public string $beneficiary = '';

    public string $client_id = '';

    public string $service_id = '';

    public string $next_on = '';

    public string $ends_on = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize(Ability::RecordEntry->value);
    }

    public function create(): void
    {
        $this->blank();
        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function edit(int $template): void
    {
        $model = RecurringTemplate::findOrFail($template);

        $this->blank();
        $this->templateId = $model->getKey();
        $this->kind = $model->kind->value;
        $this->frequency = $model->frequency->value;

        foreach (['title', 'amount', 'currency', 'expense_category_id', 'department_id', 'account_id', 'beneficiary', 'client_id', 'service_id'] as $field) {
            $this->{$field} = (string) $model->{$field};
        }

        $this->next_on = $model->next_on->toDateString();
        $this->ends_on = (string) $model->ends_on?->toDateString();
        $this->is_active = $model->is_active;

        $this->dispatch('dialog-open', name: self::DIALOG);
    }

    public function save(SaveTemplate $save, RunRecurring $run): void
    {
        $this->authorize(Ability::RecordEntry->value);

        $save->handle(
            $this->validate(),
            $this->templateId === null ? null : RecurringTemplate::findOrFail($this->templateId),
        );

        // One that is due today is raised now rather than tomorrow at six.
        $raised = $run->handle();

        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->toast(__('recurring.messages.saved'));

        foreach ($raised['failed'] as $title => $reason) {
            $this->toast($title.' — '.$reason, 'danger');
        }

        $this->blank();
    }

    public function remove(int $template, SaveTemplate $action): void
    {
        $this->authorize(Ability::RecordEntry->value);

        $action->delete(RecurringTemplate::findOrFail($template));

        $this->toast(__('recurring.messages.deleted'));
    }

    public function render(): View
    {
        return view('livewire.recurring.templates', [
            'templates' => RecurringTemplate::query()
                ->with(['category', 'client', 'service'])
                ->orderByDesc('is_active')
                ->orderBy('next_on')
                ->get(),
            'kinds' => RecurringKind::options(),
            'frequencies' => Frequency::options(),
            'forClient' => $this->kind === RecurringKind::Receivable->value,
            'categories' => $this->categories(),
            'departments' => Department::query()->ordered()->get()->mapWithKeys(fn (Department $one) => [$one->getKey() => $one->name])->all(),
            'accounts' => Account::options($this->account_id === '' ? null : (int) $this->account_id),
            'clients' => Client::query()->real()->ordered()->pluck('name', 'id')->all(),
            'services' => Service::options($this->service_id === '' ? null : (int) $this->service_id),
            // An expense is kept in pounds; a package may be in dollars.
            'currencies' => Format::currencyOptions(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $expense = Rule::requiredIf(fn () => $this->kind === RecurringKind::Expense->value);
        $client = Rule::requiredIf(fn () => $this->kind === RecurringKind::Receivable->value);

        return [
            'kind' => ['required', Rule::enum(RecurringKind::class)],
            'frequency' => ['required', Rule::enum(Frequency::class)],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'currency' => ['required', Rule::in(array_keys(Format::currencyOptions()))],
            'expense_category_id' => [$expense, 'nullable', Rule::exists('expense_categories', 'id')],
            'department_id' => ['nullable', Rule::exists('departments', 'id')],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')],
            'beneficiary' => ['nullable', 'string', 'max:150'],
            'client_id' => [$client, 'nullable', Rule::exists('clients', 'id')],
            'service_id' => ['nullable', Rule::exists('services', 'id')],
            'next_on' => ['required', 'date', 'after:'.today()->subYear()->toDateString()],
            'ends_on' => ['nullable', 'date', 'after_or_equal:next_on'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'title' => __('income.fields.description'),
            'amount' => __('receivables.fields.amount'),
            'expense_category_id' => __('expenses.fields.category'),
            'client_id' => __('income.fields.client'),
            'next_on' => __('recurring.fields.next_on'),
            'ends_on' => __('recurring.fields.ends_on'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function categories(): array
    {
        $names = CategoryNames::read(app(CategoryTreeService::class));

        return ExpenseCategory::query()
            ->where('is_system', false)
            ->get()
            ->mapWithKeys(fn (ExpenseCategory $category) => [$category->getKey() => $names->path($category->getKey())])
            ->sort()
            ->all();
    }

    private function blank(): void
    {
        $this->reset([
            'templateId', 'title', 'amount', 'expense_category_id', 'department_id', 'account_id',
            'beneficiary', 'client_id', 'service_id', 'ends_on', 'is_active',
        ]);
        $this->kind = RecurringKind::Expense->value;
        $this->frequency = Frequency::Monthly->value;
        $this->currency = ExchangeRate::base();
        $this->next_on = today()->toDateString();
        $this->resetValidation();
    }
}
