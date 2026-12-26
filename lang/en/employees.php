<?php

/*
| The employees (P12.7): the people the company pays, and the team each of
| them was on in each month.
|
| The payroll itself is P14. What this screen keeps is the row the payroll
| will be built on — the salary somebody is on, the day they started, the
| day they left — and the history that makes a report for an old month
| still read on the department of that month.
|
| The matrix in §4 has no row for the payroll, so the screen sits behind
| row 9, with the accounts and the change log: a salary and a hiring date
| belong to whoever decides who the people are (D-079).
*/

return [
    'title' => 'Employees',
    'subtitle' => 'Who the company pays: the job, the day they started, the salary they are on, and the team they are on — with every move kept, so the months behind it stay where they were.',

    'count' => '{0} No employees yet|{1} One employee|[2,*] :count employees',

    'no_account' => 'No account',
    'account_still_on' => 'Account still switched on',
    'left_on' => 'Left on :date',
    'sales_at' => 'Sales · :rate',
    'sales_without_rate' => 'Sales · no rate set',

    'columns' => [
        'employee' => 'Employee',
        'period' => 'Started',
    ],

    'filters' => [
        'search' => 'Name or job…',
    ],

    'states' => [
        'employed' => 'Still here',
        'left' => 'Left',
    ],

    'fields' => [
        'name' => 'Name',
        'job_title' => 'Job',
        'account' => 'Account',
        'department' => 'Department',
        'started_on' => 'Started on',
        'ended_on' => 'Left on',
        'salary' => 'Current salary',
        'is_sales' => 'Sells',
        'commission_rate' => 'Commission %',
        'commission_from' => 'Rate applies from',
        'state' => 'State',
        'from_date' => 'From',
    ],

    'hints' => [
        'job_title' => 'What they do. Left blank for the old years brought in from a file, which carry names and salaries and not always a title.',
        'department' => 'The team they start on. Moving them later is a dated line of its own, so the months behind it keep their department.',
        'started_on' => 'Their first day, which is also where their department history begins.',
        'ended_on' => 'Leave it empty for somebody still here. A date here does not switch their account off — that is done on the accounts screen.',
        'salary' => 'The salary they are on now, which is what the month’s payroll sheet opens with in P14.',
        'account' => 'The account they sign in with, if they do. One account belongs to one employee: the commission is read through it.',
        'is_sales' => 'A salesperson earns a commission on the income collected from their clients. Not the same thing as an account with the sales role, which is a permission.',
        'commission_rate' => 'Of the net income collected from their clients — on collection, not on signature.',
        'commission_from' => 'The rate carries a date of effect: the months before this day keep the old one.',
        'from_date' => 'The day the new team starts. Reports for the months before it stay on the old one.',
    ],

    'actions' => [
        'create' => 'Add employee',
        'history' => 'Departments',
        'move' => 'Record the move',
        'cancel_move' => 'Take back',
    ],

    'form' => [
        'create' => 'New employee',
        'edit' => 'Edit employee',
        'subtitle' => 'The name, the first day and the salary are what the payroll needs; the rest is filled in as it becomes known.',
    ],

    'history' => [
        'title' => 'Departments',
        'subtitle' => 'Where this person has worked.',
        'heading' => 'The moves so far',
        'choose' => 'Choose a department',
        'from' => 'From :date',
        'first_day' => 'First day',
        'confirm_cancel' => 'Take this move back out of the history? Use it for a move that was typed by mistake — a move that happened is corrected by moving them again from the day the correction applies.',
    ],

    'confirm_delete' => 'Delete the employee “:name”? Somebody who actually worked here is given a leaving date instead.',

    'empty' => [
        'title' => 'No employees yet',
        'body' => 'Add the first employee, and the payroll, the commissions and every department’s profit are read off these rows.',
        'no_matches' => 'No employee matches that.',
    ],

    'messages' => [
        'created' => '“:name” was added, from their first day on their first team.',
        'saved' => '“:name” was saved.',
        'deleted' => '“:name” was deleted.',
        'moved' => '“:name” was moved, and the months before it stay as they were.',
        'move_cancelled' => 'The move was taken back out of the history.',
    ],

    'errors' => [
        'in_use' => 'There are :count movements on “:name” (payroll, advances or income), so they cannot be deleted — record the day they left instead.',
        'account_taken' => 'That account already belongs to “:name”. One account is one employee, because the commission is read through it.',
        'left_before_starting' => 'The leaving date is before the starting date.',
        'move_before_start' => 'They started on :date, so there is no department to record before that.',
        'move_after_exit' => 'They left on :date, so there is no month after that to move them in.',
        'same_department' => 'They are already on “:name” that day, so there is nothing to record.',
        'first_move' => 'This is their first day, :date, and it stays: without it the months before the next move would have no department at all. To correct it, move them from that same date.',
    ],
];
