<?php

namespace App\Domain\Receivables\Actions;

use App\Domain\Receivables\Enums\ReceivableStatus;
use App\Domain\Receivables\Exceptions\ReceivableException;
use App\Domain\Receivables\Models\Receivable;
use App\Domain\Receivables\Services\ReceivableLedger;
use App\Domain\Treasury\Exceptions\MissingRate;
use App\Domain\Treasury\Services\Converter;
use App\Support\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class SaveReceivable
{
    public const FIELDS = [
        'client_id', 'service_id', 'description', 'due_at', 'amount', 'currency', 'fx_rate',
        'recurring_template_id', 'is_imported', 'import_batch_id',
    ];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ReceivableException|MissingRate
     */
    public function handle(array $attributes, ?Receivable $receivable = null): Receivable
    {
        $attributes = Arr::only($attributes, self::FIELDS);

        if (! Money::isPositive($attributes['amount'] ?? null)) {
            throw ReceivableException::nonPositiveAmount();
        }

        if ($receivable?->status === ReceivableStatus::BadDebt) {
            throw ReceivableException::closed();
        }

        $attributes['service_id'] = ($attributes['service_id'] ?? null) ?: null;
        $attributes = Converter::columns(
            Money::of($attributes['amount']),
            $attributes['currency'] ?? null,
            $attributes['fx_rate'] ?? null,
        ) + $attributes;

        if ($receivable !== null && Money::isPositive($receivable->paid_egp)) {
            // The money that came in was this client's, and as much of it.
            if ((int) $attributes['client_id'] !== $receivable->client_id) {
                throw ReceivableException::anotherClient();
            }

            if (Money::greaterThan($receivable->paid_egp, $attributes['amount_egp'])) {
                throw ReceivableException::belowPaid($receivable);
            }
        }

        $creating = $receivable === null;
        $receivable ??= new Receivable;
        $receivable->fill($attributes);
        $receivable->{$creating ? 'created_by' : 'updated_by'} = Auth::id();

        $changes = $creating ? [] : $this->log->pendingChanges($receivable);

        $receivable->save();

        if ($creating) {
            $this->log->record('created', $receivable, $this->log->arriving($receivable));
        } elseif ($changes !== []) {
            $this->log->record('updated', $receivable, $changes);
            ReceivableLedger::recount($receivable->getKey());
            $receivable->refresh();
        }

        return $receivable;
    }
}
