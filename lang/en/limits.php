<?php

return [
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
