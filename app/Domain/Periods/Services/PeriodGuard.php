<?php

namespace App\Domain\Periods\Services;

use App\Domain\Access\Enums\Ability;
use App\Domain\Periods\Exceptions\PeriodException;
use App\Domain\Periods\Models\PeriodLock;
use DateTimeInterface;
use Illuminate\Support\Facades\Gate;

/**
 * §4's sentence about a closed month, in one place: "nobody edits in it
 * but the manager, and any edit after the lock is recorded with a
 * mandatory reason".
 *
 * Asked by every action that changes what a month adds up to — a movement
 * recorded, edited, deleted, restored or approved — and with every date
 * the change touches, so moving an expense out of a closed month and
 * moving one into it are both edits of that month.
 *
 * Here and not only in the policies, because a policy sees the row as it
 * is stored: it cannot see the date somebody has just typed. "The
 * manager" is whoever may open the month again (row 4), since somebody
 * who could open it, edit and close it is held back by nothing else.
 */
class PeriodGuard
{
    /**
     * @throws PeriodException
     */
    public function check(?string $reason, DateTimeInterface|string|null ...$dates): void
    {
        foreach ($dates as $date) {
            if (! PeriodLock::covers($date)) {
                continue;
            }

            if (! self::mayEdit()) {
                throw PeriodException::closed($date);
            }

            if (trim((string) $reason) === '') {
                throw PeriodException::reasonRequired($date);
            }
        }
    }

    /**
     * Whether the person signed in may change a closed month at all.
     */
    public static function mayEdit(): bool
    {
        return Gate::allows(Ability::UnlockPeriod->value);
    }

    /**
     * Whether a form touching these days has a reason to ask for: a
     * closed month, in front of somebody who may change it.
     */
    public static function asksReason(DateTimeInterface|string|null ...$dates): bool
    {
        foreach ($dates as $date) {
            if (PeriodLock::covers($date)) {
                return self::mayEdit();
            }
        }

        return false;
    }
}
