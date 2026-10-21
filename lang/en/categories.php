<?php

/*
| The categories screen: the tree, its form, and the questions asked before
| a category is deleted. The 'errors' group is raised by the domain layer
| (TreeException) and is the one part of this file already in use.
*/

return [
    'title' => 'Expense categories',
    'subtitle' => 'The category tree, its sub-categories, and the limits on each one.',
    'item' => 'Category',

    'fields' => [
        'name_ar' => 'Arabic name',
        'name_en' => 'English name',
        'code' => 'Accounting code',
        'description' => 'Description',
        'icon' => 'Icon',
        'color' => 'Colour',
        'type' => 'Type',
        'parent' => 'Parent category',
        'min_limit' => 'Minimum limit',
        'max_limit' => 'Maximum limit',
        'limit_period' => 'Limit period',
        'limit_includes_children' => 'Count sub-categories towards the limit',
        'is_active' => 'Active',
        'sort_order' => 'Order',
    ],

    'hints' => [
        'code' => 'Optional — for matching the chart of accounts.',
        'color' => 'Used to tell this category apart in the charts.',
        'limits' => 'Passing the maximum is a warning only; it never blocks an expense from being saved.',
        'limit_includes_children' => 'When on, the limit applies to the category and everything beneath it.',
        'parent' => 'Leave empty to make this a top-level category.',
        'is_active' => 'An inactive category is hidden when filing new expenses; its existing ones are kept.',
    ],

    'actions' => [
        'add' => 'Add category',
        'add_child' => 'Add sub-category',
        'edit' => 'Edit category',
        'move' => 'Move category',
        'reorder' => 'Reorder',
        'show_inactive' => 'Show inactive categories',
        'expand_all' => 'Expand all',
        'collapse_all' => 'Collapse all',
    ],

    'tree' => [
        'root' => 'Top-level category',
        'level' => 'Level :depth',
        'children_count' => '{0} No sub-categories|{1} One sub-category|[2,*] :count sub-categories',
        'own_total' => 'Own spending',
        'rollup_total' => 'Total with sub-categories',
        'reordered' => 'The new order has been saved.',
    ],

    'deletion' => [
        'promote_children' => 'Move sub-categories up to the parent above',
        'delete_branch' => 'Delete the category and everything beneath it',
        'question' => '":name" has sub-categories. Choose how to delete it:',
        'strategy' => 'How to delete',
        'with_expenses' => '{1} One expense is filed under this category and will be deleted with it, recoverably.|[2,*] :count expenses are filed under this category and will be deleted with it, recoverably.',
        'recoverable' => 'Deletions can be undone from the trash.',
    ],

    'trash' => [
        'title' => 'Deleted categories',
        'empty' => 'No deleted categories.',
        'restored_with_branch' => 'The category and all of its sub-categories have been restored.',
    ],

    'empty' => [
        'title' => 'No categories yet',
        'body' => 'Start with your first expense category — electricity, rent, advances.',
    ],

    'messages' => [
        'created' => '":name" has been added.',
        'updated' => 'Changes to ":name" have been saved.',
        'moved' => '":name" has been moved.',
        'deleted' => '":name" has been deleted.',
        'restored' => '":name" has been restored.',
    ],

    'errors' => [
        'self_parent' => '":name" cannot be its own parent.',
        'cycle' => '":name" cannot move into ":parent", which is one of its own sub-categories.',
        'too_deep' => 'The category tree allows at most :max levels.',
        'subtree_too_deep' => 'Moving ":name" here would pass the :max level limit, because it has sub-categories of its own.',
        'foreign_sibling' => 'Categories under different parents cannot be reordered in one go.',
    ],
];
