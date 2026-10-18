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

    'payment_method' => [
        'cash' => 'Cash',
        'bank' => 'Bank transfer',
        'card' => 'Card',
        'wallet' => 'Wallet',
        'other' => 'Other',
    ],

    'limit_status' => [
        'under_min' => 'Below minimum',
        'normal' => 'Within limit',
        'near_max' => 'Approaching limit',
        'exceeded' => 'Over limit',
    ],
];
