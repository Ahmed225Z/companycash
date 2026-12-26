<?php

namespace App\Domain\Treasury\Models;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Treasury\Enums\AccountType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place the company's money sits: the safe, a bank account, the card,
 * the wallet, InstaPay.
 *
 * This replaced the payment method an expense used to carry (§3-5). The
 * difference is not a rename: a method describes an action and an account
 * is a thing with a balance, so "how much is in the safe?" — the question
 * §10 asks — becomes a sum over the movements that name this row.
 *
 * It sits outside the Expenses domain on purpose, like the department. An
 * expense names an account, and so will every income movement (§6), every
 * direct cost line under one, and every capital movement in P13. The list
 * belongs to the company, not to its spending.
 *
 * Nothing here creates or deletes a row: the actions in
 * App\Domain\Treasury\Actions are the only way in, which is what keeps
 * the trail complete and the two refusals in one place.
 *
 * @property-read string $name
 */
class Account extends Model
{
    /**
     * The words the payment method column used to store, and the account
     * each one became.
     *
     * Here for one reason: a spreadsheet this system exported before
     * P12.5 says "Cash" or "تحويل بنكي" in its account column, and a file
     * this system wrote has to be a file this system can read (D-056).
     * The importer offers these alongside each account's real names.
     *
     * Keyed by slug, so an installation that renamed "خزنة" keeps the
     * mapping and one that deleted the row simply stops offering it. The
     * migration froze its own copy of the same map — on purpose, so that
     * editing this list cannot change what already happened.
     *
     * @var array<string, list<string>>
     */
    public const LEGACY_METHODS = [
        'cash' => ['cash', 'نقدي'],
        'bank' => ['bank', 'تحويل بنكي', 'بنك'],
        'card' => ['card', 'بطاقة'],
        'wallet' => ['wallet', 'محفظة إلكترونية'],
    ];

    protected $fillable = [
        'slug',
        'name_ar',
        'name_en',
        'type',
        'is_default',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The name in the language being read, falling back to the other one
     * so a half-translated account never renders blank — the same reading
     * as the category and the department.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $preferred = app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;

            return (string) ($preferred ?: $this->name_ar ?: $this->name_en ?: '');
        });
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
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
     * Where money goes out of when nobody says where.
     *
     * The answer the system gives rather than a question it asks: the
     * import with an empty cell, the restore of a file from another
     * installation and CreateExpense itself all land here, which is what
     * makes "every expense names an account" true without any of them
     * having to think about it.
     *
     * Found by the flag and not by a slug or a name, so renaming it or
     * moving it to the bank changes nothing.
     */
    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->orderBy('id')->first();
    }

    /**
     * The list a form offers, in the order the accounts are read in.
     *
     * The same list the income movements choose from (§3-5: "the same
     * list is used in income"), which is the reason it is answered here
     * and not assembled inside a component.
     *
     * A switched-off account is left out of the choices and stays on the
     * expenses already filed against it, which is what switching one off
     * means. `$keep` puts one back: the drawer editing an expense paid
     * out of a bank account that has since closed has to be able to show
     * what it says, or saving the row would quietly move the money.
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
            ->mapWithKeys(fn (self $account) => [$account->getKey() => $account->name])
            ->all();
    }

    /**
     * Every account as the importer will accept it: its own names, and
     * the payment method words it inherited.
     *
     * Keyed by id as a string, because that is what Value::option hands
     * back and what the column needs.
     *
     * @return array<string, list<string>>
     */
    public static function importAliases(): array
    {
        $options = [];

        foreach (static::query()->ordered()->get() as $account) {
            $options[(string) $account->getKey()] = array_values(array_unique(array_merge(
                [$account->slug, $account->name_ar, $account->name_en],
                self::LEGACY_METHODS[$account->slug] ?? [],
            )));
        }

        return $options;
    }
}
