<?php

namespace App\Domain\Access\Enums;

/**
 * The three roles the SRS names, and the matrix in §4 that defines them.
 *
 * abilities() is that matrix — the one copy of it. The Gates read it, the
 * sidebar reads it, the users screen draws it for a reader, and the tests
 * hold it against the table in the document row by row. Nothing else in
 * the system is allowed to decide what a role may do: a screen that
 * checks `role === Manager` instead of asking for an ability is a second
 * matrix, and two matrices disagree the first time one of them is edited.
 *
 * The manager is every ability by definition rather than by list. That is
 * the owner's account — the SRS gives it a tick on all ten rows — and
 * writing it as `Ability::cases()` means an ability added by a later
 * phase belongs to the owner on the day it is defined, which is the only
 * answer that is never a surprise. The other two roles are written out,
 * so a new ability reaches them only when somebody decides it should.
 *
 * The thirty-day window is here and not in the policy for the same
 * reason: it is a property of the accountant's row in the matrix, and the
 * policy's job is to apply it to the movement in front of it. It is a
 * constant rather than a setting because it is a permission and not a
 * rate — §2's seventh principle is about the figures the accounts are
 * computed from (tax, multipliers, thresholds), and those live in the
 * settings with a date of effect.
 */
enum Role: string
{
    case Manager = 'manager';

    case Accountant = 'accountant';

    case Sales = 'sales';

    /** How far back the accountant may still edit a movement, in days. */
    public const ACCOUNTANT_WINDOW_DAYS = 30;

    /**
     * The matrix: everything this role is allowed to do.
     *
     * @return list<Ability>
     */
    public function abilities(): array
    {
        return match ($this) {
            // The owner's account: a tick on every row of §4, and on
            // every row a later phase adds.
            self::Manager => Ability::cases(),

            self::Accountant => [
                Ability::RecordEntry,
                // Within the window below, which the policy applies.
                Ability::ModifyEntry,
                Ability::ApproveEntry,
                // Closing a month, but not opening one again.
                Ability::LockPeriod,
                Ability::ManageClients,
                Ability::ManageOwnClients,
                Ability::ReadFinancialReports,
                Ability::ReadSalesReports,
                Ability::ReadOwnSalesReports,
                // Bringing a file in, but not taking the database out.
                Ability::ImportData,
            ],

            self::Sales => [
                // Adds a client, and edits the ones that are theirs.
                Ability::ManageOwnClients,
                // Their own clients and their own commission, and that is
                // the whole of what this role reads.
                Ability::ReadOwnSalesReports,
            ],
        };
    }

    public function allows(Ability $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }

    /**
     * How far back this role may edit a movement.
     *
     * Null is no limit — the manager — and is not the same answer as
     * zero. A role that may not edit at all is not asked: ModifyEntry
     * settles that before the window is read.
     */
    public function modifyWindowDays(): ?int
    {
        return match ($this) {
            self::Manager => null,
            self::Accountant, self::Sales => self::ACCOUNTANT_WINDOW_DAYS,
        };
    }

    public function label(): string
    {
        return __('enums.role.'.$this->value);
    }

    /**
     * What this role is for, in one line, on the users screen.
     */
    public function description(): string
    {
        return __('enums.role_description.'.$this->value);
    }

    /**
     * The roles as a <select> reads them: value => label.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
