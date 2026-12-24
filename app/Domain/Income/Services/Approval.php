<?php

namespace App\Domain\Income\Services;

use App\Domain\Access\Enums\Ability;
use App\Domain\Income\Enums\IncomeStatus;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Periods\Models\PeriodLock;
use App\Support\Money;
use App\Support\Settings;
use DateTimeInterface;
use Illuminate\Support\Facades\Gate;

/**
 * Whether a collection reaches the reports or waits for the manager (§4).
 *
 * The threshold is read as it was on the day collected, like every other
 * dated setting: switching approval on in December does not send March
 * back to be approved. It is compared in pounds, because a thousand
 * dollars is not a small movement. "Above" is above — a movement of
 * exactly the threshold goes straight in — and an empty threshold is
 * approval switched off, with nothing waiting.
 */
class Approval
{
    /**
     * What was approved, when a movement was approved. An edit that
     * touches none of these leaves the approval standing.
     *
     * @var list<string>
     */
    private const TERMS = [
        'collected_at', 'client_id', 'service_id', 'account_id', 'amount', 'currency',
        'amount_egp', 'direct_cost_egp', 'tax_egp', 'net_egp',
    ];

    public static function needed(string $amountEgp, DateTimeInterface|string $date): bool
    {
        $threshold = Settings::asOf('approval_required_above', $date);

        return $threshold !== null
            && bccomp(Money::of($amountEgp), Money::of($threshold), 2) === 1;
    }

    /**
     * What a movement being filed on this day starts as.
     *
     * Never a draft inside a closed month. Only the manager writes there,
     * and only with a reason, which is the approval already given — while
     * a draft would leave the closed month with a figure still undecided.
     */
    public static function statusFor(string $amountEgp, DateTimeInterface|string $date): IncomeStatus
    {
        return self::needed($amountEgp, $date) && ! PeriodLock::covers($date)
            ? IncomeStatus::Draft
            : IncomeStatus::Approved;
    }

    /**
     * What a movement is after an edit, read before it is saved.
     *
     * An approval is of the figures that were on the row. So an approved
     * movement whose terms change goes back to waiting — otherwise five
     * thousand could be recorded and edited to fifty — unless the person
     * editing is the one it would be waiting for.
     */
    public static function statusAfterEdit(IncomeEntry $entry): IncomeStatus
    {
        $status = self::statusFor($entry->amount_egp, $entry->collected_at);

        if ($status === IncomeStatus::Approved || $entry->status === IncomeStatus::Draft) {
            return $status;
        }

        return ! $entry->isDirty(self::TERMS) || Gate::allows(Ability::ManageSettings->value)
            ? IncomeStatus::Approved
            : IncomeStatus::Draft;
    }
}
