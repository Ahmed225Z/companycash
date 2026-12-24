<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use IntlDateFormatter;
use NumberFormatter;

/**
 * How a figure or a date is written down.
 *
 * Every amount, percentage and date the system shows comes through here,
 * so the answer to "what does 12500 look like on screen" is in one file
 * rather than scattered across the views. A screen that formats its own
 * money drifts: one page says `12,500.00 ج.م`, the next `12500 EGP`, and
 * the Arabic numerals setting reaches neither.
 *
 * Three things vary, and they vary independently:
 *
 * the **language** decides the words and the order — Arabic writes the
 * amount then the unit, English writes the code then the amount, and the
 * month is أكتوبر or October;
 *
 * the **numerals** setting decides the shape of the digits (0123 or ٠١٢٣)
 * and nothing else — it is a display choice, and no stored value changes;
 *
 * the **hijri** setting decides whether a date carries its Islamic twin
 * beside it. Beside, never instead: the Gregorian date is the one every
 * record is filed under.
 */
class Format
{
    public const LATIN = 'latin';

    public const ARABIC = 'arabic';

    /**
     * Where the currency sits relative to the amount.
     *
     * This is grammar, not vocabulary, so it lives here rather than in the
     * language files: a line reading ':amount :currency' carries no Arabic
     * in it to translate, and the translation guard would rightly call it
     * an untranslated string. The unit itself — ج.م against EGP — is
     * vocabulary and does live there.
     */
    private const MONEY_ORDER = [
        'ar' => ':amount :currency',
        'en' => ':currency :amount',
    ];

    /**
     * ICU patterns rather than ICU's own date styles.
     *
     * Left to itself, `ar` writes a medium date as 20/10/2026 wrapped in
     * direction marks while `en` writes Oct 20, 2026 — the same style in
     * two different shapes. Naming the pattern gives both languages the
     * same structure and lets each supply its own month name.
     */
    private const DATE_PATTERNS = [
        'short' => 'd/M/y',
        'medium' => 'd MMM y',
        'long' => 'd MMMM y',
        'month' => 'MMMM y',
        'month_short' => 'MMM',
        'datetime' => 'd MMM y · HH:mm',
    ];

    private const HIJRI_PATTERN = 'd MMMM y G';

    /**
     * Languages that can wear Arabic-Indic digits.
     *
     * ٠١٢٣ belongs to Arabic script; the same digits in an English
     * sentence are not a preference, they are a bug. So the setting is
     * honoured on an Arabic page and ignored on an English one.
     */
    private const ARABIC_NUMERAL_LOCALES = ['ar'];

    private const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    /**
     * Below this a figure is short enough to read in full.
     *
     * 1,234 abbreviated to 1.2K buys four characters and loses the figure;
     * 482,310 abbreviated to 482.3K buys the card a readable headline. The
     * line sits where the saving starts to pay for itself.
     */
    public const COMPACT_FROM = 10000;

    /**
     * An amount with its currency: `12,500.00 ج.م` · `EGP 12,500.00`.
     */
    public static function money(int|float|string|null $amount, ?string $currency = null): string
    {
        return self::withCurrency(self::number($amount, Money::SCALE), $currency);
    }

    /**
     * The same amount shortened for a card: `12.5 ألف ج.م` · `EGP 12.5K`.
     *
     * Whatever shows this is responsible for putting the full figure
     * within reach — a tooltip on the card, the row in the table beneath.
     */
    public static function moneyCompact(int|float|string|null $amount, ?string $currency = null): string
    {
        return self::withCurrency(self::compact($amount, Money::SCALE), $currency);
    }

    /**
     * What this currency is called in the language being read, falling
     * back to its ISO code for a currency nobody has named yet.
     */
    public static function currencySymbol(?string $currency = null): string
    {
        $code = $currency ?: (string) Settings::get('default_currency');
        $key = 'common.currency.'.$code;

        return Lang::has($key) ? (string) __($key) : $code;
    }

    /**
     * The currencies this system knows, as a <select> reads them.
     *
     * One owner for the pairing of a code with its name, because three
     * screens ask for it now — a client's usual currency, a recorded
     * exchange rate, and the income movement in P12.10 — and a list
     * assembled per screen is a list that stops agreeing.
     *
     * @return array<string, string>
     */
    public static function currencyOptions(): array
    {
        $options = [];

        foreach (Settings::currencies() as $code) {
            $options[$code] = self::currencySymbol($code).' — '.$code;
        }

        return $options;
    }

    /**
     * A grouped figure: 1234.5 with two decimals is `1,234.50`.
     *
     * The separators stay Latin in both languages. Only the digits follow
     * the numerals setting — swapping the decimal point for ٫ as well
     * would make an amount unreadable to the readers of Arabic who write
     * figures the Western way, which in a finance screen is most of them.
     */
    public static function number(int|float|string|null $value, int $decimals = 0): string
    {
        $formatter = new NumberFormatter('en_US', NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

        return self::digits((string) $formatter->format(self::toFloat($value)));
    }

    public static function percent(int|float|string|null $value, int $decimals = 1): string
    {
        return self::number($value, $decimals).'%';
    }

    /**
     * A large figure shortened to one decimal: `12.5K`, `1.2M`, `1M`.
     *
     * Anything under the threshold is returned in full, with the decimals
     * the caller asked for — so a count stays a count and an amount keeps
     * its piastres.
     */
    public static function compact(int|float|string|null $value, int $decimals = 0): string
    {
        $number = self::toFloat($value);

        if (abs($number) < self::COMPACT_FROM) {
            return self::number($number, $decimals);
        }

        foreach (['billion' => 1e9, 'million' => 1e6, 'thousand' => 1e3] as $unit => $size) {
            if (abs($number) < $size) {
                continue;
            }

            $scaled = round($number / $size, 1);

            return (string) __('common.units.'.$unit, [
                // 1.0M reads as 1M: the decimal is there to add precision,
                // not to take up room when it has none to add.
                'value' => self::number($scaled, floor($scaled) === $scaled ? 0 : 1),
            ]);
        }

        return self::number($number, $decimals);
    }

    /**
     * A date in the language being read, with the Hijri date beside it
     * when the system is set to show one.
     */
    public static function date(DateTimeInterface|string|null $value, string $style = 'medium'): string
    {
        $date = self::toDate($value);

        if ($date === null) {
            return '';
        }

        $gregorian = self::icu($date, self::DATE_PATTERNS[$style] ?? self::DATE_PATTERNS['medium']);

        if (! self::showsHijri()) {
            return $gregorian;
        }

        return $gregorian.' ('.self::icu($date, self::HIJRI_PATTERN, hijri: true).')';
    }

    /**
     * A date with its time. No Hijri twin here: a timestamp is read to
     * place an edit in the day, and two calendars would bury the clock.
     */
    public static function dateTime(DateTimeInterface|string|null $value): string
    {
        $date = self::toDate($value);

        return $date === null ? '' : self::icu($date, self::DATE_PATTERNS['datetime']);
    }

    /**
     * `أكتوبر 2026` · `October 2026` — the label a monthly series wants.
     */
    public static function monthYear(DateTimeInterface|string|null $value): string
    {
        $date = self::toDate($value);

        return $date === null ? '' : self::icu($date, self::DATE_PATTERNS['month']);
    }

    /**
     * `أكتوبر` · `Oct` — the month on its own.
     *
     * The label a calendar's column wants, where the year is already in
     * the subtitle above it and a square is twelve pixels wide. It does
     * not go through date(): a Hijri twin in brackets is a sentence, not
     * a column heading.
     */
    public static function monthShort(DateTimeInterface|string|null $value): string
    {
        $date = self::toDate($value);

        return $date === null ? '' : self::icu($date, self::DATE_PATTERNS['month_short']);
    }

    /**
     * Put the digits of a finished string into the shape the system is set
     * to show. Public so anything already holding formatted text — a chart
     * label built elsewhere, a figure inside a sentence — can pass through
     * the same gate instead of inventing a second one.
     */
    public static function digits(string $text): string
    {
        if (! self::usesArabicNumerals()) {
            return $text;
        }

        return strtr($text, array_combine(str_split('0123456789'), self::ARABIC_DIGITS));
    }

    public static function usesArabicNumerals(): bool
    {
        return Settings::get('numerals') === self::ARABIC
            && in_array(app()->getLocale(), self::ARABIC_NUMERAL_LOCALES, true);
    }

    public static function showsHijri(): bool
    {
        return (bool) Settings::get('show_hijri');
    }

    private static function withCurrency(string $amount, ?string $currency): string
    {
        $order = self::MONEY_ORDER[app()->getLocale()] ?? ':currency :amount';

        return strtr($order, [
            ':amount' => $amount,
            ':currency' => self::currencySymbol($currency),
        ]);
    }

    /**
     * Run a date through ICU in the current language.
     *
     * ICU is handed the wall clock, not the instant. A spent_at of
     * 2026-10-21 is a calendar date — the day somebody wrote on a receipt
     * — and converting it between zones on the way to the screen can only
     * move it off that day. It can and does: ICU ships its own copy of
     * the timezone database, and where that copy disagrees with PHP's
     * about a DST rule (Egypt's, reinstated in 2023, among them) the same
     * instant renders a day early. Reading the fields and formatting them
     * in UTC takes the question away entirely.
     *
     * The digits are asked for in Latin whatever the calendar, because the
     * numerals setting — not the locale — has the last word on their
     * shape, and it gets it in one place: `digits()`.
     */
    private static function icu(DateTimeInterface $date, string $pattern, bool $hijri = false): string
    {
        $keywords = ['numbers=latn'];

        if ($hijri) {
            $keywords[] = 'calendar=islamic-umalqura';
        }

        $formatter = new IntlDateFormatter(
            app()->getLocale().'@'.implode(';', $keywords),
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            'UTC',
            $hijri ? IntlDateFormatter::TRADITIONAL : IntlDateFormatter::GREGORIAN,
            $pattern,
        );

        $wallClock = new DateTimeImmutable($date->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));

        return self::digits((string) $formatter->format($wallClock));
    }

    private static function toDate(DateTimeInterface|string|null $value): ?DateTimeInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof DateTimeInterface ? $value : Carbon::parse($value);
    }

    /**
     * Amounts travel as exact strings (see Money) and arrive here only to
     * be looked at, so this is the one place a float is safe: nothing is
     * computed from it afterwards.
     */
    private static function toFloat(int|float|string|null $value): float
    {
        return $value === null ? 0.0 : (float) $value;
    }
}
