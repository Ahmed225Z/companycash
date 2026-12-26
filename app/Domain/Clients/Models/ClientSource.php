<?php

namespace App\Domain\Clients\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where a client came from: Facebook, Google, LinkedIn, Yellow Pages, a
 * referral, somebody's network, the company's own site.
 *
 * A table rather than free text for one reason, and it is the report in
 * §10: the cost of a channel divided by the clients it brought in. Three
 * spellings of "Facebook" are three channels in that division, and three
 * wrong answers.
 *
 * The eight rows arrive with the schema (see the P12.6 migration) because
 * the clients table points at them. Nothing here writes a row: the
 * actions in App\Domain\Clients\Actions are the way in.
 *
 * @property-read string $name
 */
class ClientSource extends Model
{
    protected $fillable = [
        'slug',
        'name_ar',
        'name_en',
        'expense_category_id',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * The name in the language being read, falling back to the other one
     * so a half-translated row never renders blank — the same reading as
     * the department and the account.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $preferred = app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;

            return (string) ($preferred ?: $this->name_ar ?: $this->name_en ?: '');
        });
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class, 'source_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy(app()->getLocale() === 'ar' ? 'name_ar' : 'name_en');
    }

    /**
     * The list the client form offers, in the order they are read in.
     *
     * A switched-off channel is left out and stays on the clients already
     * filed under it. `$keep` puts one back, so the form editing a client
     * who came from a channel the company has since dropped still shows
     * what it says — the same reading as Account::options().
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
            ->mapWithKeys(fn (self $source) => [$source->getKey() => $source->name])
            ->all();
    }
}
