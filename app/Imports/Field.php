<?php

namespace App\Imports;

use App\Domain\Expenses\Enums\PaymentMethod;

/**
 * What a column in an imported file can be.
 *
 * The same nine fields the expenses sheet writes out, in the same order
 * and under the same stable keys — `Column::$key` on the way out and a
 * case of this on the way back in. That is not a coincidence kept up by
 * hand: a file this system exported has to be a file this system can
 * read, and the two lists being one list is what makes the round-trip in
 * P8.5 a test rather than a hope (D-056).
 *
 * Three of them are required, and they are the three an expense cannot be
 * an expense without: the day the money left, the category it is filed
 * under, and how much it was. Everything else is what makes the reports
 * say something, and a file that does not carry it still imports.
 *
 * `attachment_path` is deliberately not here. A receipt is a file on the
 * private disk, and a spreadsheet naming one proves nothing about it
 * being there — the same reason a backup carries the path and not the
 * file (D-055).
 */
enum Field: string
{
    case SpentAt = 'spent_at';
    case Category = 'category';
    case Title = 'title';
    case Beneficiary = 'beneficiary';
    case PaymentMethod = 'payment_method';
    case Reference = 'reference';
    case Amount = 'amount';
    case Currency = 'currency';
    case Notes = 'notes';

    /**
     * Read from the expenses screen's own group rather than from the
     * import's: a column called "the amount" on screen is called the same
     * thing in a file, and two spellings of one label is one too many.
     */
    public function label(): string
    {
        return __('expenses.fields.'.$this->value);
    }

    public function required(): bool
    {
        return in_array($this, [self::SpentAt, self::Category, self::Amount], true);
    }

    /**
     * What this column has to look like, said on the mapping screen for
     * the fields where it is not obvious.
     */
    public function hint(): ?string
    {
        return match ($this) {
            self::SpentAt, self::Category, self::Amount, self::PaymentMethod => __('imports.hints.'.$this->value),
            default => null,
        };
    }

    /**
     * Every heading that means this field.
     *
     * Both languages, whichever one the system happens to be reading in:
     * a file written by the Cairo office and a file written from an
     * English template are the same import, and asking the reader to
     * remap nine columns because the headings came out in the other
     * language is exactly the work this is here to save.
     *
     * The stable key is in the list too, so a file whose headings are
     * `spent_at` and `amount` — ours, or another system's copy of ours —
     * maps itself.
     *
     * @return list<string>
     */
    public function aliases(): array
    {
        $labels = [
            $this->value,
            __('expenses.fields.'.$this->value, [], 'ar'),
            __('expenses.fields.'.$this->value, [], 'en'),
        ];

        return array_values(array_unique(array_map(
            fn (string $text) => Value::key($text),
            array_merge($labels, $this->synonyms()),
        )));
    }

    /**
     * The other words people write at the top of these columns.
     *
     * Not an attempt at every spelling in the world — the mapping screen
     * is there for the rest. These are the ones that actually turn up:
     * another system's export, a column named after the printed table
     * rather than after the form, and the English word an Arabic sheet
     * uses anyway.
     *
     * @return list<string>
     */
    private function synonyms(): array
    {
        return match ($this) {
            self::SpentAt => ['date', 'التاريخ', 'تاريخ', 'day', 'تاريخ المصروف', 'expense date'],
            self::Category => ['البند', 'الفئة', 'التصنيف', 'بند', 'category path', 'account', 'الحساب'],
            self::Title => ['description', 'البيان', 'الوصف', 'details', 'التفاصيل', 'item', 'الصنف'],
            self::Beneficiary => ['الجهة', 'المورد', 'vendor', 'supplier', 'paid to', 'الاسم'],
            self::PaymentMethod => ['payment', 'method', 'الدفع', 'وسيلة الدفع', 'نوع الدفع'],
            self::Reference => ['ref', 'invoice', 'الفاتورة', 'رقم الفاتورة', 'receipt', 'document'],
            self::Amount => ['المبلغ', 'القيمة', 'value', 'total', 'الإجمالي', 'debit', 'مدين'],
            self::Currency => ['عملة', 'curr'],
            self::Notes => ['notes', 'ملاحظات', 'comment', 'تعليق', 'remarks'],
        };
    }

    /**
     * The payment methods as the importer accepts them: every stored
     * value, with the words both languages print for it.
     *
     * Both languages and not the one being read, for the reason the
     * aliases give — the file was written somewhere else, and `cash`,
     * `Cash` and `نقدي` are one method.
     *
     * @return array<string, list<string>>
     */
    public static function paymentMethods(): array
    {
        $options = [];

        foreach (PaymentMethod::cases() as $method) {
            $options[$method->value] = [
                __('enums.payment_method.'.$method->value, [], 'ar'),
                __('enums.payment_method.'.$method->value, [], 'en'),
            ];
        }

        return $options;
    }
}
