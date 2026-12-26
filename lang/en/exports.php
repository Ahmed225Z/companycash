<?php

/*
| Export and import: what a file is called, what is offered, and the tray
| a queued export lands in. Column headings that belong to one screen are
| read from that screen's own group — only the ones an export adds of its
| own are here.
*/

return [
    'title' => 'Import and export',

    // What can be handed over as a file. Each one is a screen.
    'datasets' => [
        'expenses' => 'Expenses',
        'categories' => 'Categories',
        'report' => 'Period report',
        'limits' => 'Limit warnings',
        'subscriptions' => 'Recurring subscriptions',
        'client_costs' => 'Client costs',
        'ledger' => 'Profit and loss ledger',
        'balances' => 'Account balances',
        'taxes' => 'Taxes due',
        'departments' => 'Department profitability',
        'clients' => 'Clients',
        'sources' => 'Client sources',
        'sales' => 'Sales performance',
        'commissions' => 'Commissions',
        'advances' => 'Advance balances',
        'turnover' => 'Staff turnover',
        'trend' => 'Year by year',
        'service_years' => 'Service income by year',
        'aging' => 'Receivables by age',
        'bad_debts' => 'Bad debts',
        'net_position' => 'Company net position',
        'assets' => 'Assets',
    ],

    'formats' => [
        'xlsx' => 'Excel workbook (.xlsx)',
        'csv' => 'CSV file (.csv)',
    ],

    'columns' => [
        'name' => 'Name',
        'level' => 'Level',
        'operations' => 'Operations',
        'spent' => 'Spent',
    ],

    // The row at the foot of a sheet. Which of the two a sheet carries
    // depends on whether its money column adds up — see WritesTotals.
    'totals' => [
        'rows' => 'Total · :count rows',
        'period' => 'Spending in the period',
    ],

    'messages' => [
        'queued' => 'The file is being prepared — it will appear in the tray in the top bar.',
        'ready' => 'Your export is ready in the tray.',
    ],

    // The whole database in one file, and what it does and does not hold.
    // Said plainly on the screen rather than left to be discovered on the
    // day somebody restores from it.
    'backup' => [
        'title' => 'Full backup',
        'action' => 'Download a backup',
        'holds' => 'Every book: income, expenses and categories with their limits, clients and receivables, employees and payroll, capital, and the settings with their dates — deleted rows included, so a backup taken after a mistake still has what was removed.',
        'excludes' => 'Receipt files are not in it: they stay on the private disk, and the backup carries the path to each one.',
        'restore' => 'Restoring from a file replaces everything that is here now — upload a backup in the import below and it is recognised on its own.',
        'daily' => [
            'title' => 'Daily automatic backups',
            'empty' => 'No daily backup yet. If the system has been running for more than a day, the schedule is not set up on the server.',
        ],
        'errors' => [
            'unreadable' => 'This file is not a backup this system can read.',
            'format' => 'This backup was written in format :found; this version reads format :expected.',
            'missing_category' => 'The backup refers to category :id, which is not in it.',
            'missing_row' => 'The backup refers to row :id of :table, which is not in it.',
            'missing_ledger' => 'This backup was written before the income module, and this system has income movements standing on the accounts it would replace — so the restore is refused before a single row is touched.',
        ],
    ],

    'tray' => [
        'title' => 'Exports',
        'subtitle' => 'Files prepared in the background, newest first.',
        'empty' => 'Nothing waiting',
        'empty_hint' => 'A large export is prepared in the background, and lands here when it is done.',
        'size' => ':size KB',
    ],
];
