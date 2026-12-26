<?php

namespace App\Domain\Approvals\Services;

use App\Domain\Access\Enums\Ability;
use App\Domain\Approvals\Contracts\Approvable;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Periods\Models\PeriodLock;
use App\Support\Money;
use App\Support\Settings;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Whether a movement reaches the reports or waits (§4 row 3, §7).
 *
 * One reading for both sides of the ledger, each with a threshold of its
 * own. The threshold is read as it was on the movement's day, like every
 * dated setting: switching approval on in December does not send March
 * back. "Above" is above — exactly the threshold goes straight in — and
 * an empty threshold is approval switched off for that side.
 *
 * The general manager's own movements approve themselves, and the row says
 * so: `approved_by` and `approved_at` are filled in, and travel into the
 * trail with the rest of the line. They stay empty on a movement that
 * never needed approving, which is a different fact (D-085).
 */
class Approval
{
    public static function needed(string $setting, string $amount, DateTimeInterface|string $date): bool
    {
        $threshold = Settings::asOf($setting, $date);

        return $threshold !== null
            && bccomp(Money::of($amount), Money::of($threshold), 2) === 1;
    }

    /**
     * Whether a movement this person files would wait: what a form says
     * before it is saved.
     */
    public static function wouldWait(string $setting, string $amount, DateTimeInterface|string $date): bool
    {
        return self::needed($setting, $amount, $date) && ! self::decides($date);
    }

    /**
     * Settle a movement being filed, before it is saved.
     */
    public static function file(Model&Approvable $movement): void
    {
        if (! self::applies($movement)) {
            self::clear($movement);
        } elseif (self::decides($movement->approvalDate())) {
            self::stamp($movement);
        } else {
            self::wait($movement);
        }
    }

    /**
     * Settle a movement being edited, filled in and not yet saved.
     *
     * An approval is of the movement as it stood. So any edit to one that
     * is still above the threshold sends it back to waiting, unless the
     * person editing is the general manager. One already waiting goes on
     * waiting: correcting somebody else's draft is not approving it, and
     * the button for that is on the same row.
     *
     * @param  bool  $changed  something moved that is not a column of the row
     */
    public static function refile(Model&Approvable $movement, bool $changed = false): void
    {
        if (! $changed && ! $movement->isDirty()) {
            return;
        }

        $waiting = $movement->status === ApprovalStatus::Draft
            && $movement->created_by !== Auth::id()
            && ! PeriodLock::covers($movement->approvalDate());

        if ($waiting && self::applies($movement)) {
            return;
        }

        self::file($movement);
    }

    /**
     * Approved, by whoever is signed in, now.
     */
    public static function stamp(Model&Approvable $movement): void
    {
        $movement->setAttribute('status', ApprovalStatus::Approved);
        $movement->setAttribute('approved_by', Auth::id());
        $movement->setAttribute('approved_at', now());
    }

    private static function applies(Approvable $movement): bool
    {
        return ! $movement->approvedElsewhere()
            && self::needed($movement::approvalSetting(), $movement->approvalAmount(), $movement->approvalDate());
    }

    /**
     * Whether filing it is itself the approval: the general manager's own,
     * and anything written into a closed month — which only the general
     * manager does, with a reason, and which may never hold a draft.
     */
    private static function decides(DateTimeInterface|string $date): bool
    {
        return Gate::allows(Ability::ManageSettings->value) || PeriodLock::covers($date);
    }

    private static function wait(Model $movement): void
    {
        $movement->setAttribute('status', ApprovalStatus::Draft);
        $movement->setAttribute('approved_by', null);
        $movement->setAttribute('approved_at', null);
    }

    private static function clear(Model $movement): void
    {
        $movement->setAttribute('status', ApprovalStatus::Approved);
        $movement->setAttribute('approved_by', null);
        $movement->setAttribute('approved_at', null);
    }
}
