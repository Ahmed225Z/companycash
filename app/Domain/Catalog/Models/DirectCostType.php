<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A kind of cost that belongs to one client rather than to the company:
 * ad spend, a domain, a server, an outside photographer, a freelancer,
 * printing.
 *
 * §2's first principle is the question these answer. "Does this cost
 * belong to a particular client?" — if it does, it is a line inside the
 * income movement and is never part of the company's own spending (§2
 * principle 3), and this is the closed list of what such a line can be.
 *
 * Each type names the services it belongs to, so the form recording an
 * SMM movement offers ad spend and not printing. A type with no service
 * at all is offered everywhere, which is what "other" means and why it
 * ships with none (D-078).
 *
 * @property-read string $name
 */
class DirectCostType extends Model
{
    protected $fillable = [
        'slug',
        'name_ar',
        'name_en',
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
     * The name in the language being read, falling back to the other one.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $preferred = app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;

            return (string) ($preferred ?: $this->name_ar ?: $this->name_en ?: '');
        });
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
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
     * The types a movement on this service may carry.
     *
     * A type tied to no service at all belongs to every one of them: that
     * is the row that means "something nobody listed", and leaving it out
     * of a service's list would be leaving out the only answer for a cost
     * the list does not name.
     */
    public function scopeForService(Builder $query, int $service): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereHas('services', fn (Builder $services) => $services->whereKey($service))
            ->orWhereDoesntHave('services')
        );
    }
}
