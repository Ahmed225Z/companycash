<?php

/*
| Receivables (§7): what was agreed and has not arrived, how old each debt
| is, and the ones written off.
*/

return [
    'title' => 'Receivables',
    'subtitle' => 'What the clients owe. A receivable is not income: it enters the figures the day it is collected.',
    'all' => 'Any status',
    'empty' => 'No receivables here.',
    'overdue' => ':count receivables are more than :days days late, :total in all.',
    'late' => ':days days late',
    'option' => ':description — :remaining left (due :date)',
    'bad_debt_note' => 'Bad debt: a receivable of :amount that was due on :date',
    'collected_after_all' => 'Collection of a bad debt',

    'status' => [
        'open' => 'Open',
        'paid' => 'Collected',
        'bad_debt' => 'Bad debt',
    ],

    'ages' => [
        'not_due' => 'Not due yet',
        '0_30' => 'Up to 30 days',
        '31_90' => '31 to 90 days',
        'over_90' => 'Over 90 days',
    ],

    'fields' => [
        'due_at' => 'Due date',
        'amount' => 'Amount',
        'remaining' => 'Remaining',
        'status' => 'Status',
        'receivable' => 'Pays a receivable',
    ],

    'hints' => [
        'receivable' => 'Where this money pays a recorded receivable, choose it and it comes off what is left.',
    ],

    'form' => [
        'subtitle' => 'What the client agreed to pay, and when. It is not income until it is collected.',
    ],

    'actions' => [
        'create' => 'Add a receivable',
        'edit' => 'Edit the receivable',
        'collect' => 'Collect',
        'write_off' => 'Write off',
        'undo' => 'Undo the write-off',
    ],

    'confirm_write_off' => 'This files a bad debt expense of :amount for :client, dated today. Go ahead?',
    'confirm_undo' => 'The expense it filed is taken back and the receivable is open again. Go ahead?',
    'confirm_delete' => 'Delete the receivable “:description”?',

    'messages' => [
        'saved' => 'Receivable saved.',
        'deleted' => 'Receivable deleted.',
        'undone' => 'The receivable is open again and its expense is gone.',
        'written_off' => 'Written off, and what was left of it filed as an expense.',
    ],

    'errors' => [
        'amount' => 'A receivable has to be more than zero.',
        'below_paid' => 'That is less than what has already been collected (:paid).',
        'closed' => 'This receivable is closed, so it cannot be changed.',
        'has_payments' => '“:description” has collections on it (:count), so it cannot be deleted.',
        'another_client' => 'It has collections on it, so it cannot move to another client.',
    ],
];
