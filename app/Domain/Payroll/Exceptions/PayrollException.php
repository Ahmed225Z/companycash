<?php

namespace App\Domain\Payroll\Exceptions;

use App\Domain\Organization\Models\Employee;
use RuntimeException;

class PayrollException extends RuntimeException
{
    public static function approved(string $month): self
    {
        return new self(__('payroll.errors.approved', ['month' => $month]));
    }

    public static function negative(Employee $employee): self
    {
        return new self(__('payroll.errors.negative', ['name' => $employee->name]));
    }

    public static function empty(): self
    {
        return new self(__('payroll.errors.empty'));
    }

    public static function future(string $month): self
    {
        return new self(__('payroll.errors.future', ['month' => $month]));
    }

    public static function duplicate(Employee $employee, string $month): self
    {
        return new self(__('payroll.errors.duplicate', ['name' => $employee->name, 'month' => $month]));
    }

    public static function nonPositiveAmount(): self
    {
        return new self(__('payroll.errors.amount'));
    }
}
