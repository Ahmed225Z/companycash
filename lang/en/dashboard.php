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
        'custom' => 'Custom range',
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

    'mode' => [
        'label' => 'Totals',
        'rollup' => 'With sub-categories',
        'own' => 'Own spending only',
    ],

    'kpi' => [
        'today' => 'Spent today',
        'month' => 'Spent this month',
        'year' => 'Spent this year',
        'projection' => 'Projected month end',
        'vs_yesterday' => 'vs yesterday',
        'vs_last_week' => 'vs last week',
        'vs_last_month' => 'vs last month',
        'vs_last_year' => 'vs last year',
        'projection_hint' => 'Daily average × days in the month.',
    ],

    'change' => [
        'up' => 'Up :percent%',
        'down' => 'Down :percent%',
        'flat' => 'No change',
        'no_baseline' => 'No earlier period to compare against',
    ],

    'metrics' => [
        'daily_average' => 'Daily average',
        'monthly_average' => 'Monthly average',
        'average_transaction' => 'Average transaction',
        'operations' => 'Transactions',
        'burn_rate' => 'Daily burn rate',
        'days_remaining' => 'Days left in the month',
        'remaining_budget' => 'Left of the global monthly ceiling',
        'peak_day' => 'Highest spending day',
        'all_time' => 'Total since the beginning',
    ],

    'charts' => [
        'trend' => 'Spending over time',
        'trend_30_days' => 'Last 30 days',
        'trend_6_months' => 'Last 6 months',
        'trend_12_months' => 'Last 12 months',
        'distribution' => 'Share of top-level categories',
        'top_categories' => 'Top 5 categories over 6 months',
        'categories_ranked' => 'Categories by spending',
        'heatmap' => 'Daily spending heatmap',
        'payment_methods' => 'Payment methods',
        'weekdays' => 'Spending by day of the week',
        'cumulative' => 'Cumulative growth this month',
        'compare' => 'Compare categories',
        'breakdown' => 'A category and its sub-categories',
    ],

    'sections' => [
        'movers' => 'Biggest movers',
        'movers_up' => 'Largest increases',
        'movers_down' => 'Largest decreases',
        'latest_expenses' => 'Latest expenses',
        'beneficiaries' => 'Top beneficiaries',
        'subscriptions' => 'Recurring subscriptions',
        'subscriptions_yearly' => 'Projected yearly total',
        'bottom_categories' => 'Lowest 5 categories',
    ],

    'empty' => [
        'no_data' => 'No expenses in this period.',
        'no_movers' => 'Nothing moved much against last month.',
        'no_subscriptions' => 'No subscriptions recorded.',
    ],
];
