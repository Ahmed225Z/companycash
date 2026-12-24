<?php

/*
| Closing the months (§4): a month is closed once it has been reviewed,
| and after that only the manager edits in it, with a reason that goes on
| the trail.
*/

return [
    'title' => 'Month closing',
    'subtitle' => 'A reviewed month is closed over its expenses and its income together. After that only the manager edits in it, and every edit carries a written reason.',

    'year' => 'Year',

    'columns' => [
        'month' => 'Month',
        'expenses' => 'Expenses',
        'income' => 'Income movements',
        'status' => 'Status',
    ],

    'status' => [
        'open' => 'Open',
        'closed' => 'Closed',
        'running' => 'Not over yet',
        'waiting' => '{1} One movement waiting for approval|[2,*] :count movements waiting for approval',
        'closed_by' => 'Closed by :name on :date',
        'closed_at' => 'Closed on :date',
    ],

    'actions' => [
        'lock' => 'Close the month',
        'unlock' => 'Open the month',
    ],

    'confirm_lock' => 'Close :month? After that only the manager can edit in it or open it again.',

    'unlock' => [
        'title' => 'Open :month',
        'description' => 'The month can be edited again without a reason, until it is closed once more.',
        'reason' => 'Why the month is being opened',
    ],

    'restore' => [
        'title' => 'Restore into a closed month',
        'description' => 'This changes the figures of a month that was reviewed and closed.',
    ],

    'reason' => [
        'label' => 'Reason for the change',
        'hint' => 'This month is closed. A reason is required and is kept in the change log.',
    ],

    'messages' => [
        'locked' => ':month is closed.',
        'unlocked' => ':month is open, and the reason was recorded.',
    ],

    'errors' => [
        'closed' => ':month is closed, and only the manager may edit in it.',
        'reason' => ':month is closed — write the reason for the change.',
        'reason_missing' => 'Write the reason.',
        'use_full_form' => 'This month is closed and needs a reason — record the expense from the full form.',
        'not_over' => ':month is not over yet. A month is closed once it has ended and been reviewed.',
        'already_closed' => ':month is already closed.',
        'waiting' => '{1} :month has an income movement waiting for approval — approve it or delete it first.|[2,*] :month has :count income movements waiting for approval — approve them or delete them first.',
    ],
];
