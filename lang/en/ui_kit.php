<?php

/*
| English copy for the development-only component gallery.
|
| Sample values (expense names, category names) are deliberately left in
| Arabic in both files: they stand in for data, and the data in this system
| is Arabic whichever language the interface is wearing. What switches here
| is the chrome — which is the thing being reviewed.
*/

return [
    'title' => 'UI Kit',
    'subtitle' => 'Visual reference — development only',
    'direction' => 'Direction',
    'contents' => 'Contents',

    'sections' => [
        'palette' => 'Colour & surfaces',
        'typography' => 'Typography',
        'formatting' => 'Numbers & dates',
        'buttons' => 'Buttons',
        'badges' => 'Badges',
        'stat_cards' => 'Stat cards',
        'cards' => 'Cards',
        'forms' => 'Form controls',
        'table' => 'Table & pagination',
        'identity' => 'Avatars, breadcrumbs & tooltips',
        'progress' => 'Progress',
        'banners' => 'Alert banners',
        'overlays' => 'Overlays',
        'tabs' => 'Tabs',
        'charts' => 'Charts',
        'structure' => 'Tree & empty states',
        'icons' => 'Icons',
    ],

    'notes' => [
        'palette' => 'Every colour here is a token — no Blade file carries a hex.',
        'typography' => 'The typeface follows the language; figures stay tabular in both.',
        'formatting' => 'Every amount and date in the system is written in one place; the settings below decide its shape.',
        'buttons' => 'Four intents in three sizes, with icons and the loading and disabled states.',
        'stat_cards' => 'The arrow follows the number; the colour follows what the number means.',
        'forms' => 'Every field wears the same chrome, and finds its own error by name.',
        'table' => 'Sticky head, zebra rows, sortable columns.',
        'progress' => 'The colour comes from the limit status when one is given, otherwise from the percentage.',
        'overlays' => 'All native <dialog>: Escape closes, focus stays inside.',
        'charts' => 'Colours read from the tokens; the value axis follows the direction.',
        'icons' => ':count Lucide icons, all inlined.',
    ],

    'labels' => [
        'variants' => 'Variants',
        'sizes' => 'Sizes',
        'states' => 'States',
        'with_icons' => 'With icons',
        'surfaces' => 'Surfaces',
        'semantics' => 'Semantics',
        'brand' => 'Brand',
        'radii' => 'Radii',
        'shadows' => 'Shadows',

        'money' => 'Amount',
        'money_zero' => 'Zero',
        'money_negative' => 'Negative amount',
        'money_large' => 'Large amount (shortened)',
        'count_large' => 'Large count (shortened)',
        'date_short' => 'Short date',
        'date_medium' => 'Date',
        'date_long' => 'Long date',
        'date_month' => 'Month and year',
        'date_time' => 'Date and time',

        'expense_name' => 'Expense name',
        'search' => 'Search',
        'with_error' => 'Field with an error',
        'amount' => 'Amount',
        'category' => 'Category',
        'spent_at' => 'Date spent',
        'period' => 'Period',
        'disabled_field' => 'Disabled field',
        'notes' => 'Notes',
        'small' => 'Small',
        'large' => 'Large',

        'open_palette' => '⌘K',
        'open_modal' => 'Open modal',
        'open_drawer_end' => 'Drawer from the end',
        'open_drawer_start' => 'Drawer from the start',
        'actions' => 'Actions',
        'edit' => 'Edit',
        'export' => 'Export',
        'delete' => 'Delete',
        'cancel' => 'Cancel',
        'save' => 'Save',
        'button' => [
            'loading' => 'Loading',
            'disabled' => 'Disabled',
            'link' => 'Link',
            'inert_link' => 'Inert link',
            'trailing' => 'Trailing icon',
            'block' => 'Full width',
        ],

        'toast_success' => 'Success toast',
        'toast_danger' => 'Danger toast',

        'columns' => [
            'expense' => 'Expense',
            'category' => 'Category',
            'date' => 'Date',
            'amount' => 'Amount',
            'status' => 'Status',
        ],
    ],

    'demo' => [
        'card_title' => 'Card with a header',
        'card_subtitle' => 'A subtitle explaining the purpose',
        'card_body' => 'Content sits here. The padding comes from the spacing token and the corners from the card token.',
        'card_footer' => 'Updated today',
        'card_sheen' => 'Card with an inner wash',
        'card_sheen_body' => 'The same card with the faint gradient used on the KPI cards.',

        'kpi_month' => 'Spent this month',
        'kpi_daily' => 'Daily average',
        'kpi_count' => 'Transactions',
        'kpi_over' => 'Categories over their limit',
        'vs_last_month' => 'vs last month',

        'modal_title' => 'New expense',
        'modal_description' => 'Everything is required except the notes.',
        'drawer_title' => 'Category details',
        'drawer_description' => 'إيجارات — fixed category',
        'limit_usage' => 'Limit used',
        'overview' => 'Overview',
        'history' => 'History',
        'overview_body' => 'A fixed category with a monthly limit, counting everything beneath it.',
        'history_body' => 'Last edited today at 11:02.',

        'banner_over_title' => 'Two categories are over their monthly limit',
        'banner_over_body' => '«سفر» is 75% over and «ضيافة» is 12% over. Nothing was blocked — the warning is for information only.',
        'banner_over_action' => 'Review the categories',
        'banner_near_title' => 'A category is close to its limit',
        'banner_near_body' => '«مرافق» has reached 86% of its monthly limit.',
        'banner_info' => 'Last import finished today at 09:14 — 312 rows.',
        'banner_success' => 'The expense was saved.',

        'tab_month' => 'Month',
        'tab_quarter' => 'Quarter',
        'tab_year' => 'Year',
        'tab_month_body' => 'This month. Try the arrow keys.',
        'tab_quarter_body' => 'This quarter.',
        'tab_year_body' => 'The fiscal year.',

        'chart_monthly' => 'Monthly spending',
        'chart_top' => 'Top categories',
        'chart_share' => 'Share per category',
        'chart_trend' => 'Daily average trend',

        'tree_title' => 'Category tree',
        'empty_title' => 'No expenses in this period',
        'empty_description' => 'Change the period, or add the first expense.',
        'empty_add' => 'New expense',
        'empty_clear' => 'Clear filters',

        // The type specimen is deliberately bilingual in both files: it is
        // showing the Arabic and Latin faces side by side, not being read.
        'specimen' => 'المصروفات الشهرية — Monthly spending',
        'name_placeholder' => 'e.g. Head office rent',
        'invalid_value' => 'Not a valid value',
        'field_required' => 'This field is required.',

        'tooltip_limit' => 'The limit counts the category and everything under it',
        'tooltip_warning' => 'A warning never blocks saving',
    ],
];
