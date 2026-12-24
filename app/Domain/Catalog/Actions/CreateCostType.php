<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\DirectCostType;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Adds a kind of direct cost.
 *
 * The services it belongs to are saved with it, because that pairing is
 * what the income form reads to decide what to offer (section 5). An
 * empty list is a deliberate answer and not a missing one: a type tied to
 * no service is offered on every service, which is what "other" means.
 */
class CreateCostType
{
    public const FIELDS = ['name_ar', 'name_en', 'is_active', 'sort_order'];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $services
     */
    public function handle(array $attributes, array $services = []): DirectCostType
    {
        $fields = Arr::only($attributes, self::FIELDS);
        $fields['slug'] = $this->slug($fields);
        $fields['is_active'] = (bool) ($fields['is_active'] ?? true);

        $type = new DirectCostType($fields);
        $type->save();

        $type->services()->sync($services);

        $this->log->record('created', $type, $this->log->arriving($type));

        return $type;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function slug(array $attributes): string
    {
        $base = Str::slug((string) ($attributes['name_en'] ?? $attributes['name_ar'] ?? ''));
        $base = $base === '' ? 'cost-type' : $base;

        $slug = $base;
        $suffix = 2;

        while (DirectCostType::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
