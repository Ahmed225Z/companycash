<?php

namespace App\Support;

use App\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * System settings, stored one row per key and read through a single cached
 * map. Every key the system understands has a default here, so a fresh
 * installation works before anything has been saved.
 */
class Settings
{
    public const CACHE_KEY = 'settings.map';

    /**
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'company_name' => 'Xtreme',
        'company_logo' => null,

        'default_currency' => 'EGP',
        'default_locale' => 'ar',
        'default_theme' => 'system',
        // How digits are drawn, and whether a date carries its Hijri twin.
        // Both are display only: nothing stored changes shape with them.
        'numerals' => Format::LATIN,
        'show_hijri' => false,

        'fiscal_year_start_month' => 1,
        // No global ceiling until someone sets one.
        'global_monthly_max' => null,
        // Share of a limit that triggers the "approaching the limit" warning.
        'warn_threshold_percent' => 80,
    ];

    /**
     * @var array<string, string>
     */
    public const GROUPS = [
        'company_name' => 'general',
        'company_logo' => 'general',

        'default_currency' => 'localisation',
        'default_locale' => 'localisation',
        'default_theme' => 'localisation',
        'numerals' => 'localisation',
        'show_hijri' => 'localisation',

        'fiscal_year_start_month' => 'finance',
        'global_monthly_max' => 'finance',
        'warn_threshold_percent' => 'finance',
    ];

    /** A line of writing. */
    public const TEXT = 'text';

    /** A file, kept on the disk with only its path stored here. */
    public const IMAGE = 'image';

    /** One of a closed list the screen puts in a select. */
    public const CHOICE = 'choice';

    /** On or off. */
    public const FLAG = 'flag';

    /** An amount, or nothing at all. */
    public const MONEY = 'money';

    /** A share of something, 1 to 100. */
    public const PERCENT = 'percent';

    /**
     * What kind of value each key holds.
     *
     * This is about the setting and not about the screen: it says what
     * may be stored, which is what decides what a form has to ask for.
     * The screen reads it rather than keeping a list of its own, so a
     * setting added here turns up on the screen with the right control
     * and no second edit (D-068).
     *
     * @var array<string, string>
     */
    public const KINDS = [
        'company_name' => self::TEXT,
        'company_logo' => self::IMAGE,

        'default_currency' => self::CHOICE,
        'default_locale' => self::CHOICE,
        'default_theme' => self::CHOICE,
        'numerals' => self::CHOICE,
        'show_hijri' => self::FLAG,

        'fiscal_year_start_month' => self::CHOICE,
        'global_monthly_max' => self::MONEY,
        'warn_threshold_percent' => self::PERCENT,
    ];

    /**
     * What may be stored under each key.
     *
     * Here rather than on the screen for the same reason as the kinds:
     * a language this system does not speak is not a language whoever
     * typed it, and the screen is only one of the ways a value can
     * arrive — the theme switch in the topbar writes one of these keys
     * too, and the seeder writes all ten.
     *
     * The logo is not among them: what is checked there is the file, not
     * the path that comes out of storing it (see the screen).
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:120'],
            'default_currency' => ['required', 'string', 'in:'.implode(',', self::currencies())],
            'default_locale' => ['required', 'string', 'in:'.implode(',', Locale::supported())],
            'default_theme' => ['required', 'string', 'in:'.implode(',', ThemeController::CHOICES)],
            'numerals' => ['required', 'string', 'in:'.Format::LATIN.','.Format::ARABIC],
            'show_hijri' => ['boolean'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
            'global_monthly_max' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'warn_threshold_percent' => ['required', 'integer', 'between:1,100'],
        ];
    }

    /**
     * The currencies this system has a name for.
     *
     * Named currencies are the offer rather than every ISO code there is:
     * Format falls back to the code for one nobody has named, and a
     * select of two hundred codes is not a choice anybody makes well.
     *
     * @return list<string>
     */
    public static function currencies(): array
    {
        /** @var array<string, string> $named */
        $named = (array) __('common.currency');

        return array_keys($named);
    }

    /**
     * Read a setting, falling back to its documented default, then to the
     * caller's own fallback for keys the system does not know about.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $stored = static::all();

        if (array_key_exists($key, $stored)) {
            return $stored[$key];
        }

        return self::DEFAULTS[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $now = now();

        DB::table('settings')->upsert(
            [[
                'key' => $key,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'group' => self::GROUPS[$key] ?? 'general',
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['key'],
            ['value', 'group', 'updated_at'],
        );

        static::flush();
    }

    /**
     * Drop a stored value so the key goes back to its default.
     */
    public static function forget(string $key): void
    {
        DB::table('settings')->where('key', $key)->delete();

        static::flush();
    }

    /**
     * Every known setting with its effective value.
     *
     * @return array<string, mixed>
     */
    public static function effective(): array
    {
        return array_merge(self::DEFAULTS, static::all());
    }

    /**
     * Only the values that have actually been stored.
     *
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        /*
         * Held for the request as well as cached. Every amount and every
         * date on a page comes through Format, and Format asks for the
         * currency, the numerals and the Hijri setting one figure at a
         * time -- so on the database cache store this single map was
         * being read from the `cache` table a couple of thousand times
         * per dashboard (D-070). The memo makes it once.
         */
        return Memo::once(self::CACHE_KEY, fn () => Cache::rememberForever(
            self::CACHE_KEY,
            fn () => DB::table('settings')
                ->pluck('value', 'key')
                ->map(fn (?string $value) => $value === null ? null : json_decode($value, true))
                ->all(),
        ));
    }

    public static function flush(): void
    {
        Memo::forget(self::CACHE_KEY);

        Cache::forget(self::CACHE_KEY);
    }
}
