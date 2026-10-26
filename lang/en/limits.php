<?php

/*
| Limits. The 'warnings' group is the wording the product is judged on: a
| category over its maximum is reported, never blocked, so every line here
| is informative and none of it reads like a rejection.
*/

return [
    'title' => 'Limits and overruns',
    'subtitle' => 'Categories over their limit, approaching it, or still below their minimum.',

    'banner' => [
        'exceeded' => '{1} One category is over its maximum — :total over in total|[2,*] :count categories are over their maximum — :total over in total',
        'near_max' => '{1} One category is approaching its maximum|[2,*] :count categories are approaching their maximum',
        'under_min' => '{1} One category is below its minimum — :total short|[2,*] :count categories are below their minimum — :total short in total',
        'more' => '{1} And one more.|[2,*] And :count more.',
    ],

    'actions' => [
        'details' => 'View details',
    ],

    'bell' => [
        'exceeded' => '{1} One category is over its maximum — :total over|[2,*] :count categories are over their maximum — :total over in total',
        'clear' => 'No category is over its limit.',
    ],

    'fields' => [
        'min' => 'Minimum',
        'max' => 'Maximum',
        'spent' => 'Spent',
        'remaining' => 'Remaining',
        'over_amount' => 'Over by',
        'shortfall' => 'Short by',
        'percent_used' => 'Used',
        'period' => 'Limit period',
    ],

    'sections' => [
        'exceeded' => 'Categories over their maximum',
        'exceeded_empty' => 'No category is over its maximum.',
        'near_max' => 'Categories approaching their limit',
        'near_max_empty' => 'No category is close to its maximum.',
        'under_min' => 'Categories below their minimum',
        'under_min_empty' => 'Every category has reached its minimum.',
    ],

    'no_limit' => 'No limit set',
    'not_blocking' => 'This is a warning only — the expense is saved.',

    'override' => [
        'title' => 'Limit overrides',
        'subtitle' => 'A different limit that applies to one period only — a bigger electricity budget in summer, say.',
        'add' => 'Add an override',
        'period_start' => 'Period start',
        'period_end' => 'Period end',
        'reason' => 'Reason',
        'active_now' => 'In force now',
        'empty' => 'This category has no overrides.',
        'created' => 'The override has been added.',
        'deleted' => 'The override has been deleted.',
    ],

    'errors' => [
        'overlapping_override' => 'Another limit override already covers part of this period for the same category.',
        'backwards_period' => 'A period cannot end before it starts.',
        'min_above_max' => 'The minimum cannot be greater than the maximum.',
    ],

    'warnings' => [
        'exceeded' => '":name" is over its limit — limit: :max, spent: :spent, over by: :over (:percent%).',
        'near_max' => '":name" is approaching its limit — spent: :spent of :max (:percent%).',
        'under_min' => '":name" is below its minimum — spent: :spent of :min.',
    ],

    'periods' => [
        'daily' => 'Today',
        'weekly' => 'This week',
        'monthly' => 'This month',
        'yearly' => 'This year',
    ],
];
