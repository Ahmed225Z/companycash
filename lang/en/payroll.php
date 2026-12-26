<?php

/*
| The payroll sheet, the advances and the commissions (§9).
*/

return [
    'title' => 'Payroll and advances',
    'subtitle' => "The month's sheet: salary, bonus and deduction are typed; the commission and the advance are read. Approving it files the expenses.",
    'month' => 'Month',
    'account' => 'Paid from',
    'empty' => 'Nobody was employed in this month.',
    'waiting' => ':count income movements in this month are still waiting for approval, so their commission is not in the sheet.',
    'approved_by' => 'Approved by :name on :date',
    'confirm_approve' => 'This files expenses of :net net on this month and closes the sheet. Go ahead?',

    'status' => [
        'draft' => 'Draft',
        'approved' => 'Approved',
    ],

    'columns' => [
        'employee' => 'Employee',
        'salary' => 'Salary',
        'bonus' => 'Bonus',
        'deduction' => 'Deduction',
        'commission' => 'Commission',
        'advance' => 'Advance',
        'net' => 'Net',
        'note' => 'Note',
        'total' => 'Total',
    ],

    'hints' => [
        'approved' => 'The sheet is approved and its expenses are filed. A correction starts by reopening it.',
        'reopen' => 'The expenses it filed are taken back, the advances are owed again, and the sheet is a draft.',
        'advance_month' => 'The month whose salary the advance comes off.',
    ],

    'advances' => [
        'title' => 'Advances',
        'subtitle' => "An advance is an expense the day it is paid, and it comes off that month's net — so it is never counted twice.",
        'form' => "Filed as an expense on the employee's department, and taken off the month you choose.",
        'none' => 'No advances outstanding.',
        'paid_on' => 'Paid on',
        'month' => 'Comes off',
        'given' => 'Given',
        'settled' => 'Taken back',
        'balance' => 'Outstanding',
    ],

    'actions' => [
        'approve' => 'Approve the sheet',
        'reopen' => 'Reopen the sheet',
        'advance' => 'New advance',
    ],

    'posted' => [
        'salary' => 'Salary for :month',
        'commission' => 'Commission for :month',
        'advance' => 'Advance on the salary for :month',
    ],

    'messages' => [
        'approved' => 'Sheet approved, and its expenses filed.',
        'reopened' => 'The sheet is a draft again and its expenses are gone.',
        'advanced' => 'Advance recorded.',
    ],

    'errors' => [
        'approved' => 'The sheet for :month is approved, so it cannot be changed.',
        'negative' => 'The deduction and the advance come to more than :name earned in the month.',
        'empty' => 'The sheet is empty: nobody on it is owed anything.',
        'future' => ':month has not come yet.',
        'duplicate' => ':name is already on the sheet for :month.',
        'amount' => 'An advance has to be more than zero.',
    ],
];
