<?php

namespace App\Livewire\Payroll;

use App\Domain\Access\Enums\Ability;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Actions\ApprovePayroll;
use App\Domain\Payroll\Actions\GiveAdvance;
use App\Domain\Payroll\Actions\ReopenPayroll;
use App\Domain\Payroll\Exceptions\PayrollException;
use App\Domain\Payroll\Models\PayrollLine;
use App\Domain\Payroll\Models\PayrollSheet;
use App\Domain\Payroll\Services\Advances;
use App\Domain\Payroll\Services\PayrollBuilder;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Treasury\Models\Account;
use App\Livewire\Concerns\Toasts;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «كشف مرتبات الشهر» (§9), and the advances that come off it.
 */
class Sheet extends Component
{
    use Toasts;

    public const ADVANCE_DIALOG = 'advance-form';

    public const REOPEN_DIALOG = 'payroll-reopen';

    /** What a person fills in. The rest is read, every time it opens. */
    private const TYPED = ['salary', 'bonus', 'deduction'];

    #[Url(except: '')]
    public string $month = '';

    /** @var array<int, array<string, string>> */
    public array $lines = [];

    public string $account_id = '';

    public string $reason = '';

    public string $advance_employee = '';

    public ?string $advance_amount = null;

    public string $advance_paid_on = '';

    public string $advance_month = '';

    public string $advance_account = '';

    public function mount(): void
    {
        $this->authorize(Ability::ManagePayroll->value);

        $this->account_id = (string) Account::default()?->getKey();
        $this->load();
    }

    public function updatedMonth(): void
    {
        $this->reason = '';
        $this->resetValidation();
        $this->load();
    }

    /**
     * Keep a line the moment somebody leaves the box, so a sheet left
     * half done is still there tomorrow.
     */
    public function updatedLines(mixed $value, string $key): void
    {
        $this->authorize(Ability::ManagePayroll->value);

        [$id, $field] = array_pad(explode('.', $key, 2), 2, '');

        if (! in_array($field, [...self::TYPED, 'note'], true)) {
            return;
        }

        $this->validate();

        $line = PayrollLine::query()->with('sheet')->findOrFail((int) $id);

        if ($line->sheet->isApproved()) {
            return;
        }

        $line->update([$field => $field === 'note'
            ? (trim((string) $value) ?: null)
            : Money::of($value === '' ? 0 : $value)]);
    }

    public function approve(ApprovePayroll $approve): void
    {
        $this->authorize(Ability::ManagePayroll->value);
        $this->validate();

        try {
            // Brought up to date first: an advance paid while the sheet
            // was on screen comes off it, and not off next month's.
            $approve->handle(app(PayrollBuilder::class)->open($this->month), $this->account_id, $this->reason);
        } catch (PeriodException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        } catch (PayrollException|ExpenseException $exception) {
            $this->toast($exception->getMessage(), 'danger');
            $this->load();

            return;
        }

        $this->reason = '';
        $this->load();
        $this->dispatch('expenses-changed');
        $this->toast(__('payroll.messages.approved'));
    }

    /**
     * Taking back expenses that are in the figures is the manager's.
     */
    public function reopen(ReopenPayroll $reopen): void
    {
        $this->authorize(Ability::ManageSettings->value);

        $sheet = PayrollSheet::of($this->month);

        abort_if($sheet === null, 404);

        try {
            $reopen->handle($sheet, $this->reason);
        } catch (PeriodException $exception) {
            $this->addError('reason', $exception->getMessage());

            return;
        }

        $this->reason = '';
        $this->load();
        $this->dispatch('dialog-close', name: self::REOPEN_DIALOG);
        $this->dispatch('expenses-changed');
        $this->toast(__('payroll.messages.reopened'));
    }

    public function newAdvance(): void
    {
        $this->reset(['advance_employee', 'advance_amount']);
        $this->advance_paid_on = today()->toDateString();
        $this->advance_month = today()->format('Y-m');
        $this->advance_account = (string) Account::default()?->getKey();
        $this->resetValidation();
        $this->dispatch('dialog-open', name: self::ADVANCE_DIALOG);
    }

    public function giveAdvance(GiveAdvance $give): void
    {
        $this->authorize(Ability::ManagePayroll->value);

        $this->validate([
            'advance_employee' => ['required', Rule::exists('employees', 'id')],
            'advance_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'advance_paid_on' => ['required', 'date', 'before_or_equal:today'],
            'advance_month' => ['required', 'date_format:Y-m'],
            'advance_account' => ['nullable', Rule::exists('accounts', 'id')],
        ], attributes: [
            'advance_employee' => __('payroll.columns.employee'),
            'advance_amount' => __('payroll.columns.advance'),
            'advance_paid_on' => __('payroll.advances.paid_on'),
            'advance_month' => __('payroll.advances.month'),
        ]);

        try {
            $give->handle(
                Employee::findOrFail($this->advance_employee),
                (string) $this->advance_amount,
                $this->advance_paid_on,
                $this->advance_month,
                $this->advance_account,
            );
        } catch (PayrollException|ExpenseException|PeriodException $exception) {
            $this->addError('advance_amount', $exception->getMessage());

            return;
        }

        $this->dispatch('dialog-close', name: self::ADVANCE_DIALOG);
        $this->dispatch('expenses-changed');
        $this->load();
        $this->toast(__('payroll.messages.advanced'));
    }

    public function render(): View
    {
        $sheet = PayrollSheet::of($this->month);
        $lines = $sheet?->lines()->with(['employee', 'department'])->get()->sortBy('employee.name')->values() ?? collect();
        $start = Carbon::parse($this->month.'-01');

        return view('livewire.payroll.sheet', [
            'sheet' => $sheet,
            'latest' => today()->format('Y-m'),
            'rows' => $lines,
            'totals' => collect(PayrollLine::FIGURES)
                ->mapWithKeys(fn (string $figure) => [$figure => Money::sum($lines->pluck($figure))])
                ->all() + ['net' => Money::sum($lines->map(fn (PayrollLine $line) => $line->net()))],
            'accounts' => Account::options(),
            'employees' => Employee::query()->employedOn()->ordered()->pluck('name', 'id')->all(),
            'advances' => Advances::outstanding()->with('employee')->orderBy('advance_month')->orderBy('id')->get(),
            'balances' => Advances::balances(),
            // A commission is worked out from approved income, so what is
            // still waiting is money somebody would not be paid for.
            'waiting' => IncomeEntry::query()->waiting()->collectedBetween($start, $start->copy()->endOfMonth())->count(),
            'asksReason' => PeriodGuard::asksReason($start),
            'mayReopen' => auth()->user()->allows(Ability::ManageSettings),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return array_fill_keys(
            array_map(fn (string $field) => 'lines.*.'.$field, self::TYPED),
            ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
        ) + [
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')],
            'reason' => ['nullable', 'string', 'max:'.ActivityLogger::REASON_LIMIT],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return array_combine(
            array_map(fn (string $field) => 'lines.*.'.$field, self::TYPED),
            array_map(fn (string $field) => __('payroll.columns.'.$field), self::TYPED),
        );
    }

    private function load(): void
    {
        // The address bar may say anything.
        if (preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', $this->month) !== 1 || $this->month > today()->format('Y-m')) {
            $this->month = today()->format('Y-m');
        }

        $sheet = app(PayrollBuilder::class)->open($this->month);

        if ($sheet->account_id !== null) {
            $this->account_id = (string) $sheet->account_id;
        }

        $this->lines = $sheet->lines()->get()->mapWithKeys(fn (PayrollLine $line) => [$line->getKey() => [
            'salary' => (string) $line->salary,
            'bonus' => (string) $line->bonus,
            'deduction' => (string) $line->deduction,
            'note' => (string) $line->note,
        ]])->all();
    }
}
