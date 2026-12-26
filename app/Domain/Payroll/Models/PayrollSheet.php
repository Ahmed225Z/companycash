<?php

namespace App\Domain\Payroll\Models;

use App\Domain\Approvals\Enums\ApprovalStatus;
use App\Domain\Treasury\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * «كشف مرتبات الشهر» (§9): a draft until it is approved, and then the
 * expenses it raised.
 *
 * @property ApprovalStatus $status
 */
class PayrollSheet extends Model
{
    protected $fillable = ['month', 'status', 'account_id', 'approved_by', 'approved_at', 'is_imported'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d',
            'status' => ApprovalStatus::class,
            'approved_at' => 'datetime',
            'is_imported' => 'boolean',
        ];
    }

    /** @return HasMany<PayrollLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApproved(): bool
    {
        return $this->status === ApprovalStatus::Approved;
    }

    public static function of(string $month): ?self
    {
        return static::query()->whereDate('month', $month.'-01')->first();
    }
}
