<?php

/*
| The trail: every change the system recorded, who made it, and what the
| value was before and after.
|
| The field names on the screen are not here. They are the column names,
| printed as the database holds them — see the view for why.
*/

return [
    'title' => 'Change log',
    'subtitle' => 'Every change the system recorded: who made it, when, and from which value to which.',

    'counted' => '{0} No changes in this period|{1} One change|[2,*] :count changes',

    'per_page' => 'Per page',

    'nobody' => 'The system',
    'no_fields' => 'No values recorded',

    'footnote' => 'Nothing on this screen can be edited: it is the record, not the thing it records.',

    'columns' => [
        'at' => 'When',
        'person' => 'Who',
        'subject' => 'What',
        'change' => 'From → to',
        'reason' => 'Reason',
    ],

    'filters' => [
        'person' => 'Account',
        'anyone' => 'Anybody',
        'module' => 'Module',
        'action' => 'Kind of change',
        'period' => 'Period',
    ],

    'modules' => [
        'expense' => 'Expenses',
        'expense_category' => 'Categories',
        'category_limit_override' => 'Limit overrides',
        'user' => 'Accounts',
        'account' => 'Accounts (treasury)',
        'client' => 'Clients',
        'client_source' => 'Client sources',
        'service' => 'Services',
        'direct_cost_type' => 'Direct cost types',
        'exchange_rate' => 'Exchange rates',
        'employee' => 'Employees',
        'income_entry' => 'Income',
        'period_lock' => 'Month closing',
        'capital_movement' => 'Capital and assets',
        'receivable' => 'Receivables',
        'payroll_sheet' => 'Payroll sheets',
        'recurring_template' => 'Recurring',
        'setting' => 'Settings',
        'unknown' => 'The system',
    ],

    'actions' => [
        'created' => 'Added',
        'updated' => 'Edited',
        'deleted' => 'Deleted',
        'restored' => 'Restored',
        'imported' => 'Imported',
        'exported' => 'Exported',
    ],

    'empty' => [
        'title' => 'Nothing recorded yet',
        'body' => 'Every addition, edit and deletion will appear here as it happens.',
        'no_matches' => 'No change matches these filters. Try a wider period.',
    ],
];
