<?php

namespace App\Imports;

use App\Domain\Expenses\Models\Expense;
use App\Support\Money;

/**
 * The same expense twice: twice in one file, or in a file and in one
 * imported before it (§11, "منع التكرار").
 *
 * "The same" is the day, the category, the amount and every word of it.
 * Two taxis on one day are two rows with different words; two rows with
 * the same words are a paste that ran twice. Only imported expenses are
 * looked at — what somebody recorded by hand is not a file's repeat.
 */
final class Repeats
{
    /** @var array<string, int> signature => the row it was first read on */
    private array $seen = [];

    /** @var array<string, array<string, true>> month => signatures already imported */
    private array $imported = [];

    public function __construct(private readonly ?int $batch = null) {}

    /**
     * Why this row is a repeat, or null. A row that is not one is
     * remembered for the rows after it.
     */
    public function find(Draft $draft): ?string
    {
        $given = $draft->attributes;
        $signature = self::sign(
            $given['spent_at'],
            $given['expense_category_id'] ?? $draft->categoryPath,
            $given['amount'],
            [$given['title'], $given['beneficiary'], $given['reference'], $given['notes']],
        );

        if (isset($this->seen[$signature])) {
            return __('imports.errors.repeated', ['row' => $this->seen[$signature]]);
        }

        if (isset($this->before(substr((string) $given['spent_at'], 0, 7))[$signature])) {
            return __('imports.errors.already_imported');
        }

        $this->seen[$signature] = $draft->number;

        return null;
    }

    /**
     * @return array<string, true>
     */
    private function before(string $month): array
    {
        return $this->imported[$month] ??= Expense::query()
            ->where('is_imported', true)
            ->where('spent_at', 'like', $month.'%')
            ->when($this->batch !== null, fn ($query) => $query->where(fn ($query) => $query
                ->whereNull('import_batch_id')
                ->orWhere('import_batch_id', '!=', $this->batch)))
            ->get()
            ->mapWithKeys(fn (Expense $expense) => [self::sign(
                $expense->spent_at->toDateString(),
                $expense->expense_category_id,
                (string) $expense->amount,
                [$expense->title, $expense->beneficiary, $expense->reference, $expense->notes],
            ) => true])
            ->all();
    }

    /**
     * @param  list<?string>  $words
     */
    private static function sign(?string $day, int|string|null $category, ?string $amount, array $words): string
    {
        return implode('|', [
            $day, $category, Money::of($amount),
            ...array_map(fn (?string $word) => mb_strtolower(trim((string) $word)), $words),
        ]);
    }
}
