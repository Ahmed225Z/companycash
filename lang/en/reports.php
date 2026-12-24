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
    ],

    /*
    | Column headings no other screen owns. The ones another screen does
    | own are read from its group — the total, the share, the number of
    | expenses — and what is here is what a report adds.
    */
    'columns' => [
        'last_payment' => 'Last payment',
    ],

    'totals' => [
        'rows' => '{1} One row|[2,*] :count rows',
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
