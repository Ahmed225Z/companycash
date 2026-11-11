<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * The map of the system, written once.
 *
 * The sidebar draws it, the command palette searches it, and nothing else
 * is allowed to keep its own list — a screen that exists in one place and
 * not in the other is the oldest bug in any admin panel.
 *
 * The seven destinations are the ones the specification names, including
 * the three that have no screen yet (reports, import/export, settings).
 * They are still drawn, disabled: the shape of the system is part of what
 * the sidebar says, and hiding what has not been built yet teaches the
 * reader a map they will have to unlearn. `available` is read from the
 * router rather than written by hand, so an item wakes up on the day its
 * route is registered and not a commit later.
 */
class Navigation
{
    /**
     * Destination name => [route, translation key, icon, keyword key].
     *
     * The keywords exist for the palette: an Arabic reader looking for the
     * expenses screen may well type "expenses", and someone after the
     * trash may type "deleted".
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public const ITEMS = [
        'dashboard' => ['dashboard', 'common.dashboard', 'layout-dashboard', 'common.keywords.dashboard'],
        'expenses' => ['expenses.index', 'common.expenses', 'receipt', 'common.keywords.expenses'],
        'categories' => ['categories.index', 'common.categories', 'folder-tree', 'common.keywords.categories'],
        'limits' => ['limits.index', 'common.limits', 'alert-triangle', 'common.keywords.limits'],
        'reports' => ['reports.index', 'common.reports', 'chart-column', 'common.keywords.reports'],
        'data' => ['data.index', 'common.import_export', 'file-spreadsheet', 'common.keywords.data'],
        'settings' => ['settings.index', 'common.settings', 'settings', 'common.keywords.settings'],
        'trash' => ['trash.index', 'common.trash', 'trash-2', 'common.keywords.trash'],
    ];

    /**
     * Every destination, in the order the sidebar lists them.
     *
     * @return list<array{key: string, route: string, label: string, icon: string, keywords: string, url: ?string, available: bool, current: bool}>
     */
    public static function items(): array
    {
        return array_values(array_map(
            fn (array $item, string $key) => self::item($key, $item),
            self::ITEMS,
            array_keys(self::ITEMS),
        ));
    }

    /**
     * What the command palette offers: the destinations that exist.
     *
     * @return list<array{label: string, url: string, icon: string, keywords: string, group: string}>
     */
    public static function commands(): array
    {
        return array_values(array_map(
            fn (array $item) => [
                'label' => $item['label'],
                'url' => $item['url'],
                'icon' => $item['icon'],
                'keywords' => $item['keywords'],
                'group' => __('common.navigation_group'),
            ],
            array_filter(self::items(), fn (array $item) => $item['available']),
        ));
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string}  $item
     * @return array{key: string, route: string, label: string, icon: string, keywords: string, url: ?string, available: bool, current: bool}
     */
    private static function item(string $key, array $item): array
    {
        [$route, $label, $icon, $keywords] = $item;

        $available = Route::has($route);

        return [
            'key' => $key,
            'route' => $route,
            'label' => __($label),
            'icon' => $icon,
            'keywords' => __($keywords),
            'url' => $available ? route($route) : null,
            'available' => $available,
            'current' => $available && request()->routeIs($route),
        ];
    }
}
