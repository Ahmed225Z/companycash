<?php

/*
| The categories screen: the tree, its form, and the questions asked before
| a category is deleted. The 'errors' group is raised by the domain layer
| (TreeException); what a deleted category reads once it is in the trash
| is in the trash's own group.
*/

return [
    'title' => 'Expense categories',
    'subtitle' => 'The category tree, its sub-categories, and the limits on each one.',

    'fields' => [
        'name_ar' => 'Arabic name',
        'name_en' => 'English name',
        'code' => 'Accounting code',
        'description' => 'Description',
        'icon' => 'Icon',
        'color' => 'Colour',
        'type' => 'Type',
        'default_department' => 'Default department',
        'parent' => 'Parent category',
        'min_limit' => 'Minimum limit',
        'max_limit' => 'Maximum limit',
        'limit_period' => 'Limit period',
        'limit_includes_children' => 'Count sub-categories towards the limit',
        'is_active' => 'Active',
    ],

    'hints' => [
        'name_en' => 'Optional — left empty it takes the Arabic name.',
        'code' => 'Optional — for matching the chart of accounts.',
        'color' => 'Used to tell this category apart in the charts.',
        'limits' => 'Passing the maximum is a warning only; it never blocks an expense from being saved.',
        'limit_includes_children' => 'When on, the limit applies to the category and everything beneath it.',
        'parent' => 'Leave empty to make this a top-level category.',
        'default_department' => 'Filled in on every expense recorded against this category — and still editable on the expense itself.',
        'is_active' => 'An inactive category is hidden when filing new expenses; its existing ones are kept.',
    ],

    'columns' => [
        'name' => 'Category',
        'type' => 'Type',
        'total' => 'Total',
        'limit' => 'Limit used',
        'status' => 'Status',
        'count' => 'Expenses',
    ],

    'filters' => [
        'search' => 'Search by name or code…',
        'period' => 'Period',
        'type' => 'All types',
        'status' => 'All statuses',
        'status_label' => 'Limit status',
        'activity' => 'All',
        'activity_label' => 'Activity',
        'view' => 'How the total is worked out',
    ],

    'actions' => [
        'add' => 'Add category',
        'add_child' => 'Add sub-category',
        'edit' => 'Edit category',
        'move' => 'Move category',
        'reorder' => 'Reorder',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
        'expand_all' => 'Expand all',
        'collapse_all' => 'Collapse all',
    ],

    'form' => [
        'create' => 'New category',
        'create_child' => 'Sub-category under ":parent"',
        'edit' => 'Editing ":name"',
        'subtitle' => 'Its name and type, where it sits in the tree, and what it may spend.',
        'basics' => 'The basics',
        'presentation' => 'Presentation',
        'limits' => 'Limits',
    ],

    'tree' => [
        'root' => 'Top-level category',
        'level' => 'Level :depth',
        'children_count' => '{0} No sub-categories|{1} One sub-category|[2,*] :count sub-categories',
        'rollup' => 'Cumulative',
        'own' => 'Direct',
        'no_limit' => 'No limit',
        // The two categories another module posts to (P12.4).
        'system' => 'System',
        'system_hint' => 'Written by the system itself — the receivables and the capital screens.',
        'system_locked' => 'Kept by the system',
        'limit_usage' => ':spent of :max — :period limit',
        'expand' => 'Expand ":name"',
        'collapse' => 'Collapse ":name"',
        'reading_rollup' => ':period — every figure here includes the category and everything beneath it.',
        'reading_own' => ':period — every figure here is the category’s own spending, without its children.',
        'own_total' => 'Own spending',
        'rollup_total' => 'Total with sub-categories',
        'reordered' => 'The new order has been saved.',
        'moved_within' => '":name" has been reordered within its level.',
        'moved_under' => '":name" has been moved under ":parent".',
        'moved_to_root' => '":name" is now a top-level category.',
    ],

    'deletion' => [
        'promote_children' => 'Move sub-categories up to the parent above',
        'delete_branch' => 'Delete the category and everything beneath it',
        'plain' => '":name" will be deleted.',
        'question' => '":name" has sub-categories. Choose how to delete it:',
        'strategy' => 'How to delete',
        'with_expenses' => '{1} One expense is filed under this category and will be deleted with it, recoverably.|[2,*] :count expenses are filed under this category and will be deleted with it, recoverably.',
        'recoverable' => 'Deletions can be undone from the trash.',
    ],

    'empty' => [
        'title' => 'No categories yet',
        'body' => 'Start with your first expense category — electricity, rent, advances.',
        'no_matches' => 'No category matches the search or the filters in force.',
    ],

    'messages' => [
        'created' => '":name" has been added.',
        'updated' => 'Changes to ":name" have been saved.',
        'move_undone' => 'The move has been undone.',
        'deleted' => '":name" has been deleted.',
    ],

    'errors' => [
        'self_parent' => '":name" cannot be its own parent.',
        'cycle' => '":name" cannot move into ":parent", which is one of its own sub-categories.',
        'too_deep' => 'The category tree allows at most :max levels.',
        'subtree_too_deep' => 'Moving ":name" here would pass the :max level limit, because it has sub-categories of its own.',
        'foreign_sibling' => 'Categories under different parents cannot be reordered in one go.',
        'system_category' => '":name" is a system category: it is written by the system itself, so it cannot be renamed, moved or deleted.',
    ],
];
