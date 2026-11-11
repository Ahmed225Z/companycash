<?php

namespace App\Exports;

/**
 * One column of a sheet: a stable key, a heading, and what kind of value
 * sits under it.
 *
 * The key is for the machines. It never changes with the language, so the
 * import in P8.4 can recognise a column whatever a heading says, and the
 * round-trip in P8.5 has something to match on.
 *
 * The type is for the writers. A cell is handed over as it is kept — a
 * date as `2026-10-28`, an amount as `1200.00` — and each writer decides
 * what to do with it: the workbook turns it into a real date and a real
 * number with a currency format, and the CSV writes it out as it stands.
 * Nothing in a sheet is pre-formatted for a reader, which is why the same
 * sheet can be both the document and the data.
 */
final readonly class Column
{
    public const TEXT = 'text';

    public const NUMBER = 'number';

    public const MONEY = 'money';

    public const DATE = 'date';

    public const PERCENT = 'percent';

    public function __construct(
        public string $key,
        public string $label,
        public string $type = self::TEXT,
    ) {}

    public static function text(string $key, string $label): self
    {
        return new self($key, $label, self::TEXT);
    }

    public static function money(string $key, string $label): self
    {
        return new self($key, $label, self::MONEY);
    }

    public static function number(string $key, string $label): self
    {
        return new self($key, $label, self::NUMBER);
    }

    public static function date(string $key, string $label): self
    {
        return new self($key, $label, self::DATE);
    }

    public static function percent(string $key, string $label): self
    {
        return new self($key, $label, self::PERCENT);
    }
}
