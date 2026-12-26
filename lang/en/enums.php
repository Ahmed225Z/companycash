<?php

return [
    'expense_type' => [
        'fixed' => 'Fixed',
        'variable' => 'Variable',
        'advance' => 'Advance',
        'subscription' => 'Subscription',
        'other' => 'Other',
    ],

    'limit_period' => [
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'yearly' => 'Yearly',
    ],

    // What kind of place an account is (§3-5). The kinds are closed, the
    // rows are not.
    'account_type' => [
        'cash' => 'Cash box',
        'bank' => 'Bank account',
        'wallet' => 'Wallet',
        'instapay' => 'InstaPay',
    ],

    // Whether the company is still working with a client (§5).
    'client_status' => [
        'active' => 'Active',
        'stopped' => 'Stopped',
    ],

    // How a direct cost on a service becomes a cost (§6-أ): the amount as
    // it is, or the spend with the advertising multipliers on it.
    'net_rule' => [
        'as_is' => 'Amount as it is',
        'ad_spend' => 'Ad spend × the multipliers',
    ],

    // Whether a movement has reached the reports, or waits for the
    // manager (§7).
    'approval_status' => [
        'draft' => 'Waiting for approval',
        'approved' => 'Approved',
    ],

    // Which module raised an expense nobody typed (§3-6).
    'system_source' => [
        'bad_debt' => 'Written-off receivable',
        'payroll' => 'Payroll run',
        'recurring' => 'Repeating expense',
    ],

    'limit_status' => [
        'under_min' => 'Below minimum',
        'normal' => 'Within limit',
        'near_max' => 'Approaching limit',
        'exceeded' => 'Over limit',
    ],

    'role' => [
        'manager' => 'General manager',
        'office_manager' => 'Office manager',
        'sales' => 'Sales',
    ],

    'role_description' => [
        'manager' => 'The whole system, including the settings, the accounts and the backup.',
        'office_manager' => 'Records the money, approves what others recorded, and reads every financial report.',
        'sales' => 'Their own clients and their own commission, and nothing else.',
    ],

    // The ten rows of the permission matrix, in the words of §4.
    'ability' => [
        'entries_record' => 'Record income and expenses',
        'entries_modify' => 'Edit or delete a movement',
        'entries_approve' => 'Review and approve movements',
        'period_lock' => 'Close a month',
        'period_unlock' => 'Open a closed month again',
        'clients_manage' => 'The clients and the services',
        'clients_manage_own' => 'Add a client and edit their own',
        'reports_financial' => 'The full financial reports',
        'reports_sales' => 'The sales reports',
        'reports_sales_own' => 'Their own clients and commission',
        'settings_manage' => 'The settings, the taxes and the categories',
        'users_manage' => 'The accounts and their permissions',
        'data_import' => 'Import data from a file',
        'data_backup' => 'Download the backup',
        'payroll_manage' => 'The payroll sheet and the advances',
    ],
];
