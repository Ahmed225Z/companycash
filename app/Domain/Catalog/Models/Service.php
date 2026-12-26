<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\NetRule;
use App\Domain\Organization\Models\Department;
use App\Domain\Settings\Timeline;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Something the company sells: Development, SMM, SEM, Hosting, Identity,
 * Media Production.
 *
 * One income movement is one service (§6). That is the rule the whole
 * income side is shaped by — a client who paid for two services is two
 * movements — and it is what makes "what does SMM bring in?" a sum over a
 * column rather than an interpretation of a description.
 *
 * A service names the department that delivers it, which is how §10 reads
 * a profit per team: the income arrives through the service, the salaries
 * and the direct spending arrive through the department, and the two meet
 * on this row.
 *
 * The tax on its revenue is §6-أ's "tax on revenue" — zero for every
 * service until somebody sets it. It is no longer a column: a rate with
 * one value is a rate with one date, and a report on last March would be
 * read with this March's figure. It is a timeline now (P12.8), asked
 * about a day — `taxOnRevenueOn()` for one service and `taxRatesOn()` for
 * a report asking about all of them at once — and the figure it produces
 * is stored on the movement itself (P12.9), so a rate that moves never
 * moves a number already computed.
 *
 * How a cost on it becomes a cost in pounds is `net_rule` (P12.9):
 * §6-أ's cost equation, on the row rather than in the engine, because the
 * specification says the rules are default and edited rather than
 * written. What the multipliers are is still a company-wide rate with a
 * date of effect — the rule says only whether they apply.
 *
 * @property-read string $name
 */
class Service extends Model
{
    /**
     * The dated rate this row owns, by the name the timeline keeps it
     * under — §12's own column name, kept so a reader of the trail or the
     * table sees the word the specification uses.
     */
    public const TAX_ON_REVENUE = 'tax_on_revenue_rate';

    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'department_id',
        'net_rule',
        'is_recurring',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'net_rule' => NetRule::class,
            'is_recurring' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The name in the language being read, falling back to the other one
     * so a half-translated service never renders blank.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $preferred = app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;

            return (string) ($preferred ?: $this->name_ar ?: $this->name_en ?: '');
        });
    }

    /**
     * The tax on this service's revenue on a given day: §6-أ's figure,
     * and zero where nobody has set one.
     */
    public function taxOnRevenueOn(DateTimeInterface|string|null $on = null): string
    {
        return Timeline::rateOn(self::TAX_ON_REVENUE, $this, $on, '0') ?? '0.00';
    }

    /**
     * The same figure for many services on one day, in one query — the
     * shape a report needs (P14.4), the same reading as
     * Employee::departmentIdsOn.
     *
     * @param  list<int>  $ids
     * @return array<int, string> service id => rate, services with no line left out
     */
    public static function taxRatesOn(array $ids, DateTimeInterface|string|null $on = null): array
    {
        return array_filter(Timeline::ratesOn(
            self::TAX_ON_REVENUE,
            'service',
            $ids,
            $on,
        ), fn (?string $rate) => $rate !== null);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The kinds of direct cost that belong to this service (§5).
     */
    public function costTypes(): BelongsToMany
    {
        return $this->belongsToMany(DirectCostType::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy(app()->getLocale() === 'ar' ? 'name_ar' : 'name_en');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * The list a form offers, in the order the services are read in.
     *
     * A service the company stopped offering leaves the choices and stays
     * on the movements already filed under it; `$keep` puts it back for
     * the form editing one of them — the same reading as
     * Account::options().
     *
     * @return array<int, string>
     */
    public static function options(int|self|null $keep = null): array
    {
        $keep = $keep instanceof self ? $keep->getKey() : $keep;

        return static::query()
            ->where(fn (Builder $query) => $query
                ->where('is_active', true)
                ->when($keep !== null, fn (Builder $query) => $query->orWhere('id', $keep))
            )
            ->ordered()
            ->get()
            ->mapWithKeys(fn (self $service) => [$service->getKey() => $service->name])
            ->all();
    }
}
