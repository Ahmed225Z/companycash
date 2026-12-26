<?php

namespace App\Domain\Access\Enums;

/**
 * What a person is allowed to do, one case per row of the SRS matrix.
 *
 * These are the names the whole system asks its questions by: a Gate is
 * defined for each one (AppServiceProvider), routes name them in their
 * `can:` middleware, screens hide what they cannot reach, and the
 * policies refine the two that depend on which row is in front of you.
 *
 * Four rows of the matrix are two cases rather than one, because the
 * matrix gives one role the whole thing and another a narrower version of
 * it — "edit a movement" against "edit a movement of the last thirty
 * days", "import" against "import and back up", "all the clients"
 * against "my clients", "all the sales reports" against "mine". A wider
 * ability never implies the narrower one by accident: a role that has
 * both is written as having both (see Role::abilities), so a question
 * asked with the narrow name is answered the same way for everybody.
 *
 * The value is also the Gate's name, so it is what appears in routes and
 * in Blade. It is deliberately readable as a sentence fragment — the
 * route file says `can:reports.financial`, not `can:perm_17`.
 */
enum Ability: string
{
    /** Row 1 — record income and expenses. */
    case RecordEntry = 'entries.record';

    /** Row 2 — edit or delete a movement (the window is the policy's). */
    case ModifyEntry = 'entries.modify';

    /** Row 3 — review and approve movements. */
    case ApproveEntry = 'entries.approve';

    /** Row 4 — close a month. */
    case LockPeriod = 'period.lock';

    /** Row 4 — and open it again. Both are the general manager's. */
    case UnlockPeriod = 'period.unlock';

    /** Row 5 — the clients and the services, all of them. */
    case ManageClients = 'clients.manage';

    /** Row 5 — add a client and edit the ones that are mine. */
    case ManageOwnClients = 'clients.manage-own';

    /** Row 6 — the full financial reports. */
    case ReadFinancialReports = 'reports.financial';

    /** Row 7 — the sales reports, for everybody. */
    case ReadSalesReports = 'reports.sales';

    /** Row 7 — my own clients and my own commission. */
    case ReadOwnSalesReports = 'reports.sales-own';

    /** Row 8 — the settings, the tax rules and the category tree. */
    case ManageSettings = 'settings.manage';

    /** Row 9 — the accounts and what each one is allowed to do. */
    case ManageUsers = 'users.manage';

    /** Row 10 — bring data in from a file. */
    case ImportData = 'data.import';

    /** Row 10 — take the backup out, which the office manager may not. */
    case BackupData = 'data.backup';

    /** The month's payroll sheet (§9), whose approval the document gives both. */
    case ManagePayroll = 'payroll.manage';

    /**
     * What this permission is called on screen.
     */
    public function label(): string
    {
        return __('enums.ability.'.str_replace(['.', '-'], ['_', '_'], $this->value));
    }
}
