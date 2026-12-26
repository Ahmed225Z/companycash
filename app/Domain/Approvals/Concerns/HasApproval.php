<?php

namespace App\Domain\Approvals\Concerns;

use App\Domain\Access\Enums\Ability;
use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The three approval columns, and the questions asked of them.
 */
trait HasApproval
{
    public function initializeHasApproval(): void
    {
        $this->mergeFillable(['status', 'approved_by', 'approved_at']);
        $this->mergeCasts(['status' => ApprovalStatus::class, 'approved_at' => 'datetime']);

        // The column's own default, said here too so a row just created
        // knows its status without being read back.
        $this->attributes['status'] ??= ApprovalStatus::Approved->value;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * The movements that have reached the reports (§7).
     *
     * The sentence every figure is written with: one that forgot it would
     * be counting money nobody approved (§15-5).
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), ApprovalStatus::Approved->value);
    }

    /**
     * The movements waiting, in no figure until they are approved.
     */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), ApprovalStatus::Draft->value);
    }

    /**
     * The waiting movements this person may approve — mayBeApprovedBy()
     * as a WHERE, so the list and the button cannot disagree.
     */
    public function scopeApprovableBy(Builder $query, User $user): Builder
    {
        $query->waiting();

        if (! $user->allows(Ability::ApproveEntry)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->allows(Ability::ManageSettings)) {
            return $query;
        }

        foreach (['created_by', 'updated_by'] as $column) {
            $column = $this->qualifyColumn($column);

            $query->where(fn (Builder $query) => $query
                ->whereNull($column)
                ->orWhere($column, '!=', $user->getKey()));
        }

        return $query;
    }

    /**
     * Row 3 of §4: the general manager approves any movement, and the
     * office manager only one that somebody else recorded and somebody
     * else last edited (§15-10).
     */
    public function mayBeApprovedBy(User $user): bool
    {
        if ($this->status !== ApprovalStatus::Draft || ! $user->allows(Ability::ApproveEntry)) {
            return false;
        }

        return $user->allows(Ability::ManageSettings)
            || ! in_array($user->getKey(), [$this->created_by, $this->updated_by], true);
    }
}
