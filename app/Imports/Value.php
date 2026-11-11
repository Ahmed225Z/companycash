<?php

namespace App\Imports;

use App\Support\Money;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * What a cell in somebody else's file means.
 *
 * This is the opposite direction from `App\Support\Format`, and that is
 * why it is a second class rather than four more methods on that one.
 * Format owns every figure and date the system *shows*: one house style,
 * decided there and written everywhere. This owns every figure and date
 * the system is *handed*, and there is no house style to it at all — the
 * file was written by an accountant in Excel, by another system's export,
 * or by somebody typing into Google Sheets, and all three write the same
 * day three different ways (D-056).
 *
 * So it is deliberately generous on the way in and exact on the way out:
 * Arabic-Indic digits, a comma every three places, a currency symbol
 * glued to the number and four spellings of the same date all come in,
 * and what leaves is a `Y-m-d` string and a two-decimal amount — the
 * shapes the tables keep. Anything it cannot read becomes null, and the
 * row it came from is the one that says so.
 */
final class Value
{
    /**
     * Digits as the rest of the world writes them.
     *
     * Arabic-Indic first, then the Persian set: a file typed on an Arabic
     * keyboard carries the first, and one that came through a Persian or
     * Urdu locale carries the second. Both mean the same ten digits.
     */
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        // The Arabic decimal separator, and the thousands separator that
        // is not a separator once the number is read.
        '٫' => '.', '٬' => '',
    ];

    /**
     * The date spellings this reads, day before month.
     *
     * `Y-m-d` first because it is what this system writes, so a file that
     * came out of it goes back in unchanged. The rest are day-first on
     * purpose: 03/04 is the third of April everywhere this is used, and a
     * guess that silently read it as the fourth of March would put the
     * money in the wrong month without ever being wrong out loud.
     */
    private const DATE_FORMATS = ['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'd/m/y'];

    /** Beyond this an integer is not a date Excel could have written. */
    private const MAX_SERIAL = 100000;

    /**
     * A cell as text: trimmed, with its invisible passengers removed.
     *
     * The byte-order mark, the non-breaking space and the bidirectional
     * marks all travel inside exported cells and none of them is a
     * character anybody typed. An empty cell reads as null and not as '' —
     * the columns it fills are nullable, and an empty string is a value.
     */
    public static function text(mixed $value): ?string
    {
        if ($value === null || is_bool($value) || is_array($value)) {
            return null;
        }

        $text = str_replace(
            ["\u{FEFF}", "\u{00A0}", "\u{200E}", "\u{200F}", "\u{202A}", "\u{202C}"],
            ' ',
            (string) $value,
        );

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? null : $text;
    }

    /**
     * The same text with its digits in the one shape bcmath and Carbon
     * can read.
     */
    public static function latin(string $text): string
    {
        return strtr($text, self::DIGITS);
    }

    /**
     * An amount, or null if that cell is not one.
     *
     * Everything a person or a spreadsheet puts around a number comes off
     * first — the currency on either side, the thousands separators, the
     * parentheses accountants write a negative in — and what is left has
     * to be a number and nothing else. The sign is kept rather than
     * dropped: refusing a non-positive amount is CreateExpense's job, the
     * same as it is for the form, and a row that quietly became positive
     * on the way in would be a row nobody can account for (D-057).
     */
    public static function amount(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $number = self::latin($text);

        // (1,200.00) is how a spreadsheet writes a negative.
        $negative = str_contains($number, '-')
            || (str_starts_with($number, '(') && str_ends_with($number, ')'));

        // Only what a number is written with survives. The trim is for the
        // currency: `12,500.50 ج.م` leaves a full stop behind it and
        // `ج.م 12,500.50` leaves one in front, and neither is part of the
        // figure.
        $number = trim((string) preg_replace('/[^0-9.,]/u', '', $number), '.,');

        if ($number === '') {
            return null;
        }

        $number = self::point($number);

        if (preg_match('/^\d+(\.\d+)?$/', $number) !== 1) {
            return null;
        }

        $amount = Money::of($number);

        return $negative ? Money::multiply($amount, -1) : $amount;
    }

    /**
     * Which of the comma and the full stop is the decimal point here, and
     * away with the other.
     *
     * The two are written both ways round in this part of the world: a
     * sheet saved on an English Windows writes `12,500.50` and the same
     * sheet on a French or Arabic one writes `12.500,50`. The rule is the
     * one a reader applies without thinking — whichever separator comes
     * **last** is the decimal point — and it is right for both, and for a
     * figure carrying only one of them.
     *
     * A lone comma is the exception worth naming: `1,200` is a thousands
     * separator and `1,20` is twenty piastres, so it is read as a decimal
     * point only when one or two digits follow it.
     */
    private static function point(string $number): string
    {
        $dot = strrpos($number, '.');
        $comma = strrpos($number, ',');

        if ($dot !== false && $comma !== false) {
            return $dot > $comma
                ? str_replace(',', '', $number)
                : str_replace(',', '.', str_replace('.', '', $number));
        }

        if ($comma !== false) {
            return preg_match('/^\d+,\d{1,2}$/', $number) === 1
                ? str_replace(',', '.', $number)
                : str_replace(',', '', $number);
        }

        // Several full stops can only be thousands separators; one is the
        // decimal point this system writes itself.
        return substr_count($number, '.') > 1 ? str_replace('.', '', $number) : $number;
    }

    /**
     * A date as `Y-m-d`, or null if that cell is not one.
     *
     * A bare integer is read as an Excel serial — which is what a date
     * column looks like in a CSV saved out of Excel without a format —
     * and PhpSpreadsheet converts it, 1900 leap-year bug and all, rather
     * than this class keeping its own opinion about 1900.
     *
     * Every other spelling is parsed strictly: Carbon will happily read
     * 32/01/2026 as the first of February, so the parsed date is written
     * back out in the format it was read in and compared against the
     * cell. A date nobody wrote is worse than a row that is refused.
     */
    public static function date(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $value = self::latin($text);

        if (preg_match('/^\d{1,6}$/', $value) === 1) {
            return self::serial((int) $value);
        }

        foreach (self::DATE_FORMATS as $format) {
            $date = self::exactly($value, $format);

            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    /**
     * One of the values an enum accepts, matched against its own name and
     * against every word that has been written for it.
     *
     * The stored value counts as one of those words: a file that came out
     * of another system carries something like `cash`, and one that came
     * out of this one carries the label. Both are the same answer.
     *
     * @param  array<string, list<string>>  $options  value => the words that mean it
     */
    public static function option(?string $text, array $options): ?string
    {
        if ($text === null) {
            return null;
        }

        $needle = self::key($text);

        foreach ($options as $value => $spellings) {
            foreach ([(string) $value, ...$spellings] as $spelling) {
                if ($needle === self::key($spelling)) {
                    return (string) $value;
                }
            }
        }

        return null;
    }

    /**
     * A heading or a name, reduced to what two spellings of it have in
     * common.
     *
     * Case, the separators a column name gets written with, the Arabic
     * diacritics and the tatweel that stretches a word for the sake of
     * the line all come off. `Payment Method`, `payment_method` and
     * `طريقة الدفع` each end up as one comparable token, which is what
     * lets a heading be recognised without a table of every way it has
     * ever been written.
     */
    public static function key(string $text): string
    {
        $text = (string) preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', self::latin($text));
        $text = (string) preg_replace('/[\s_\-.:·|\/\\\\]+/u', ' ', $text);

        return trim(mb_strtolower($text));
    }

    /**
     * Does this text carry an Arabic letter?
     *
     * Asked when a category has to be created from a name and the file
     * never said which language it was written in.
     */
    public static function isArabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }

    private static function serial(int $serial): ?string
    {
        if ($serial < 1 || $serial > self::MAX_SERIAL) {
            return null;
        }

        try {
            return Carbon::instance(ExcelDate::excelToDateTimeObject($serial))->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Parsed in this format and written back out as the same string, or
     * nothing at all.
     */
    private static function exactly(string $value, string $format): ?string
    {
        try {
            $date = Carbon::createFromFormat('!'.$format, $value);
        } catch (Throwable) {
            return null;
        }

        if ($date === false || $date->format($format) !== $value) {
            return null;
        }

        return $date->toDateString();
    }
}
