<?php

/*
| Reports: the types on offer, the filters that shape them, and the wording
| of the printed document. What an export or an import says for itself is
| in the exports and the imports group, not here.
*/

return [
    'title' => 'Reports',
    'subtitle' => 'Ready-to-export reports that follow the current filters and language.',

    'types' => [
        'expenses' => 'Expenses report',
        'categories' => 'Categories report',
        'monthly' => 'Monthly report',
        'yearly' => 'Yearly report',
        'beneficiaries' => 'Beneficiaries report',
        'subscriptions' => 'Subscriptions report',
        'limits' => 'Limits and overruns report',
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

    'filters' => [
        'period' => 'Period',
        // Kept, and deliberately unread: a report follows the period and the
        // grouping, and the screen offers no category filter (D-067).
        'category' => 'Category',
        'group_by' => 'Group by',
        'group_by_category' => 'Category',
        'group_by_department' => 'Department',
        'group_by_month' => 'Month',
        'group_by_year' => 'Year',
        'group_by_account' => 'Account',
        'group_by_beneficiary' => 'Beneficiary',
        'seller' => 'Salesperson',
        'all' => 'All',
    ],

    /*
    | Column headings no other screen owns. The ones another screen does
    | own are read from its group — the total, the share, the number of
    | expenses — and what is here is what a report adds.
    */
    'columns' => [
        'last_payment' => 'Last payment',
        'cost_type' => 'Kind of cost',
        'client' => 'Client',
        'net_income' => 'Net income',
        'company_expenses' => 'Company expenses',
        'net_profit' => 'Net profit',
        'in' => 'In',
        'out' => 'Out',
        'direct_costs' => 'Direct costs',
        'capital' => 'Capital and assets',
        'balance' => 'Balance',
        'invoices' => 'Tax invoices',
        'gross' => 'Gross collected',
        'tax' => 'Tax due',
        'item' => 'Item',
        'amount' => 'Amount',
        'date' => 'Date',
        'description' => 'Description',
        'department' => 'Department',
        'purchase' => 'Bought',
        'sale' => 'Sold',
        'not_due' => 'Not due yet',
        '0_30' => '0–30 days',
        '31_90' => '31–90 days',
        'over_90' => 'Over 90 days',
        'total' => 'Total',
        'year' => 'Year',
        'employee' => 'Employee',
        'given' => 'Given',
        'settled' => 'Taken back',
        'collections' => 'Collections',
        'commission' => 'Commission',
        'remark' => 'Remark',
        'salaries' => 'Team salaries',
        'direct_expenses' => 'Direct expenses',
        'direct_profit' => 'Direct profit',
        'shared_part' => 'Part of the shared',
        'rank' => 'Rank',
        'state' => 'State',
        'source' => 'Source',
        'spent' => 'Spending',
        'new_clients' => 'New clients',
        'client_cost' => 'Cost per client',
        'return' => 'Return',
        'months_worked' => 'Months worked',
        'cost' => 'Cost',
        'multiple' => 'Multiple',
        'started_on' => 'Started',
        'ended_on' => 'Left',
        'margin' => 'Margin',
        'income_growth' => 'Income growth',
        'expenses_growth' => 'Expense growth',
        'service' => 'Service',
    ],

    'totals' => [
        'rows' => '{1} One row|[2,*] :count rows',
    ],

    // §3-4: shown under the company's spending, and in none of its totals.
    'client_costs' => [
        'title' => 'Client costs — for reading only',
        'note' => 'Already deducted from the income, so they are in no company total and count against no limit.',
        'all' => 'All clients',
    ],

    'ledger' => [
        'note' => 'Net profit = net income − company expenses. Movements waiting for approval are not counted.',
        'year' => 'Total for :year',
    ],

    'balances' => [
        'note' => 'The balance on the last day of the period = in − out − direct costs ± capital and assets, from the first movement recorded.',
    ],

    'taxes' => [
        'note' => 'The tax stored on income movements that have a tax invoice. The company\'s own taxes are an ordinary expense.',
        'quarter' => 'Total for quarter :quarter of :year',
    ],

    'notes' => [
        'departments' => 'Net income − team salaries − direct expenses = direct profit, and then the department’s part of the shared one. How it is parted is in the settings, and only the departments with income take a part.',
        'clients' => '“New” means their first collection was in this period. “Stopped” means they paid in the period before it and not in this one.',
        'sources' => 'Spending comes from the category tied to the source in the base data. Return is the new clients’ income ÷ the spending.',
        'sales' => 'Cost is everything paid in their name (salary, commission and advances). Multiple is their clients’ net income ÷ that cost.',
        'commissions' => 'On the net income collected, at the rate in force on the day it was.',
        'advances' => 'What was advanced, what the payroll has taken back, and what is left.',
        'turnover' => 'Who left in the period. The cost runs from their first day to their last.',
        'trend' => 'The current year appears twice: as it stands, and stretched to 12 months so it can be compared.',
        'service_years' => 'Each service’s net income in each year, and its share of the year.',
        'aging' => 'Everything still owed today, by how many days late it is.',
        'bad_debts' => 'By the day the debt was given up; the amount is recorded as an expense on the same day.',
        'net_position' => 'Paid-in capital + accumulated profit − withdrawals, on the last day of the period. Assets and expenses paid from capital are for reading and not in the sum.',
        'assets' => 'Assets bought and sold in the period. They are in neither the expenses nor the income.',
    ],

    'net_position' => [
        'deposits' => 'Paid-in capital',
        'profit' => 'Accumulated net profit',
        'withdrawals' => 'Withdrawals',
        'position' => 'Company net position',
        'purchases' => 'For reading: assets bought',
        'sales' => 'For reading: assets sold',
        'funded' => 'For reading: expenses paid from capital',
    ],

    'commissions' => [
        'unlinked' => 'This account is not tied to an employee, so no commission was worked out',
    ],

    'clients' => [
        'new' => 'New',
        'continuing' => 'Continuing',
        'stopped' => 'Stopped',
        'concentrated' => 'Concentrated: over :limit% of the income',
        'average' => 'Average income per client',
    ],

    'turnover' => [
        'average' => 'Average',
    ],

    'trend' => [
        'estimated' => ':year (stretched to a year)',
    ],

    'generated_at' => 'Generated :date',
    'period_line' => 'Period: :from to :to',
    'no_data' => 'No data in this period to report on.',

    /*
    | The printed document itself (P8.2). What belongs to a screen is read
    | from that screen's group — limits, exports, dashboard — and what is
    | here is what only a printed page says: its masthead, its summary and
    | the foot of its pages. The report's own name, the generated-on line
    | and the no-data message are above: they were here first, and the
    | document uses them as they stand.
    */
    'document' => [
        'menu' => 'PDF report',

        'summary' => [
            'operations' => ':count expenses',
            'against' => 'Against the period before',
            'daily_average' => 'Daily average',
            'per_operation' => 'Per expense',
        ],

        'sections' => [
            'chart' => 'The shape of the period',
            'exceeded' => 'Categories over their limit',
            'categories' => 'Category detail',
        ],

        'peak' => 'Tallest column: :value',
        'overspend' => ':count categories went over, by :total in all.',
        'page' => 'Page :page of :total',
    ],
];
