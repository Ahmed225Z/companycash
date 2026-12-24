<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Models\Account;
use App\Support\ActivityLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Adds an account.
 *
 * What the specification means by "a row per bank account" (§3-5): the
 * five the system arrives with are a starting point, not the list.
 *
 * `is_default` is not among the fields — a new account does not get to
 * declare itself the one everything falls back to. That is its own
 * action, because it is a change to an existing row as much as to this
 * one (SetDefaultAccount).
 */
class CreateAccount
{
    public const FIELDS = ['name_ar', 'name_en', 'slug', 'type', 'is_active', 'sort_order'];

    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): Account
    {
        $attributes = Arr::only($attributes, self::FIELDS);
        $attributes['slug'] = $this->slug($attributes);
        $attributes['is_active'] = (bool) ($attributes['is_active'] ?? true);

        $account = new Account($attributes);
        $account->save();

        $this->log->record('created', $account, $this->log->arriving($account));

        return $account;
    }

    /**
     * A slug from the English name, or from the Arabic one, kept adding
     * to until it is free — the same reading as a category's (D-022).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function slug(array $attributes): string
    {
        $base = Str::slug((string) ($attributes['slug'] ?? $attributes['name_en'] ?? $attributes['name_ar'] ?? ''));
        $base = $base === '' ? 'account' : $base;

        $slug = $base;
        $suffix = 2;

        while (Account::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
