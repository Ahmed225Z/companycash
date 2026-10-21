<?php

namespace App\Support;

/**
 * The two languages the system speaks, and what follows from each.
 *
 * Direction is a property of the language, not a separate switch: there is
 * no state in which the interface is Arabic and reads left to right. Every
 * layout asks here rather than comparing against 'ar' itself, so adding a
 * third language is one line in this file.
 */
class Locale
{
    /**
     * @var array<string, string>
     */
    public const DIRECTIONS = [
        'ar' => 'rtl',
        'en' => 'ltr',
    ];

    /**
     * @return array<int, string>
     */
    public static function supported(): array
    {
        return array_keys(self::DIRECTIONS);
    }

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::DIRECTIONS);
    }

    public static function direction(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return self::DIRECTIONS[$locale] ?? 'ltr';
    }

    public static function isRtl(?string $locale = null): bool
    {
        return self::direction($locale) === 'rtl';
    }

    /**
     * The value for the <html lang> attribute: a BCP 47 tag, so a locale
     * stored as ar_EG would still be announced correctly.
     */
    public static function tag(?string $locale = null): string
    {
        return str_replace('_', '-', $locale ?? app()->getLocale());
    }
}
