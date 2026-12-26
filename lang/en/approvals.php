<?php

/*
| The approval screen: income and expenses in one place (§4 row 3). Each
| person sees only what they may approve.
*/

return [
    'title' => 'Approvals',
    'subtitle' => 'Movements above the approval threshold, out of the reports until they are approved. The office manager approves only what somebody else recorded; the general manager, any movement.',

    'income' => 'Income movements',
    'expenses' => 'Expenses',

    'columns' => [
        'date' => 'Date',
        'movement' => 'Movement',
        'recorded_by' => 'Recorded by',
        'amount' => 'Amount',
    ],

    'net' => 'Net :net',

    'empty' => [
        'income' => 'No income is waiting for you',
        'expenses' => 'No expense is waiting for you',
    ],

    'elsewhere' => '{1} One movement you recorded or edited is waiting for somebody else to approve it.|[2,*] :count movements you recorded or edited are waiting for somebody else to approve them.',

    'approved' => 'Approved: :amount is now in the reports.',
];
