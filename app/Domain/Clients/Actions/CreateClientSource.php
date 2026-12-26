<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Models\ClientSource;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Adds a channel clients come from.
 *
 * The eight the specification names arrive with the schema; this is the
 * ninth, because a company that starts advertising somewhere new has to
 * be able to say so without a deployment — and because the channel report
 * in section 10 divides spending by the clients a channel brought in,
 * which only works if the channel is a row rather than a typed word.
 */
class CreateClientSource
{
    public const FIELDS = ['name_ar', 'name_en', 'expense_category_id', 'is_active', 'sort_order'];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): ClientSource
    {
        $attributes = Arr::only($attributes, self::FIELDS);
        $attributes['slug'] = $this->slug($attributes);
        $attributes['is_active'] = (bool) ($attributes['is_active'] ?? true);

        $source = new ClientSource($attributes);
        $source->save();

        $this->log->record('created', $source, $this->log->arriving($source));

        return $source;
    }

    /**
     * A slug from the English name, or from the Arabic one, kept adding
     * to until it is free — the same reading as a category's (D-022).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function slug(array $attributes): string
    {
        $base = Str::slug((string) ($attributes['name_en'] ?? $attributes['name_ar'] ?? ''));
        $base = $base === '' ? 'source' : $base;

        $slug = $base;
        $suffix = 2;

        while (ClientSource::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
