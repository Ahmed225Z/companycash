<?php

namespace App\Domain\Capital\Actions;

use App\Domain\Capital\Enums\CapitalType;
use App\Domain\Capital\Exceptions\CapitalException;
use App\Domain\Capital\Models\CapitalMovement;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Services\PeriodGuard;
use App\Domain\Treasury\Exceptions\MissingRate;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Services\Converter;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * Record a capital movement, or change one.
 *
 * A closed month is guarded here as it is on both ledgers: a deposit
 * moves the balances and the net position of the month it falls in.
 */
class SaveCapitalMovement
{
    public const FIELDS = [
        'type', 'moved_at', 'party', 'description', 'amount', 'currency', 'fx_rate',
        'department_id', 'account_id', 'is_imported', 'import_batch_id',
    ];

    public function __construct(
        private readonly ActivityLogger $log,
        private readonly PeriodGuard $periods,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws CapitalException|MissingRate|PeriodException
     */
    public function handle(array $attributes, ?CapitalMovement $movement = null, ?string $reason = null): CapitalMovement
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        if (! Money::isPositive($attributes['amount'] ?? null)) {
            throw CapitalException::nonPositiveAmount();
        }

        $attributes['account_id'] = ($attributes['account_id'] ?? null) ?: Account::default()?->getKey();

        if ($attributes['account_id'] === null) {
            throw CapitalException::missingAccount();
        }

        $type = $attributes['type'] instanceof CapitalType
            ? $attributes['type']
            : CapitalType::from((string) $attributes['type']);

        // A department is a question about an asset. On a deposit it
        // would be a team that was given the owner's money.
        $attributes['department_id'] = $type->isAsset() ? (($attributes['department_id'] ?? null) ?: null) : null;

        $attributes = Converter::columns(
            Money::of($attributes['amount']),
            $attributes['currency'] ?? null,
            $attributes['fx_rate'] ?? null,
        ) + $attributes;

        $this->periods->check($reason, $movement?->moved_at, $attributes['moved_at']);

        $creating = $movement === null;
        $movement ??= new CapitalMovement;
        $movement->fill($attributes);
        $movement->{$creating ? 'created_by' : 'updated_by'} = Auth::id();

        $changes = $creating ? [] : $this->log->pendingChanges($movement);

        $movement->save();

        if ($creating) {
            $this->log->record('created', $movement, $this->log->arriving($movement), $reason);
        } elseif ($changes !== []) {
            $this->log->record('updated', $movement, $changes, $reason);
        }

        return $movement;
    }
}
