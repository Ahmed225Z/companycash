<?php

namespace App\Imports;

use App\Support\Money;

/**
 * A row and a mapping, read into an expense — or into the reasons it is
 * not one.
 *
 * Every reason is collected rather than the first one thrown. A row with
 * an unreadable date, a blank amount and a category nobody recognises
 * says all three, because the reader is going to fix the file once and
 * import it again, and a preview that reveals one fault per pass is a
 * preview they have to run four times.
 *
 * What it does not do is decide whether an amount is allowed. A zero or a
 * negative is read, kept, and handed to `CreateExpense`, which is the one
 * owner of that rule for the form and for the file alike — and the reason
 * the amount is checked here at all is that a *missing* amount is a
 * mapping problem the preview must show, not an exception on row 4000.
 */
final readonly class RowParser
{
    public function __construct(private CategoryResolver $categories) {}

    /**
     * @param  list<string>  $row
     */
    public function parse(array $row, int $number, Mapping $mapping, bool $createMissing, bool $write): Draft
    {
        $errors = [];
        $cells = [];

        foreach (Field::cases() as $field) {
            $cells[$field->value] = $mapping->value($row, $field) ?? '';
        }

        $date = $this->date($cells[Field::SpentAt->value], $errors);
        $amount = $this->amount($cells[Field::Amount->value], $errors);
        $method = $this->method($cells[Field::PaymentMethod->value], $errors);

        $path = $cells[Field::Category->value] === '' ? null : $cells[Field::Category->value];
        $category = $this->category($path, $createMissing, $write, $errors);

        return new Draft(
            number: $number,
            attributes: [
                'expense_category_id' => $category['id'],
                'title' => $this->text($cells[Field::Title->value]),
                'amount' => $amount,
                'currency' => $this->currency($cells[Field::Currency->value]),
                'spent_at' => $date,
                'payment_method' => $method,
                'reference' => $this->text($cells[Field::Reference->value]),
                'beneficiary' => $this->text($cells[Field::Beneficiary->value]),
                'notes' => $this->text($cells[Field::Notes->value]),
            ],
            cells: $cells,
            categoryPath: $path,
            newCategory: $category['new'],
            errors: $errors,
        );
    }

    /**
     * @param  list<string>  $errors
     */
    private function date(string $cell, array &$errors): ?string
    {
        if ($cell === '') {
            $errors[] = __('imports.errors.missing', ['field' => Field::SpentAt->label()]);

            return null;
        }

        $date = Value::date($cell);

        if ($date === null) {
            $errors[] = __('imports.errors.bad_date', ['value' => $cell]);
        }

        return $date;
    }

    /**
     * @param  list<string>  $errors
     */
    private function amount(string $cell, array &$errors): ?string
    {
        if ($cell === '') {
            $errors[] = __('imports.errors.missing', ['field' => Field::Amount->label()]);

            return null;
        }

        $amount = Value::amount($cell);

        if ($amount === null) {
            $errors[] = __('imports.errors.bad_amount', ['value' => $cell]);

            return null;
        }

        // The one rule read here rather than left to the action: a row
        // that the preview passed and the import then refused would make
        // the dry run a lie, and "greater than zero" is the rule the
        // domain already states (ExpenseException::nonPositiveAmount).
        if (! Money::isPositive($amount)) {
            $errors[] = __('imports.errors.not_positive', ['value' => $cell]);
        }

        return $amount;
    }

    /**
     * @param  list<string>  $errors
     */
    private function method(string $cell, array &$errors): ?string
    {
        if ($cell === '') {
            return null;
        }

        $method = Value::option($cell, Field::paymentMethods());

        if ($method === null) {
            // Refused rather than dropped. The column exists because
            // somebody reconciles cash against the bank, and an expense
            // whose method quietly became "nothing recorded" is a figure
            // that will not add up in a report nobody is looking at yet.
            $errors[] = __('imports.errors.bad_method', ['value' => $cell]);
        }

        return $method;
    }

    /**
     * @param  list<string>  $errors
     * @return array{id: ?int, new: bool}
     */
    private function category(?string $path, bool $createMissing, bool $write, array &$errors): array
    {
        if ($path === null) {
            $errors[] = __('imports.errors.missing', ['field' => Field::Category->label()]);

            return ['id' => null, 'new' => false];
        }

        try {
            $id = $this->categories->resolve($path, $createMissing, $write);
        } catch (RowProblem $problem) {
            $errors[] = $problem->getMessage();

            return ['id' => null, 'new' => false];
        }

        // Null from a resolve that did not throw means one thing only:
        // the path is new and this is a dry run, so there is no id to
        // have yet. See CategoryResolver.
        return ['id' => $id, 'new' => $id === null];
    }

    /**
     * The currency as a code, or nothing — and nothing is right: it is
     * `CreateExpense` that fills in `default_currency`, for the file the
     * same way as for the form.
     */
    private function currency(string $cell): ?string
    {
        if ($cell === '') {
            return null;
        }

        $code = mb_strtoupper(Value::latin($cell));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : null;
    }

    private function text(string $cell): ?string
    {
        return $cell === '' ? null : $cell;
    }
}
