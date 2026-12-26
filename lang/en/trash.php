<?php

/*
| The trash. Half of it is about restoring and half about erasing, and the
| difference between the two is the whole point: the restore wording is
| quiet, the erase wording says plainly that nothing comes back — once,
| without theatrics.
|
| The 'reasons' are written as statements rather than apologies: they say
| what is in the way and leave the next step to the reader.
*/

return [
    'title' => 'Trash',
    'subtitle' => 'Everything that was deleted — none of it counts towards any figure until it is restored.',

    'search' => 'Search the trash…',
    'select_row' => 'Select item',
    'selected' => 'Selected: :count',
    'unknown_hand' => 'Unknown',
    'footnote' => 'Items here are kept as they were, and appear in no expense list and no statistic.',

    'columns' => [
        'item' => 'Item',
        'deleted_by' => 'Deleted by',
    ],

    'actions' => [
        'restore_selected' => 'Restore selected',
        'purge' => 'Delete permanently',
        'purge_selected' => 'Delete selected permanently',
    ],

    'purge' => [
        'title' => 'Delete permanently',
        'description' => 'The row is erased from the database, and any attachment with it.',
        'counted' => '{1} One item will be erased permanently.|[2,*] :count items will be erased permanently.',
        'acknowledge' => 'I understand that a permanent delete cannot be undone',
    ],

    'reasons' => [
        'category_trashed' => 'Its category is in the trash — restore the category first.',
        'branch' => 'Categories still sit under it.',
        'expenses' => 'Spending is still filed against it.',
    ],

    'messages' => [
        'restored' => '{1} One item restored.|[2,*] :count items restored.',
        'purged' => '{1} One item erased permanently.|[2,*] :count items erased permanently.',
    ],

    'errors' => [
        'category_trashed' => 'The expense cannot come back before the category it is filed under.',
        'category_has_branch' => 'A category with categories under it cannot be erased — erase those first.',
        'category_has_expenses' => 'A category that still holds spending cannot be erased.',
        'outside_window' => 'You may only touch movements of the last :days days. Ask the manager for this one.',
        'system_owned' => 'The system filed this from the payroll or from a bad debt, so it comes back from that screen.',
        'not_permitted' => 'This one is the manager’s to restore or erase.',
    ],

    'empty' => [
        'title' => 'The trash is empty.',
        'body' => 'Anything deleted from the categories or the expenses appears here, and can be restored.',
        'no_matches' => 'Nothing in the trash matches that search.',
    ],
];
