<?php

/*
| What comes round (§3-8 and §7): the rent and the subscriptions, and the
| clients' packages.
*/

return [
    'title' => 'Recurring',
    'subtitle' => "The rent, the subscriptions and the clients' packages, which come every month or every year without anybody having to remember.",
    'how' => "An expense arrives on its day waiting for approval, to confirm or correct. A client's package arrives as a receivable.",
    'empty' => 'Nothing recurring yet.',
    'confirm_delete' => 'Delete “:title”? What it has already raised stays where it is.',

    'kinds' => [
        'expense' => 'Expense',
        'receivable' => 'Client package',
    ],

    'frequencies' => [
        'monthly' => 'Every month',
        'yearly' => 'Every year',
    ],

    'fields' => [
        'kind' => 'Kind',
        'frequency' => 'How often',
        'next_on' => 'Next on',
        'ends_on' => 'Last on',
    ],

    'hints' => [
        'department' => "The category's department",
        'account' => 'The default account',
        'rate' => 'Converted at the last recorded rate on the day it is raised.',
    ],

    'actions' => [
        'create' => 'Add a recurring item',
        'edit' => 'Edit the recurring item',
    ],

    'messages' => [
        'saved' => 'Saved.',
        'deleted' => 'Deleted.',
    ],
];
