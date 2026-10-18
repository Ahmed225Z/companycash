<?php

return [
    'errors' => [
        'self_parent' => '":name" cannot be its own parent.',
        'cycle' => '":name" cannot move into ":parent", which is one of its own sub-categories.',
        'too_deep' => 'The category tree allows at most :max levels.',
        'subtree_too_deep' => 'Moving ":name" here would pass the :max level limit, because it has sub-categories of its own.',
        'foreign_sibling' => 'Categories under different parents cannot be reordered in one go.',
    ],

    'deletion' => [
        'promote_children' => 'Move sub-categories up to the parent above',
        'delete_branch' => 'Delete the category and everything beneath it',
    ],
];
