<?php

namespace App\Support;

use App\Domain\Settings\Actions\DeleteSettingValue;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Settings\Models\SettingLine;
use App\Domain\Settings\Timeline;
use App\Http\Controllers\ThemeController;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * System settings. Every key the system understands has a default here,
 * so a fresh installation works before anything has been saved.
 *
 * There are two kinds of setting, and the difference is a question of
 * whether the old answer still matters.
 *
 * Most of them are a value: the name of the company, the language a new
 * account starts in, the month the financial year opens. One row per key,
 * read through a single cached map, and the only answer anybody wants is
 * the current one.
 *
 * The rest are a timeline — the list in DATED — because §2's seventh
 * principle says every rate and every rule "has a date of effect so the
 * old calculations do not change". Those are kept in `settings_history`
 * and read by App\Domain\Settings\Timeline: asOf() is how a figure is
 * asked for about a day, and get() is the same question asked about
 * today. Both kinds are written through set(), so nothing that stores a
 * setting has to know which kind it was holding (D-080).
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

        /*
         * §6-أ's two multipliers, the figures the cost of advertising is
         * worked out with: the spend times (1 + VAT) times (1 + the extra
         * discount). Rates rather than integers — a tax that moves to
         * 14.5% is a tax, not a rounding problem — and strings, because
         * P12.9 multiplies with bcmath and a float that has been through
         * a form twice is not the figure anybody typed.
         */
        'vat_on_ad_spend_percent' => '14.00',
        'extra_discount_percent' => '3.00',

        /*
         * §7's approval: a movement above this figure waits for the
         * manager before it reaches the reports. Empty is how "every
         * movement goes straight in" is said — the specification calls
         * approval optional and says that with the setting off nothing
         * waits — so the figure it suggests (10,000) is on the field and
         * not in this default. App\Domain\Approvals\Services\Approval
         * reads it.
         */
        'approval_required_above' => null,
        // The expenses have a threshold of their own, on and off apart
        // from the income's (D-085).
        'expense_approval_required_above' => null,

        /*
         * How the shared expenses are spread over the teams when §10 asks
         * what a department cost (P14.4). By what each one brought in to
         * begin with, which is §10's own default. "Not at all" keeps the
         * shared department as a row of its own.
         */
        'shared_allocation_method' => self::SHARE_REVENUE,

        /*
         * §10-أ's alert thresholds: the figures the monthly dashboard
         * compares itself against (P14.10). They are settings and not
         * constants for the reason §2's seventh principle gives — and
         * dated, because "the payroll was within its share that month"
         * has to stay true about that month after the figure moves.
         */
        'alert_payroll_share_max' => 55,
        'alert_sales_share_max' => 8,
        'alert_shared_share_max' => 30,
        'alert_top_client_share_max' => 25,
        'alert_recurring_share_min' => 40,
        'alert_overdue_days' => 60,
        'alert_loss_months' => 2,
    ];

    /**
     * The settings that are a timeline and not a value.
     *
     * §2's seventh principle: every rate and every rule is edited from
     * the settings "and has a date of effect so the old calculations do
     * not change". These are the keys that reading means asking about a
     * date — Settings::asOf, and App\Domain\Settings\Timeline behind it —
     * and the ones the dated card on the settings screen draws instead of
     * the plain one.
     *
     * Two settings that look as though they belong here are deliberately
     * not: the global monthly ceiling and the warning threshold. Those are
     * the spending limits of P3, and the limits already have their dating
     * — `category_limit_overrides`, a row per category per period, with a
     * reason on it. Dating them a second way would be the two answers
     * this phase exists to prevent (D-080). The day the company wants the
     * company-wide ceiling dated as well, it is one line in this list.
     *
     * @var list<string>
     */
    public const DATED = [
        'vat_on_ad_spend_percent',
        'extra_discount_percent',
        'approval_required_above',
        'expense_approval_required_above',
        'shared_allocation_method',
        'alert_payroll_share_max',
        'alert_sales_share_max',
        'alert_shared_share_max',
        'alert_top_client_share_max',
        'alert_recurring_share_min',
        'alert_overdue_days',
        'alert_loss_months',
    ];

    /** The shared expenses stay in the shared department (§10, P12.3). */
    public const SHARE_NONE = 'none';

    /** Spread equally over the teams. */
    public const SHARE_EQUAL = 'equal';

    /** Spread in proportion to what each team brought in. */
    public const SHARE_REVENUE = 'revenue';

    /** Spread in proportion to how many people each team has. */
    public const SHARE_HEADCOUNT = 'headcount';

    /**
     * @var list<string>
     */
    public const ALLOCATIONS = [
        self::SHARE_NONE,
        self::SHARE_EQUAL,
        self::SHARE_REVENUE,
        self::SHARE_HEADCOUNT,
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

        'vat_on_ad_spend_percent' => 'tax',
        'extra_discount_percent' => 'tax',

        'approval_required_above' => 'policy',
        'expense_approval_required_above' => 'policy',
        'shared_allocation_method' => 'policy',

        'alert_payroll_share_max' => 'alerts',
        'alert_sales_share_max' => 'alerts',
        'alert_shared_share_max' => 'alerts',
        'alert_top_client_share_max' => 'alerts',
        'alert_recurring_share_min' => 'alerts',
        'alert_overdue_days' => 'alerts',
        'alert_loss_months' => 'alerts',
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
     * A rate: a percentage that may carry decimals, kept as a string.
     *
     * Apart from a percent because of what reads it. A threshold is a
     * whole number somebody compares against; a rate is multiplied by an
     * amount with bcmath (P12.9), and a float on that path is a figure
     * that rounds differently depending on where it has been.
     */
    public const RATE = 'rate';

    /** A plain count: days, months. */
    public const COUNT = 'count';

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

        'vat_on_ad_spend_percent' => self::RATE,
        'extra_discount_percent' => self::RATE,

        'approval_required_above' => self::MONEY,
        'expense_approval_required_above' => self::MONEY,
        'shared_allocation_method' => self::CHOICE,

        'alert_payroll_share_max' => self::PERCENT,
        'alert_sales_share_max' => self::PERCENT,
        'alert_shared_share_max' => self::PERCENT,
        'alert_top_client_share_max' => self::PERCENT,
        'alert_recurring_share_min' => self::PERCENT,
        'alert_overdue_days' => self::COUNT,
        'alert_loss_months' => self::COUNT,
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

            // A share of an amount, decimals allowed: 14, 14.5, 0.
            'vat_on_ad_spend_percent' => ['required', 'numeric', 'between:0,100'],
            'extra_discount_percent' => ['required', 'numeric', 'between:0,100'],

            // Empty is "no approval needed", as with the global ceiling.
            'approval_required_above' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'expense_approval_required_above' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999.99'],
            'shared_allocation_method' => ['required', 'string', 'in:'.implode(',', self::ALLOCATIONS)],

            'alert_payroll_share_max' => ['required', 'integer', 'between:1,100'],
            'alert_sales_share_max' => ['required', 'integer', 'between:1,100'],
            'alert_shared_share_max' => ['required', 'integer', 'between:1,100'],
            'alert_top_client_share_max' => ['required', 'integer', 'between:1,100'],
            'alert_recurring_share_min' => ['required', 'integer', 'between:1,100'],
            'alert_overdue_days' => ['required', 'integer', 'between:1,365'],
            'alert_loss_months' => ['required', 'integer', 'between:1,24'],
        ];
    }

    /**
     * The settings that are a single value: what the plain settings card
     * is drawn from.
     *
     * @return array<string, string>
     */
    public static function plain(): array
    {
        return array_diff_key(self::KINDS, array_flip(self::DATED));
    }

    /**
     * Their rules, for the same reason.
     *
     * @return array<string, list<mixed>>
     */
    public static function plainRules(): array
    {
        return array_diff_key(static::rules(), array_flip(self::DATED));
    }

    /**
     * One value on its way into storage, by the kind of thing it is.
     *
     * By kind and not by key, so a setting added to the list above is
     * stored the way its kind is stored and there is no second place to
     * remember — the same reading the screen is drawn by (D-068). A
     * string that has been through a form ("80", "14.5", "") is what
     * arrives here; what leaves is what the column and the readers expect.
     */
    public static function cast(string $key, mixed $value): mixed
    {
        return match (self::KINDS[$key] ?? self::TEXT) {
            self::RATE => number_format((float) $value, 2, '.', ''),
            self::PERCENT, self::COUNT => (int) $value,
            self::MONEY => $value === null || $value === '' ? null : Money::of($value),
            self::FLAG => (bool) $value,
            self::TEXT => trim((string) $value),
            default => $value,
        };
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
        // A dated setting has no single stored value to read: today is
        // just the date nobody named. Everything that asks for one of
        // these without saying when — a screen, a form, a default on a
        // new movement — is asking about today, and asking through the
        // same reading as a report about March (D-080).
        if (in_array($key, self::DATED, true)) {
            return static::asOf($key);
        }

        $stored = static::all();

        if (array_key_exists($key, $stored)) {
            return $stored[$key];
        }

        return self::DEFAULTS[$key] ?? $default;
    }

    /**
     * What a dated setting was on a day: the last value that had started
     * by then, or the documented default where none had.
     *
     * This is the method §15-4 is about. A movement in March asks about
     * March and is told March's figure, however many times the rate has
     * moved since — which is the only way the stored totals of a month
     * can still be defended a year later.
     */
    public static function asOf(string $key, DateTimeInterface|string|null $on = null): mixed
    {
        return Timeline::valueOn($key, null, $on, self::DEFAULTS[$key] ?? null);
    }

    /**
     * The same, as a rate: a string of two decimals for bcmath.
     */
    public static function rateAsOf(string $key, DateTimeInterface|string|null $on = null): ?string
    {
        $default = self::DEFAULTS[$key] ?? null;

        return Timeline::rateOn($key, null, $on, $default === null ? null : (string) $default);
    }

    /**
     * Set a dated setting from a day of the caller's choosing.
     *
     * The one way a date of effect is written, and the writer refuses a
     * key that has no timeline rather than inventing one for it (see
     * RecordSettingValue).
     */
    public static function setFrom(string $key, mixed $value, DateTimeInterface|string|null $from = null): void
    {
        app(RecordSettingValue::class)->handle($key, $value, $from);
    }

    /**
     * The whole timeline of one dated setting, newest first.
     *
     * @return EloquentCollection<int, SettingLine>
     */
    public static function history(string $key): EloquentCollection
    {
        return Timeline::lines($key);
    }

    public static function set(string $key, mixed $value): void
    {
        // A dated setting changes from a day, and a caller that does not
        // name one means today — the same reading as get(). Routed here
        // rather than refused, so every existing writer (the seeders, the
        // screens, the tests) goes on working and arrives in the one
        // place that writes a line.
        if (in_array($key, self::DATED, true)) {
            static::setFrom($key, $value);

            return;
        }

        $now = now();

        // Read before the write, for the trail below.
        $before = static::get($key);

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

        static::trail($key, $before, $value);
    }

    /**
     * Drop a stored value so the key goes back to its default.
     */
    public static function forget(string $key): void
    {
        $before = static::get($key);

        // A dated setting goes back to its default by losing its whole
        // timeline, line by line through the action — so each removal
        // leaves the trail line that says what the figure went back to.
        if (in_array($key, self::DATED, true)) {
            $remove = app(DeleteSettingValue::class);

            foreach (Timeline::lines($key) as $line) {
                $remove->handle($line);
            }

            return;
        }

        DB::table('settings')->where('key', $key)->delete();

        static::flush();

        // Back to the default is a change like any other, and the value
        // it went back to is the one worth recording.
        static::trail($key, $before, static::get($key));
    }

    /**
     * One line in the trail, when a setting actually moved.
     *
     * The settings are the one module with no rows of its own, so the
     * line is written against the module rather than against a record
     * (ActivityLogger::recordOn) and the key is the field that changed.
     *
     * This is also the only place that knows a setting changed at all:
     * every way in goes through set() and forget(), including the
     * appearance switch in the top bar — which in this system really does
     * write a setting for everybody rather than a preference of one
     * person's, so it really does leave a line. P12.8 is where the
     * settings are revisited, dates of effect and all.
     */
    protected static function trail(string $key, mixed $from, mixed $to): void
    {
        // Compared as they are stored: the screen hands over "80" where
        // the column holds 80, and that is not an edit.
        if (json_encode($from) === json_encode($to)) {
            return;
        }

        app(ActivityLogger::class)->recordOn(ActivityLogger::SETTINGS, 'updated', [
            $key => ['from' => $from, 'to' => $to],
        ]);
    }

    /**
     * Every known setting with its effective value.
     *
     * @return array<string, mixed>
     */
    public static function effective(): array
    {
        $values = array_merge(self::DEFAULTS, static::all());

        // The dated ones are not in the settings table at all: their
        // value today is the last line that has started.
        foreach (self::DATED as $key) {
            $values[$key] = static::asOf($key);
        }

        return $values;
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

        // The timeline is held the same way and read through the same
        // front door, so one flush clears both: a caller that has just
        // written a setting should not have to know which of the two
        // kinds it was.
        Timeline::flush();
    }
}
