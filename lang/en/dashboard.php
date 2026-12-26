<?php

/*
| The dashboard. Every line here names something AnalyticsService actually
| returns — the KPI cards, the charts, the pace figures and the lists — so
| the screen built in P7 has nothing left to invent.
*/

return [
    'title' => 'Dashboard',
    'subtitle' => 'The whole picture of :company spending over the chosen period.',

    'range' => [
        'label' => 'Period',
        'applied' => ':from to :to',
        'against' => 'against :from to :to',
        'open' => 'open',
    ],

    /*
    | The one widget that reads the period filter directly, and the first
    | thing on the screen to do so.
    */
    'snapshot' => [
        'title' => 'The chosen period',
        'total' => 'Total spending',
    ],

    'kpi' => [
        'today' => 'Spent today',
        'month' => 'Spent this month',
        'year' => 'Spent this year',
        'projection' => 'Projected month end',
        'vs_yesterday' => 'vs yesterday',
        'vs_last_month' => 'vs last month',
        'vs_last_year' => 'vs last year',
    ],

    'change' => [
        'no_baseline' => 'No earlier period to compare against',
    ],

    'metrics' => [
        'monthly_average' => 'Monthly average',
        'operations' => 'Transactions',
        'yesterday' => 'Spent yesterday',
        'week' => 'Spent this week',
        'all_time' => 'Total since the start',
        'daily_average' => 'Daily average this month',
        'average_transaction' => 'Average transaction',
        'days_remaining' => 'Days left in the month',
        'allowance' => 'Left of the monthly ceiling',
        'before' => 'Period before :amount',
        'overspend' => 'Heading over the ceiling by :amount',
    ],

    'charts' => [
        'trend' => 'Spending over time',
        'span' => 'How far back',
        'span_hint' => 'Nothing was spent over this span, or the one before it.',
        'series_current' => 'Spending',
        'series_previous' => 'The span before',
        'against_span' => 'against :from — :to',
        'distribution' => 'Share of top-level categories',
        'other' => 'Everything else',
        'top_categories' => 'Top 5 categories over 6 months',
        'stack_hint' => 'A column is a month; a band is one of the categories in it.',
        'direct' => 'On the category itself',
        'categories_ranked' => 'Categories by spending',
        'drill_in' => 'Show sub-categories',
        'level_total' => 'Total at this level',
        'payments' => '{0} no payments|{1} one payment|[2,*] :count payments',
        'heatmap' => 'Daily spending heatmap',
        'accounts' => 'Spending by account',
        'cumulative' => 'Build-up through the month',
        'same_day' => 'On the same day of :month: :amount',
        'compare' => 'Compare categories',
        'weekdays' => 'Spending by day of the week',
        'breakdown' => 'A category and its sub-categories',
    ],

    /*
    | The calendar heatmap, and the weekday totals read off the same grid.
    */
    'heatmap' => [
        'span' => 'The last 12 months, ending :date',
        'reading' => 'Daily spending heatmap, :from to :to',
        'day' => ':weekday :date · :value',
        'quiet' => ':weekday :date · nothing spent',
        'peak' => 'Heaviest day: :date · :value',
        'less' => 'Less',
        'more' => 'More',
    ],

    'sections' => [
        'figures' => 'Quick figures',
        'smallest' => 'Smallest 5 categories',
        'kinds' => 'By kind of category',
        'movers' => 'Biggest movers',
        'movers_up' => 'Largest increases',
        'movers_down' => 'Largest decreases',
        'latest_expenses' => 'Latest expenses',
        'beneficiaries' => 'Top beneficiaries',
        'subscriptions' => 'Recurring subscriptions',
        'subscriptions_yearly' => 'Projected yearly total',
    ],
    'movers' => [
        'moved' => ':previous to :current',
        'new' => 'new',
    ],

    /*
    | The last row of the dashboard: the ledger itself, who the money went
    | to, and what gets paid again next month.
    */
    'latest' => [
        'subtitle' => 'The last :count expenses, newest first.',
        'all' => 'All expenses',
    ],

    'beneficiaries' => [
        'last' => 'Last paid :date',
        'never' => 'No payments',
    ],

    'subscriptions' => [
        'subtitle' => 'Monthly average across the last :count months.',
        'monthly_total' => 'Monthly total',
    ],

    'empty' => [
        'no_beneficiaries' => 'No beneficiaries in this period.',
        'no_data' => 'No expenses in this period.',
        'no_movers' => 'Nothing moved much against last month.',
        'no_subscriptions' => 'No subscriptions recorded.',
    ],
];
