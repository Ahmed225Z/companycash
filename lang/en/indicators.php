<?php

/*
| The monthly indicators (§10-أ): eight of them, their formulas and their
| limits. The limits themselves are in the dated settings card.
*/

return [
    'title' => 'Monthly indicators',
    'subtitle' => 'How the company is doing in a month, each figure beside its limit. The limits are in the settings.',

    'names' => [
        'net_profit' => 'Net profit',
        'payroll_share' => 'Payroll out of income',
        'sales_share' => 'Sales and marketing out of income',
        'shared_share' => 'Shared costs out of income',
        'top_client_share' => 'Biggest client out of income',
        'break_even' => 'Increase needed to break even',
        'recurring_share' => 'Recurring income',
        'overdue' => 'Overdue',
    ],

    'formulas' => [
        'net_profit' => 'Net income − company expenses',
        'payroll_share' => 'Payroll ÷ net income, over 3 months',
        'sales_share' => '(Sales salaries + commissions + marketing) ÷ net income',
        'shared_share' => 'Shared department spending ÷ net income',
        'top_client_share' => 'The biggest client’s income ÷ net income',
        'break_even' => 'Loss ÷ net income',
        'recurring_share' => 'Recurring income ÷ gross collected',
        'overdue' => 'Receivables past their day and still not collected',
    ],

    'limits' => [
        'net_profit' => 'Warns after :limit losing months in a row',
        'payroll_share' => 'At most :limit%',
        'sales_share' => 'At most :limit%',
        'shared_share' => 'At most :limit%',
        'top_client_share' => 'At most :limit%',
        'break_even' => 'Warns on any loss',
        'recurring_share' => 'At least :limit%',
        'overdue' => 'Warns when more than :limit days late',
    ],

    'within' => 'Fine',
    'over' => 'Needs attention',
    'before' => 'The month before: :value',
    'no_income' => 'No income',
    'clear' => 'Every indicator is within its limit.',
    'alerts' => '{1} One indicator is outside its limit|[2,*] :count indicators are outside their limits',
];
