<?php

namespace App\Imports;

use App\Domain\Access\Enums\Ability;
use App\Imports\Templates\CapitalWriter;
use App\Imports\Templates\DetailedIncomeWriter;
use App\Imports\Templates\MonthlyIncomeWriter;
use App\Imports\Templates\PayrollWriter;
use App\Imports\Templates\TemplateWriter;

/**
 * The five templates of §11 and Annex C, with the headings the annex
 * fixes.
 *
 * The expenses keep the import they always had — any headings, matched on
 * a screen — because files of expenses arrive from everywhere. The other
 * four have one shape each, so a column that is missing is an answer and
 * not a question.
 */
enum ImportKind: string
{
    case Expenses = 'expenses';
    case IncomeDetailed = 'income_detailed';
    case IncomeMonthly = 'income_monthly';
    case Payroll = 'payroll';
    case Capital = 'capital_assets_receivables';

    public function label(): string
    {
        return __('imports.kinds.'.$this->value);
    }

    public function hint(): string
    {
        return __('imports.kind_hints.'.$this->value);
    }

    /**
     * §11's last column: the first three for whoever imports, and the
     * salaries and the capital for the general manager alone.
     */
    public function ability(): Ability
    {
        return match ($this) {
            self::Payroll, self::Capital => Ability::ManageSettings,
            default => Ability::ImportData,
        };
    }

    /**
     * The columns, in the annex's order, and whether a file must have
     * something in each.
     *
     * @return array<string, bool>
     */
    public function columns(): array
    {
        return match ($this) {
            self::Expenses => [
                'date' => true, 'category' => true, 'department' => false, 'amount' => true,
                'description' => false, 'payment_method' => false, 'beneficiary' => false,
            ],
            self::IncomeDetailed => [
                'date' => true, 'client' => true, 'service' => true, 'description' => false,
                'amount' => true, 'currency' => false, 'fx_rate' => false, 'direct_cost_type' => false,
                'direct_cost_amount' => false, 'sales_person' => false, 'source' => false,
            ],
            self::IncomeMonthly => ['year' => true, 'month' => true, 'service' => true, 'net_amount' => true],
            self::Payroll => [
                'month' => true, 'employee' => true, 'department' => false,
                'salary' => true, 'bonus' => false, 'deduction' => false,
            ],
            self::Capital => [
                'type' => true, 'date' => true, 'description' => false, 'amount' => true,
                'currency' => false, 'fx_rate' => false, 'client' => false,
            ],
        };
    }

    public function writer(): TemplateWriter
    {
        return match ($this) {
            self::IncomeDetailed => app(DetailedIncomeWriter::class),
            self::IncomeMonthly => app(MonthlyIncomeWriter::class),
            self::Payroll => app(PayrollWriter::class),
            self::Capital => app(CapitalWriter::class),
            self::Expenses => throw new \LogicException('The expenses have an importer of their own.'),
        };
    }

    /**
     * The ones this person may bring in.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $kind) {
            if (auth()->user()?->allows($kind->ability())) {
                $options[$kind->value] = $kind->label();
            }
        }

        return $options;
    }
}
