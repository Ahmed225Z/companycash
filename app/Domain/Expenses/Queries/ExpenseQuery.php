<?php

namespace App\Domain\Expenses\Queries;

use App\Domain\Expenses\DTOs\DateRange;
use App\Domain\Expenses\Enums\DatePreset;
use App\Domain\Expenses\Enums\PaymentMethod;
use App\Domain\Expenses\Models\Expense;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Which expenses a set of filters allows, and in what order.
 *
 * The expenses table had all of this inside it until the exports needed
 * the same answer. Two readers of the same filters is exactly how a
 * screen comes to say 312 rows while the file it hands you holds 400 —
 * so there is one owner, and the table and the export are both callers.
 * The filters are the vocabulary: the table writes them into the query
 * string, the export reads them off the component, and this class is the
 * only thing that turns them into SQL.
 *
 * Nothing here trusts what it is given. The values arrive from a query
 * string anybody can type into, so a preset nobody offers, a date nobody
 * can parse and an amount that is not a number are each read as "not
 * given" rather than passed through to the database.
 */
final readonly class ExpenseQuery
{
    /**
     * The columns that can be sorted on, and which way each one opens.
     *
     * Dates and money open at their largest — the newest expense and the
     * biggest one are what a reader clicking those headers is after. Text
     * opens alphabetically.
     *
     * @var array<string, string>
     */
    public const SORTS = [
        'spent_at' => 'desc',
        'category' => 'asc',
        'title' => 'asc',
        'beneficiary' => 'asc',
        'payment_method' => 'asc',
        'amount' => 'desc',
    ];

    public function __construct(
        public DateRange $range,
        public string $search = '',
        public ?int $categoryId = null,
        public bool $withChildren = true,
        public ?PaymentMethod $method = null,
        public string $beneficiary = '',
        public ?string $amountFrom = null,
        public ?string $amountTo = null,
        public string $sort = 'spent_at',
        public string $direction = 'desc',
    ) {}

    /**
     * Read a set of filters as they are written in the query string.
     *
     * The keys are the names the expenses table gives its properties, so
     * a component can hand over its own filter values and a link can
     * carry the same words.
     *
     * @param  array<string, mixed>  $values
     */
    public static function read(array $values): self
    {
        $string = fn (string $key): string => trim((string) ($values[$key] ?? ''));

        $category = $string('category');
        $sort = $string('sort');

        return new self(
            range: self::period($string('period'), $string('from'), $string('to')),
            search: $string('search'),
            categoryId: ctype_digit($category) ? (int) $category : null,
            withChildren: (bool) ($values['withChildren'] ?? true),
            method: PaymentMethod::tryFrom($string('method')),
            beneficiary: $string('beneficiary'),
            amountFrom: self::amount($string('amountFrom')),
            amountTo: self::amount($string('amountTo')),
            sort: array_key_exists($sort, self::SORTS) ? $sort : 'spent_at',
            direction: $string('direction') === 'asc' ? 'asc' : 'desc',
        );
    }

    /**
     * Every expense these filters allow, unordered.
     *
     * @return Builder<Expense>
     */
    public function builder(): Builder
    {
        $query = Expense::query();

        if ($this->range->start !== null) {
            $query->where('spent_at', '>=', $this->range->start->toDateString());
        }

        if ($this->range->end !== null) {
            $query->where('spent_at', '<=', $this->range->end->toDateString());
        }

        if ($this->categoryId !== null) {
            $this->withChildren
                ? $query->forCategoryTree($this->categoryId)
                : $query->forCategory($this->categoryId);
        }

        if ($this->method !== null) {
            $query->where('payment_method', $this->method->value);
        }

        if ($this->beneficiary !== '') {
            $query->forBeneficiary($this->beneficiary);
        }

        if ($this->amountFrom !== null) {
            $query->where('amount', '>=', $this->amountFrom);
        }

        if ($this->amountTo !== null) {
            $query->where('amount', '<=', $this->amountTo);
        }

        if ($this->search !== '') {
            /*
             * The three free-text columns on an expense. Written as a
             * nested group so it cannot swallow the filters around it —
             * an OR loose among ANDs matches rows nobody asked for.
             */
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';

            $query->where(fn (Builder $query) => $query
                ->where('title', 'like', $like)
                ->orWhere('reference', 'like', $like)
                ->orWhere('beneficiary', 'like', $like)
            );
        }

        return $query;
    }

    /**
     * The same query, in the order that was asked for.
     *
     * Sorting by category means sorting by its name in the language being
     * read, which is one join — the only one. Every sort ends with the id
     * so that rows sharing a date or an amount keep a stable order from
     * page to page instead of drifting between queries.
     *
     * @return Builder<Expense>
     */
    public function ordered(): Builder
    {
        $query = $this->builder();

        if ($this->sort === 'category') {
            return $query
                ->select('expenses.*')
                ->leftJoin(
                    'expense_categories',
                    'expense_categories.id',
                    '=',
                    'expenses.expense_category_id'
                )
                ->orderBy(
                    app()->getLocale() === 'ar'
                        ? 'expense_categories.name_ar'
                        : 'expense_categories.name_en',
                    $this->direction
                )
                ->orderBy('expenses.id', 'desc');
        }

        return $query
            ->orderBy($this->sort, $this->direction)
            ->orderBy('id', 'desc');
    }

    /**
     * What every matching expense adds up to, as an exact decimal string.
     *
     * Summed by the database and carried through Money like every other
     * figure in the system — the footer of a filtered table is not the
     * place to start adding floats together.
     */
    public function total(): string
    {
        return Money::of($this->builder()->sum('amount'));
    }

    public function count(): int
    {
        return $this->builder()->count();
    }

    /**
     * Whether anything but the period is narrowing the result down.
     *
     * The period is not counted: there is always one in force, and the
     * default month is not something a reader needs offering to clear.
     */
    public function narrowed(): bool
    {
        return $this->search !== ''
            || $this->categoryId !== null
            || $this->method !== null
            || $this->beneficiary !== ''
            || $this->amountFrom !== null
            || $this->amountTo !== null
            || ($this->range->preset === DatePreset::Custom && ! $this->range->isUnbounded());
    }

    /**
     * The period these filters cover.
     *
     * The presets are the ones the table offers, which is the dashboard's
     * list plus "all time" — a table somebody is about to export is a
     * place where "everything ever recorded" is a reasonable thing to ask
     * for, and the dashboard's own reader (DateRange::fromQuery) is right
     * to refuse it. A custom period with neither end means the same
     * thing, which is why it does not fall back to this month here.
     */
    private static function period(string $preset, string $from, string $to): DateRange
    {
        $chosen = DatePreset::tryFrom($preset);

        if ($chosen === null || ! in_array($chosen, self::presets(), true)) {
            $chosen = DatePreset::ThisMonth;
        }

        if ($chosen !== DatePreset::Custom) {
            return DateRange::preset($chosen);
        }

        $start = self::day($from);
        $end = self::day($to);

        if ($start === null && $end === null) {
            return DateRange::unbounded();
        }

        if ($start !== null && $end !== null) {
            return DateRange::custom($start, $end);
        }

        // One end given is read as open at the other, which is what
        // "since March" means.
        return new DateRange($start, $end, DatePreset::Custom);
    }

    /**
     * @return list<DatePreset>
     */
    private static function presets(): array
    {
        return [...DatePreset::filters(), DatePreset::AllTime];
    }

    /**
     * A date typed into the query string, or null if it is not one.
     */
    private static function day(string $value): ?Carbon
    {
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * An amount typed into a filter box, or null if it is not a number.
     */
    private static function amount(string $value): ?string
    {
        return is_numeric($value) ? Money::of($value) : null;
    }
}
