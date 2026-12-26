<?php

namespace App\Domain\Income\Actions;

use App\Domain\Approvals\Services\Approval;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\Client;
use App\Domain\Income\DTOs\NetFigures;
use App\Domain\Income\DTOs\SettledIncome;
use App\Domain\Income\Exceptions\IncomeException;
use App\Domain\Income\Models\IncomeDirectCost;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Income\Services\NetCalculator;
use App\Domain\Organization\Models\Employee;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Records a collection, with its direct costs, and the figures they come
 * to.
 *
 * The movement and its lines are one decision and go in one transaction.
 * A collection whose cost lines failed halfway would be a net that is
 * wrong on the row — and the net *is* the row, because §2's second
 * principle stores it rather than working it out when somebody looks.
 *
 * The engine is asked once, before anything is written, and what it
 * answers is what goes into both tables. That is also what the screen in
 * P12.10 shows in its summary box before saving, from the same call — so
 * the figures somebody approved are the figures that were filed.
 *
 * Three things are filled in rather than demanded, each of them the
 * system's own answer to a question nobody asked:
 *
 *  - The account, where none was named: Account::default(), the same
 *    reading as CreateExpense.
 *  - The salesperson, from the client (§6: "default = the client's
 *    salesperson"), through the one step from the account that sold to
 *    the employee who is paid (Employee::forSalesUser, D-078).
 *  - The rate, but only for the base currency, where it is one. A dollar
 *    with no rate is refused and never guessed: the last recorded rate is
 *    a suggestion the form offers (§2 principle 6).
 */
class RecordIncome
{
    /**
     * What may be handed to this action.
     *
     * The four computed columns are not on the list and cannot be: they
     * are what the engine says, and a caller that could set them would be
     * a second owner of the arithmetic. Neither are `status` and
     * `period_locked`: the first is the threshold's answer (Approval) and
     * the second is the month's (PeriodLock).
     */
    public const FIELDS = [
        'collected_at', 'client_id', 'service_id', 'description', 'amount', 'currency',
        'fx_rate', 'account_id', 'sales_employee_id', 'is_tax_invoice', 'receivable_id',
        'is_imported', 'import_ref', 'import_batch_id', 'attachment_path',
    ];

    /**
     * The rate of the currency everything is already counted in.
     *
     * Stored rather than left null, because "no conversion" and "nobody
     * said" are not the same fact and §10 multiplies by this column.
     */
    public const BASE_RATE = '1.0000';

    /** What a direct cost line may carry. */
    public const COST_FIELDS = [
        'cost_type_id', 'amount', 'currency', 'fx_rate', 'account_id', 'vendor', 'note',
    ];

    public function __construct(
        private readonly NetCalculator $net,
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $costs
     *
     * @throws IncomeException
     * @throws PeriodException where the month is closed and no reason was given
     */
    public function handle(array $attributes, array $costs = [], ?string $reason = null): IncomeEntry
    {
        $settled = $this->settle($attributes, $costs);

        $this->periods->check($reason, $settled->attributes['collected_at']);

        return DB::transaction(function () use ($settled, $reason) {
            $entry = new IncomeEntry($settled->attributes + $settled->figures->columns());

            // In the figures from the moment it is filed, or waiting where
            // it is above the threshold (§4, §15-5).
            Approval::file($entry);
            $entry->period_locked = PeriodLock::covers($entry->collected_at);
            $entry->created_by = Auth::id();
            $entry->save();

            $this->fill($entry, $settled->costs, $settled->figures);

            // The whole record and not the fields one screen cares
            // about: the trail is read long afterwards by somebody asking
            // what was filed (P12.2).
            $this->log->record('created', $entry, $this->log->arriving($entry), $reason);

            return $entry;
        });
    }

    /**
     * A movement and its lines, checked, completed and worked out — and
     * nothing written.
     *
     * The one reading of the rules, used three times: by this action
     * before it saves, by UpdateIncome before it saves, and by the
     * recording screen for the summary box it shows before anybody
     * presses save (P12.10). So the figures in the box are the figures on
     * the row, because they are the same call.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $costs
     *
     * @throws IncomeException
     */
    public function settle(array $attributes, array $costs = []): SettledIncome
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        $client = $this->client($attributes);
        $service = $this->service($attributes);

        if (! Money::isPositive($attributes['amount'] ?? null)) {
            throw IncomeException::nonPositiveAmount();
        }

        $attributes['collected_at'] ??= now()->toDateString();
        $attributes = $this->against($client, $attributes);
        $attributes = $this->converted($attributes);
        $attributes['account_id'] = $this->account($attributes['account_id'] ?? null);
        $attributes['sales_employee_id'] ??= Employee::forSalesUser($client->sales_user_id)?->getKey();
        $attributes['is_tax_invoice'] = (bool) ($attributes['is_tax_invoice'] ?? false);

        $costs = $this->lines($costs, $service, $attributes);

        return new SettledIncome(
            attributes: $attributes,
            costs: $costs,
            figures: $this->net->for($service, $attributes, $costs),
        );
    }

    /**
     * The lines, with the figures the engine worked out for each.
     *
     * Public for UpdateIncome, which replaces a movement's lines with the
     * ones it was handed and writes them exactly as a new movement would.
     *
     * @param  list<array<string, mixed>>  $costs
     */
    public function fill(IncomeEntry $entry, array $costs, NetFigures $figures): void
    {
        foreach ($costs as $index => $cost) {
            $line = new IncomeDirectCost($cost + $figures->costs[$index]->columns());
            $line->income_entry_id = $entry->getKey();
            $line->save();
        }
    }

    /**
     * The receivable a collection pays: this client's, and one that can
     * still be paid.
     *
     * A debt written off and then paid after all is ordinary income with
     * «تحصيل دين معدوم» on it (§7): the expense stays where it was, and
     * the money counts in the month it came.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws IncomeException
     */
    private function against(Client $client, array $attributes): array
    {
        if (blank($attributes['receivable_id'] ?? null)) {
            $attributes['receivable_id'] = null;

            return $attributes;
        }

        $receivable = Receivable::query()->find($attributes['receivable_id']);

        if ($receivable === null || $receivable->client_id !== $client->getKey()) {
            throw IncomeException::anotherReceivable();
        }

        $note = __('receivables.collected_after_all');
        $description = (string) ($attributes['description'] ?? '');

        if ($receivable->status === ReceivableStatus::BadDebt && ! str_contains($description, $note)) {
            $attributes['description'] = mb_substr($note.' — '.$description, 0, 255);
        }

        return $attributes;
    }

    /**
     * The client this is for, or a refusal.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function client(array $attributes): Client
    {
        $client = Client::query()->find($attributes['client_id'] ?? null);

        if ($client === null) {
            throw IncomeException::missingClient();
        }

        return $client;
    }

    /**
     * The service it was sold under — and with it the rule the net is
     * worked out by, which §6-أ keeps on the row.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function service(array $attributes): Service
    {
        $service = Service::query()->find($attributes['service_id'] ?? null);

        if ($service === null) {
            throw IncomeException::missingService();
        }

        return $service;
    }

    /**
     * The currency and the rate, settled.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function converted(array $attributes): array
    {
        $attributes['currency'] = ($attributes['currency'] ?? null) ?: ExchangeRate::base();
        $attributes['fx_rate'] = $this->rate($attributes['currency'], $attributes['fx_rate'] ?? null);

        return $attributes;
    }

    /**
     * One rate: one for the base currency, and whatever was typed for any
     * other — never a figure this action went looking for.
     */
    private function rate(string $currency, int|float|string|null $rate): string
    {
        if ($currency === ExchangeRate::base()) {
            return self::BASE_RATE;
        }

        if ($rate === null || $rate === '' || ! is_numeric($rate) || (float) $rate <= 0) {
            throw IncomeException::missingRate($currency);
        }

        return (string) $rate;
    }

    /**
     * The account the money moved through, or the default one.
     */
    private function account(int|string|null $account): int
    {
        $account = $account === null || $account === '' ? Account::default()?->getKey() : (int) $account;

        if ($account === null) {
            throw IncomeException::missingAccount();
        }

        return $account;
    }

    /**
     * The cost lines, each one checked and completed, in the order they
     * were given — because the figures come back in that order.
     *
     * @param  list<array<string, mixed>>  $costs
     * @param  array<string, mixed>  $attributes  the movement, already settled
     * @return list<array<string, mixed>>
     */
    private function lines(array $costs, Service $service, array $attributes): array
    {
        $lines = [];

        foreach ($costs as $cost) {
            $cost = Arr::only($cost, self::COST_FIELDS);

            if (! Money::isPositive($cost['amount'] ?? null)) {
                throw IncomeException::invalidCost();
            }

            if (! $this->offered($cost['cost_type_id'] ?? null, $service)) {
                throw IncomeException::invalidCost();
            }

            // A line with no currency of its own was paid in the
            // movement's, which is the usual case: the dollars spent on
            // the client's advertising are the dollars they paid in.
            $cost['currency'] = ($cost['currency'] ?? null) ?: $attributes['currency'];
            $cost['fx_rate'] = $this->rate($cost['currency'], $cost['fx_rate'] ?? null);
            $cost['account_id'] = $this->account($cost['account_id'] ?? null);

            $lines[] = $cost;
        }

        return $lines;
    }

    /**
     * Whether this kind of cost is one this service may carry.
     *
     * DirectCostType::forService is the owner of that question (§5): the
     * kinds tied to the service, plus the ones tied to none — which is
     * what "other" means. Checked here and not only on the form, because
     * the import in P13.1 writes through this action too.
     */
    private function offered(int|string|null $type, Service $service): bool
    {
        if ($type === null || $type === '') {
            return false;
        }

        return DirectCostType::query()
            ->whereKey($type)
            ->forService($service->getKey())
            ->exists();
    }
}
