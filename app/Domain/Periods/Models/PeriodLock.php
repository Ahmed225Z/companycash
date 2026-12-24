<?php

namespace App\Domain\Periods\Models;

use App\Domain\Income\Models\IncomeEntry;
use App\Models\User;
use App\Support\Memo;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * One closed month (§4).
 *
 * covers() is the only reading of "is this day in a closed month?" — the
 * policies, the actions, the import and the screens all ask it. It is
 * asked once per row on a list, so the closed months are read once per
 * request and answered from memory after that (Memo).
 *
 * @property-read Carbon $month
 */
class PeriodLock extends Model
{
    private const MEMO = 'periods.locked';

    protected $fillable = ['month', 'locked_by'];

    protected static function booted(): void
    {
        static::saved(fn () => self::forget());
        static::deleted(fn () => self::forget());
    }

    /**
     * Stored as a plain Y-m-d string, for the reason Expense::spentAt
     * gives, and always the first of the month.
     */
    protected function month(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => Carbon::parse($value)->startOfDay(),
            set: fn (DateTimeInterface|string $value) => Carbon::parse($value)->startOfMonth()->toDateString(),
        );
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /**
     * Whether this day falls in a closed month.
     *
     * A date nobody can read is in no month: it arrives here from a form
     * still being typed into, and refusing it is the validation's job.
     */
    public static function covers(DateTimeInterface|string|null $date): bool
    {
        if ($date === null || $date === '') {
            return false;
        }

        try {
            $month = Carbon::parse($date)->format('Y-m');
        } catch (Throwable) {
            return false;
        }

        return isset(self::months()[$month]);
    }

    /**
     * Forget the months read so far. The model does it on its own writes;
     * Restore, which goes around the model, has to say it.
     */
    public static function forget(): void
    {
        Memo::forget(self::MEMO);
    }

    /**
     * Write the closed flag onto the month's collections (§12).
     *
     * The trash included, so a collection that comes back carries the
     * truth about its month. Past Eloquent's timestamps on purpose:
     * closing a month is not an edit of the movements in it.
     */
    public function mark(bool $locked): void
    {
        IncomeEntry::withTrashed()
            ->collectedBetween($this->month, $this->month->copy()->endOfMonth())
            ->toBase()
            ->update(['period_locked' => $locked]);
    }

    /**
     * @return array<string, true>
     */
    private static function months(): array
    {
        return Memo::once(self::MEMO, fn () => static::query()
            ->pluck('month')
            ->mapWithKeys(fn (DateTimeInterface|string $month) => [Carbon::parse($month)->format('Y-m') => true])
            ->all());
    }
}
