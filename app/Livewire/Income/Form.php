<?php

namespace App\Livewire\Income;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Approvals\Services\Approval;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Actions\UpdateIncome;
use App\Domain\Income\DTOs\NetFigures;
use App\Domain\Income\Exceptions\IncomeException;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Income\Services\NetCalculator;
use App\Domain\Organization\Models\Employee;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\ActivityLogger;
use App\Support\Format;
use App\Support\Money;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The drawer that records a collection, or edits one (§6, P12.10).
 *
 * It writes nothing itself and works nothing out itself. RecordIncome and
 * UpdateIncome are the only way into the two tables, and the summary box
 * at the bottom of the drawer is RecordIncome::settle — the same call the
 * save makes, on the same fields — so the net somebody reads before
 * pressing save is the net that lands on the row, to the piastre. A box
 * worked out here in its own arithmetic would be a second engine, and the
 * day the two disagreed nobody could say which one the company had filed.
 *
 * Three things are suggested and never decided:
 *
 *  - The rate. A currency other than the base one opens on the last rate
 *    recorded on or before the day collected (ExchangeRate::latestFor),
 *    and the person types the day's own over it. The action refuses a
 *    movement with no rate rather than guessing one (principle 6), so the
 *    suggestion lives here and only here.
 *  - The salesperson, from the client (§6: "default = the client's
 *    salesperson").
 *  - The currency, from the client's own default where it has one.
 *
 * A cost line opens in the movement's currency, at its rate, out of the
 * account the money came into — the usual case, where the dollars spent
 * on the client's advertising are the dollars they paid in.
 */
class Form extends Component
{
    use WithFileUploads;

    public const DIALOG = 'income-form';

    public const DISK = IncomeEntry::ATTACHMENT_DISK;

    public const DIRECTORY = IncomeEntry::ATTACHMENT_DIRECTORY;

    /** The same limits as an expense's receipt (P6). */
    public const MAX_KILOBYTES = 5120;

    /** @var list<string> */
    public const MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    public ?int $entryId = null;

    public string $collected_at = '';

    public string $client_id = '';

    public string $service_id = '';

    public string $description = '';

    public ?string $amount = null;

    public string $currency = '';

    public ?string $fx_rate = null;

    public string $account_id = '';

    public string $sales_employee_id = '';

    public bool $is_tax_invoice = false;

    /** The receivable this money pays, where it pays one (§7). */
    public string $receivable_id = '';

    /** Why a closed month is being changed, where one is (P12.11). */
    public string $reason = '';

    /** The day the movement has in the table, while one is being edited. */
    public ?string $storedDate = null;

    /**
     * The direct cost lines, in the order they are shown and stored.
     *
     * @var list<array{cost_type_id: string, amount: ?string, currency: string, fx_rate: ?string, account_id: string, vendor: string, note: string}>
     */
    public array $costs = [];

    /** The file being uploaded right now, before anything has been saved. */
    public mixed $attachment = null;

    /** The attachment as the form has it — null once the reader removes it. */
    public ?string $attachmentPath = null;

    /** The attachment as the table has it, so a replaced file can be cleaned up. */
    public ?string $storedPath = null;

    public function mount(): void
    {
        $this->authorize('viewAny', IncomeEntry::class);
    }

    #[On('income-create')]
    public function create(): void
    {
        $this->authorize('create', IncomeEntry::class);

        $this->blank();
        $this->show();
    }

    /**
     * «تحصيل» on a receivable: a new collection with what the receivable
     * already says filled in (P13.7).
     */
    #[On('income-collect')]
    public function collect(int $receivable): void
    {
        $this->authorize('create', IncomeEntry::class);

        $owed = Receivable::with('client')->findOrFail($receivable);

        $this->blank();
        $this->client_id = (string) $owed->client_id;
        $this->sales_employee_id = (string) Employee::forSalesUser($owed->client?->sales_user_id)?->getKey();
        $this->service_id = (string) $owed->service_id;
        $this->description = $owed->description;
        $this->receivable_id = (string) $owed->getKey();
        $this->currency = $owed->currency;

        // The balance is kept in pounds, so what is left can be offered
        // only where the debt is in pounds or untouched.
        $this->amount = match (true) {
            $this->isBase($owed->currency) => $owed->remaining(),
            Money::isZero($owed->paid_egp) => (string) $owed->amount,
            default => null,
        };

        $this->suggestRate();
        $this->show();
    }

    #[On('income-edit')]
    public function edit(int $entry): void
    {
        $model = IncomeEntry::with('costs')->findOrFail($entry);

        $this->authorize('update', $model);

        $this->blank();

        $this->entryId = $model->getKey();
        $this->collected_at = $model->collected_at->toDateString();
        $this->storedDate = $this->collected_at;
        $this->client_id = (string) $model->client_id;
        $this->service_id = (string) $model->service_id;
        $this->description = (string) $model->description;
        $this->amount = (string) $model->amount;
        $this->currency = $model->currency;
        $this->fx_rate = $this->isBase($model->currency) ? null : (string) $model->fx_rate;
        $this->account_id = (string) $model->account_id;
        $this->sales_employee_id = (string) $model->sales_employee_id;
        $this->is_tax_invoice = $model->is_tax_invoice;
        $this->receivable_id = (string) $model->receivable_id;
        $this->attachmentPath = $model->attachment_path;
        $this->storedPath = $model->attachment_path;

        $this->costs = $model->costs->map(fn ($line) => [
            'cost_type_id' => (string) $line->cost_type_id,
            'amount' => (string) $line->amount,
            'currency' => $line->currency,
            'fx_rate' => $this->isBase($line->currency) ? null : (string) $line->fx_rate,
            'account_id' => (string) $line->account_id,
            'vendor' => (string) $line->vendor,
            'note' => (string) $line->note,
        ])->values()->all();

        $this->show();
    }

    /**
     * A client chosen: their salesperson, and their currency while
     * nothing has been typed in another.
     */
    public function updatedClientId(): void
    {
        // A receivable belongs to one client and does not follow another.
        $this->receivable_id = '';

        $client = Client::find($this->client_id);

        if ($client === null) {
            return;
        }

        $this->sales_employee_id = (string) Employee::forSalesUser($client->sales_user_id)?->getKey();

        if ($this->entryId === null && filled($client->default_currency) && blank($this->amount)) {
            $this->currency = $client->default_currency;
            $this->fx_rate = null;
            $this->suggestRate();
        }
    }

    public function updatedCurrency(): void
    {
        $this->fx_rate = null;
        $this->suggestRate();
    }

    public function updatedCollectedAt(): void
    {
        $this->suggestRate();
    }

    /**
     * A service chosen: a cost line whose kind the new service does not
     * offer is emptied rather than kept, so it is chosen again instead of
     * being refused at the save.
     */
    public function updatedServiceId(): void
    {
        $offered = array_map('strval', array_keys($this->costTypes(keepChosen: false)));

        foreach ($this->costs as $index => $line) {
            if ($line['cost_type_id'] !== '' && ! in_array($line['cost_type_id'], $offered, true)) {
                $this->costs[$index]['cost_type_id'] = '';
            }
        }
    }

    /**
     * A line's currency changed: its rate is suggested again, from the
     * movement's own where the two currencies are the same.
     */
    public function updatedCosts(mixed $value, string $key): void
    {
        [$index, $field] = array_pad(explode('.', $key, 2), 2, null);

        if ($field !== 'currency' || ! isset($this->costs[(int) $index])) {
            return;
        }

        $this->costs[(int) $index]['fx_rate'] = $this->rateFor((string) $value);
    }

    public function addCost(): void
    {
        $this->costs[] = [
            'cost_type_id' => '',
            'amount' => null,
            'currency' => $this->currency,
            'fx_rate' => $this->isBase($this->currency) ? null : $this->fx_rate,
            'account_id' => $this->account_id,
            'vendor' => '',
            'note' => '',
        ];
    }

    public function removeCost(int $index): void
    {
        unset($this->costs[$index]);

        $this->costs = array_values($this->costs);
        $this->resetValidation();
    }

    public function removeAttachment(): void
    {
        $this->attachment = null;
        $this->attachmentPath = null;
    }

    public function save(RecordIncome $record, UpdateIncome $update): void
    {
        $creating = $this->entryId === null;

        $creating
            ? $this->authorize('create', IncomeEntry::class)
            : $this->authorize('update', IncomeEntry::findOrFail($this->entryId));

        $this->validate();

        [$attributes, $costs] = $this->payload();

        $attributes['attachment_path'] = $this->attachmentFor();

        try {
            $entry = $creating
                ? $record->handle($attributes, $costs, $this->reason)
                : $update->handle(IncomeEntry::findOrFail($this->entryId), $attributes, $costs, $this->reason);
        } catch (PeriodException $exception) {
            $this->addError($exception->needsReason ? 'reason' : 'collected_at', $exception->getMessage());
            $this->discard($attributes['attachment_path'], keeping: $this->storedPath);

            return;
        } catch (IncomeException $exception) {
            $this->addError('summary', $exception->getMessage());

            // A file stored for a save that did not happen is a file
            // nothing points at.
            $this->discard($attributes['attachment_path'], keeping: $this->storedPath);

            return;
        }

        $this->discard($this->storedPath, keeping: $attributes['attachment_path']);

        $this->dispatch('income-changed');
        $this->dispatch('dialog-close', name: self::DIALOG);
        $this->dispatch('toast', message: __(match (true) {
            $entry->status === ApprovalStatus::Draft => 'income.messages.waiting',
            $creating => 'income.messages.created',
            default => 'income.messages.updated',
        }, [
            'net' => money($entry->net_egp),
        ]), variant: 'success');

        $this->blank();
    }

    public function render(RecordIncome $record, NetCalculator $calculator): View
    {
        $service = Service::find($this->service_id);
        $client = Client::find($this->client_id);
        $base = ExchangeRate::base();

        [$figures, $problem] = $this->summary($record);

        return view('livewire.income.form', [
            'heading' => __($this->entryId === null ? 'income.form.create' : 'income.form.edit'),
            'editing' => $this->entryId !== null,
            'asksReason' => PeriodGuard::asksReason($this->storedDate, $this->collected_at),
            // Said in the summary box before a new movement is saved, by
            // the rule that will decide it.
            'waits' => $this->entryId === null && $figures !== null
                && Approval::wouldWait(IncomeEntry::approvalSetting(), $figures->amountEgp, $this->day()),
            'clients' => $this->clientOptions($client),
            'services' => Service::options($service),
            'accounts' => Account::options($this->account_id === '' ? null : (int) $this->account_id),
            'salespeople' => $this->salespeople(),
            'currencies' => Format::currencyOptions(),
            'costTypes' => $this->costTypes(),
            'receivables' => Receivable::optionsFor($this->client_id, $this->receivable_id),
            'base' => $base,
            'suggestion' => $this->isBase($this->currency) ? null : ExchangeRate::latestFor($this->currency, $this->day()),
            'multiplier' => $service === null ? null : $calculator->multiplierOn($service->net_rule, $this->day()),
            'multiplies' => $service?->net_rule->multiplies() ?? false,
            'figures' => $figures,
            'problem' => $problem,
            'accept' => '.'.implode(',.', self::MIMES),
            'maxMegabytes' => intdiv(self::MAX_KILOBYTES, 1024),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $currencies = 'in:'.implode(',', array_keys(Format::currencyOptions()));
        $base = ExchangeRate::base();

        return [
            'collected_at' => ['required', 'date'],
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'currency' => ['required', 'string', $currencies],
            // Required for any currency but the base one, and never
            // filled in behind the person's back (principle 6).
            'fx_rate' => ['nullable', 'required_unless:currency,'.$base, 'numeric', 'gt:0', 'max:99999999.9999'],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'sales_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'is_tax_invoice' => ['boolean'],
            'receivable_id' => ['nullable', 'integer', Rule::exists('receivables', 'id')],
            'costs' => ['array'],
            'costs.*.cost_type_id' => ['required', 'integer', Rule::exists('direct_cost_types', 'id')],
            'costs.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'costs.*.currency' => ['required', 'string', $currencies],
            'costs.*.fx_rate' => ['nullable', 'required_unless:costs.*.currency,'.$base, 'numeric', 'gt:0', 'max:99999999.9999'],
            'costs.*.account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'costs.*.vendor' => ['nullable', 'string', 'max:150'],
            'costs.*.note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:'.ActivityLogger::REASON_LIMIT],
            'attachment' => ['nullable', 'file', 'mimes:'.implode(',', self::MIMES), 'max:'.self::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'collected_at' => __('income.fields.collected_at'),
            'client_id' => __('income.fields.client'),
            'service_id' => __('income.fields.service'),
            'description' => __('income.fields.description'),
            'amount' => __('income.fields.amount'),
            'currency' => __('income.fields.currency'),
            'fx_rate' => __('income.fields.fx_rate'),
            'account_id' => __('income.fields.account'),
            'sales_employee_id' => __('income.fields.salesperson'),
            'costs.*.cost_type_id' => __('income.fields.cost_type'),
            'costs.*.amount' => __('income.fields.cost_amount'),
            'costs.*.currency' => __('income.fields.currency'),
            'costs.*.fx_rate' => __('income.fields.fx_rate'),
            'costs.*.account_id' => __('income.fields.cost_account'),
            'costs.*.vendor' => __('income.fields.vendor'),
            'costs.*.note' => __('income.fields.note'),
            'attachment' => __('income.fields.attachment'),
        ];
    }

    /**
     * The fields and the lines as the actions take them: empty strings
     * are what a <select> with nothing chosen hands back, and the columns
     * hold null.
     *
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function payload(): array
    {
        $attributes = [
            'collected_at' => $this->collected_at,
            'client_id' => $this->nullable($this->client_id),
            'service_id' => $this->nullable($this->service_id),
            'description' => trim($this->description),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'fx_rate' => $this->nullable((string) $this->fx_rate),
            'account_id' => $this->nullable($this->account_id),
            'sales_employee_id' => $this->nullable($this->sales_employee_id),
            'is_tax_invoice' => $this->is_tax_invoice,
            'receivable_id' => $this->nullable($this->receivable_id),
        ];

        $costs = array_map(fn (array $line) => [
            'cost_type_id' => $this->nullable($line['cost_type_id']),
            'amount' => $line['amount'],
            'currency' => $line['currency'],
            'fx_rate' => $this->nullable((string) $line['fx_rate']),
            'account_id' => $this->nullable($line['account_id']),
            'vendor' => $this->nullable(trim($line['vendor'])),
            'note' => $this->nullable(trim($line['note'])),
        ], $this->costs);

        return [$attributes, $costs];
    }

    /**
     * The summary box: RecordIncome::settle on what is on the form, or
     * the sentence that says why it cannot be worked out yet.
     *
     * Nothing is shown until there is a client, a service and an amount —
     * the three things a movement cannot be without, and the three the
     * person fills in first. After that, a refusal from the action is
     * shown in the box rather than waiting for the save: it is the same
     * refusal the save would give.
     *
     * @return array{0: ?NetFigures, 1: ?string}
     */
    private function summary(RecordIncome $record): array
    {
        if ($this->client_id === '' || $this->service_id === '' || blank($this->amount) || ! is_numeric($this->amount)) {
            return [null, null];
        }

        [$attributes, $costs] = $this->payload();

        try {
            return [$record->settle($attributes, $costs)->figures, null];
        } catch (IncomeException $exception) {
            return [null, $exception->getMessage()];
        }
    }

    /**
     * Fill in the rate from the last one recorded — but only over an
     * empty field, so a rate somebody typed is never overwritten.
     */
    private function suggestRate(): void
    {
        if ($this->isBase($this->currency)) {
            $this->fx_rate = null;

            return;
        }

        if (blank($this->fx_rate)) {
            $this->fx_rate = $this->rateFor($this->currency);
        }
    }

    /**
     * The rate a line or a movement in this currency opens on: none for
     * the base currency, the movement's own for the movement's currency,
     * and the last recorded one for anything else.
     */
    private function rateFor(string $currency): ?string
    {
        if ($this->isBase($currency)) {
            return null;
        }

        if ($currency === $this->currency && filled($this->fx_rate)) {
            return $this->fx_rate;
        }

        $rate = ExchangeRate::latestFor($currency, $this->day());

        return $rate === null ? null : (string) $rate->rate;
    }

    private function isBase(?string $currency): bool
    {
        return $currency === null || $currency === '' || $currency === ExchangeRate::base();
    }

    /**
     * The day the rates are read for: the day collected, or today while
     * the field is still empty.
     */
    private function day(): string
    {
        return $this->collected_at !== '' ? $this->collected_at : today()->toDateString();
    }

    /**
     * The kinds of cost the chosen service may carry (§5): its own, and
     * the ones tied to no service at all — what "other" means.
     *
     * @return array<int, string>
     */
    private function costTypes(bool $keepChosen = true): array
    {
        if ($this->service_id === '') {
            return [];
        }

        // Plus the kinds already on the lines, so editing a movement whose
        // kind has since been switched off does not empty the line.
        $keep = $keepChosen
            ? array_filter(array_map(fn (array $line) => (int) $line['cost_type_id'], $this->costs))
            : [];

        return DirectCostType::query()
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->active()->forService((int) $this->service_id))
                ->when($keep !== [], fn ($query) => $query->orWhereIn('id', $keep))
            )
            ->ordered()
            ->get()
            ->mapWithKeys(fn (DirectCostType $type) => [$type->getKey() => $type->name])
            ->all();
    }

    /**
     * The clients a collection may be recorded against: the active ones,
     * plus whoever is already on the row.
     *
     * @return array<int, string>
     */
    private function clientOptions(?Client $keep): array
    {
        return Client::query()
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->active()->real())
                ->when($keep !== null, fn ($query) => $query->orWhere('id', $keep->getKey()))
            )
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Client $client) => [
                $client->getKey() => filled($client->company) ? $client->name.' — '.$client->company : $client->name,
            ])
            ->all();
    }

    /**
     * Who may be named as having sold it: the salespeople on the payroll,
     * plus whoever is already on the row.
     *
     * @return array<int, string>
     */
    private function salespeople(): array
    {
        $keep = $this->sales_employee_id === '' ? null : (int) $this->sales_employee_id;

        return Employee::query()
            ->where(fn ($query) => $query
                ->sales()
                ->when($keep !== null, fn ($query) => $query->orWhere('id', $keep))
            )
            ->ordered()
            ->get()
            ->mapWithKeys(fn (Employee $employee) => [$employee->getKey() => $employee->name])
            ->all();
    }

    /**
     * The path the movement should carry after this save: a new upload
     * wins, a removed attachment leaves null, anything else is kept.
     */
    private function attachmentFor(): ?string
    {
        if ($this->attachment instanceof TemporaryUploadedFile) {
            return $this->attachment->store(self::DIRECTORY, self::DISK);
        }

        return $this->attachmentPath;
    }

    private function discard(?string $path, ?string $keeping): void
    {
        if ($path === null || $path === $keeping) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
    }

    private function nullable(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }

    private function blank(): void
    {
        $this->entryId = null;
        $this->collected_at = today()->toDateString();
        $this->client_id = '';
        $this->service_id = '';
        $this->description = '';
        $this->amount = null;
        $this->currency = ExchangeRate::base();
        $this->fx_rate = null;
        $this->account_id = (string) Account::default()?->getKey();
        $this->sales_employee_id = '';
        $this->is_tax_invoice = false;
        $this->receivable_id = '';
        $this->reason = '';
        $this->storedDate = null;
        $this->costs = [];
        $this->attachment = null;
        $this->attachmentPath = null;
        $this->storedPath = null;

        $this->resetValidation();
    }

    private function show(): void
    {
        $this->dispatch('dialog-open', name: self::DIALOG);
    }
}
