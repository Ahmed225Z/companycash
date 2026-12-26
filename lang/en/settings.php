<?php

/*
| Settings. The field keys match App\Support\Settings::DEFAULTS one for one,
| and the group keys match its GROUPS, so the screen can be driven straight
| off those constants instead of a second list kept in step by hand.
*/

return [
    'title' => 'Settings',
    'subtitle' => 'System-wide settings: identity, language and the financial policies.',

    'groups' => [
        'general' => 'General',
        'localisation' => 'Language and display',
        'finance' => 'Finance',
        'tax' => 'Taxes and multipliers',
        'policy' => 'Approval and allocation',
        'alerts' => 'Alert thresholds',
    ],

    'fields' => [
        'company_name' => 'Company name',
        'company_logo' => 'Company logo',
        'default_currency' => 'Default currency',
        'default_locale' => 'Default language',
        'default_theme' => 'Default appearance',
        'numerals' => 'Numerals',
        'show_hijri' => 'Show the Hijri date',
        'fiscal_year_start_month' => 'Fiscal year starts in',
        'global_monthly_max' => 'Global monthly ceiling',
        'warn_threshold_percent' => 'Warning threshold',
        'vat_on_ad_spend_percent' => 'VAT on advertising spend',
        'extra_discount_percent' => 'Extra discount',
        'approval_required_above' => 'Income approval needed above',
        'expense_approval_required_above' => 'Expense approval needed above',
        'shared_allocation_method' => 'Shared expenses allocation',
        'alert_payroll_share_max' => 'Payroll share of income',
        'alert_sales_share_max' => 'Sales and marketing share of income',
        'alert_shared_share_max' => 'Shared expenses share of income',
        'alert_top_client_share_max' => 'Largest client concentration',
        'alert_recurring_share_min' => 'Minimum recurring income share',
        'alert_overdue_days' => 'Overdue receivable days',
        'alert_loss_months' => 'Consecutive loss months',
    ],

    'hints' => [
        'company_logo' => 'Appears on PDF reports and in the system header.',
        'default_locale' => 'The language a new user starts in; each user can change their own.',
        'default_theme' => 'A user can override this from the appearance switch.',
        'numerals' => 'Latin numerals are the default; Arabic ones are a display choice and never affect a calculation.',
        'show_hijri' => 'Shown alongside the Gregorian date, not instead of it.',
        'global_monthly_max' => 'Leave empty if there is no ceiling on company spending as a whole.',
        'warn_threshold_percent' => 'Reaching this share of a maximum raises the "approaching the limit" warning.',
        'fiscal_year_start_month' => 'Used by the yearly reports.',
        // The formats and the size are read from the code, so neither
        // the names nor the number is written here.
        'logo_file' => ':formats — :size MB at most.',
        'vat_on_ad_spend_percent' => 'Added to advertising spend before the extra discount (§6-أ).',
        'extra_discount_percent' => 'Added after the VAT in the advertising cost formula.',
        'approval_required_above' => 'An income movement above this amount (in pounds; the specification suggests 10,000) waits for approval before it reaches the reports. Leave it empty and every movement goes straight in.',
        'expense_approval_required_above' => 'An expense above this amount waits for approval before it reaches the reports and the limits, apart from the income threshold. Leave it empty and every expense goes straight in.',
        'shared_allocation_method' => 'How the spending of the shared department is spread over the teams in the departmental profit report.',
        'alert_payroll_share_max' => 'Warns when the payroll of the month passes this share of net income.',
        'alert_sales_share_max' => 'Sales salaries plus company marketing, as a share of income.',
        'alert_shared_share_max' => 'Shared expenses as a share of income.',
        'alert_top_client_share_max' => 'Warns when the share of income taken by the largest client passes this.',
        'alert_recurring_share_min' => 'Warns when recurring income — packages, hosting, maintenance — falls below this share of the total.',
        'alert_overdue_days' => 'Warns about receivables overdue by more than this many days.',
        'alert_loss_months' => 'Warns when the net profit has been negative this many months in a row.',
    ],

    'options' => [
        'share_none' => 'Not spread (stays in Shared)',
        'share_equal' => 'Equally over the teams',
        'share_revenue' => 'In proportion to the revenue of each team',
        'share_headcount' => 'In proportion to headcount',
        'numerals_latin' => 'Latin (0123)',
        'numerals_arabic' => 'Arabic (٠١٢٣)',
        'locale_ar' => 'العربية',
        'locale_en' => 'English',
    ],

    'messages' => [
        'saved' => 'Settings saved.',
        'logo_uploaded' => 'The company logo has been updated.',
        'logo_removed' => 'The company logo has been removed.',
        'reset' => 'That setting is back to its default.',
        'no_global_max' => 'No global monthly ceiling is set.',
        'no_approval' => 'No approval',
        'dated_saved' => '":name" recorded from :date.',
        'dated_removed' => 'That line of ":name" has been removed.',
    ],

    /*
    | The rates and thresholds that carry a date of effect (§2 principle
    | 7). A value starts applying on a day and what came before it stays
    | as it was — which is why the card shows the lines themselves rather
    | than only the figure in force.
    */
    'dated' => [
        'subtitle' => 'Each value here applies from a day, and the calculations already made do not change.',
        'value' => 'Value',
        'effective_from' => 'Applies from',
        'since' => 'since :date',
        'from' => 'from :date',
        'default' => 'the default',
        'confirm_remove' => 'Remove the ":name" line dated :date?',

        'actions' => [
            'change' => 'Change',
        ],

        'form' => [
            'title' => 'Change a setting',
            'subtitle' => 'The new value and the day it starts. Recording the same day again corrects it.',
        ],

        'hints' => [
            'money' => 'Leave it empty and no approval is needed.',
            'effective_from' => 'The day the new value starts applying — movements before it keep the old one.',
        ],
    ],

    'rates' => [
        'tax_on_revenue_rate' => 'Tax on revenue',
        'commission_rate' => 'Commission rate',
    ],

    'errors' => [
        'unknown_key' => 'There is no setting called ":key".',
        'not_dated' => '":name" holds a single value; it has no date of effect.',
    ],
];
