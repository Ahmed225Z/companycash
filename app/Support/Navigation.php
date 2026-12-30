<?php

namespace App\Support;

use App\Domain\Access\Enums\Ability;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * The map of the system, written once.
 *
 * The sidebar draws it, the command palette searches it, and nothing else
 * is allowed to keep its own list — a screen that exists in one place and
 * not in the other is the oldest bug in any admin panel.
 *
 * Every destination also names the permission that opens it, which is the
 * same name the route guards itself with. So the sidebar is not a second
 * opinion about who may go where: `items()` is the map as this particular
 * person may read it, and a destination they cannot open is not drawn at
 * all rather than drawn and then refused at the door (D-073).
 *
 * `available` is read from the router rather than written by hand, so an
 * item wakes up on the day its route is registered and not a commit
 * later. A destination that is registered but not yet permitted to
 * anybody is still in `all()` — the whole map, which the tests and the
 * users screen read — and simply absent from `items()`.
 */
class Navigation
{
    /**
     * Destination name => [route, translation key, icon, keyword key, ability].
     *
     * The keywords exist for the palette: an Arabic reader looking for the
     * expenses screen may well type "expenses", and someone after the
     * trash may type "deleted".
     *
     * A null ability is a destination anybody signed in may open. There
     * is one: the person's own account.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: ?Ability}>
     */
    public const ITEMS = [
        'dashboard' => ['dashboard', 'common.dashboard', 'layout-dashboard', 'common.keywords.dashboard', Ability::ReadFinancialReports],
        'income' => ['income.index', 'common.income', 'hand-coins', 'common.keywords.income', Ability::RecordEntry],
        'expenses' => ['expenses.index', 'common.expenses', 'receipt', 'common.keywords.expenses', Ability::RecordEntry],
        'approvals' => ['approvals.index', 'common.approvals', 'check', 'common.keywords.approvals', Ability::ApproveEntry],
        'clients' => ['clients.index', 'common.clients', 'briefcase', 'common.keywords.clients', Ability::ManageOwnClients],
        'receivables' => ['receivables.index', 'common.receivables', 'inbox', 'common.keywords.receivables', Ability::RecordEntry],
        'recurring' => ['recurring.index', 'common.recurring', 'repeat', 'common.keywords.recurring', Ability::RecordEntry],
        'payroll' => ['payroll.index', 'common.payroll', 'banknote', 'common.keywords.payroll', Ability::ManagePayroll],
        'capital' => ['capital.index', 'common.capital', 'wallet', 'common.keywords.capital', Ability::ManageSettings],
        'categories' => ['categories.index', 'common.categories', 'folder-tree', 'common.keywords.categories', Ability::ManageSettings],
        'base_data' => ['base-data.index', 'common.base_data', 'database', 'common.keywords.base_data', Ability::ManageClients],
        'employees' => ['employees.index', 'common.employees', 'user-check', 'common.keywords.employees', Ability::ManageUsers],
        'limits' => ['limits.index', 'common.limits', 'alert-triangle', 'common.keywords.limits', Ability::ReadFinancialReports],
        'indicators' => ['indicators.index', 'common.indicators', 'trending-up', 'common.keywords.indicators', Ability::ReadFinancialReports],
        'my_sales' => ['my-sales.index', 'common.my_sales', 'trending-up', 'common.keywords.my_sales', Ability::ReadOwnSalesReports],
        'reports' => ['reports.index', 'common.reports', 'chart-column', 'common.keywords.reports', Ability::ReadFinancialReports],
        'periods' => ['periods.index', 'common.periods', 'lock', 'common.keywords.periods', Ability::LockPeriod],
        'data' => ['data.index', 'common.import_export', 'file-spreadsheet', 'common.keywords.data', Ability::ImportData],
        'users' => ['users.index', 'common.users', 'users', 'common.keywords.users', Ability::ManageUsers],
        'audit' => ['audit.index', 'common.audit', 'history', 'common.keywords.audit', Ability::ManageUsers],
        'settings' => ['settings.index', 'common.settings', 'settings', 'common.keywords.settings', Ability::ManageSettings],
        'trash' => ['trash.index', 'common.trash', 'trash-2', 'common.keywords.trash', Ability::ModifyEntry],
        'account' => ['account.index', 'common.account', 'user', 'common.keywords.account', null],
    ];

    /**
     * The screen being read, or null on one the map does not name.
     *
     * @return array{key: string, route: string, label: string, icon: string, keywords: string, url: ?string, available: bool, permitted: bool, current: bool}|null
     */
    public static function current(): ?array
    {
        foreach (self::items() as $item) {
            if ($item['current']) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Every destination, in the order the sidebar lists them.
     *
     * The whole map, whoever is reading it. This is the list the system
     * is checked against; what a person sees is items().
     *
     * @return list<array{key: string, route: string, label: string, icon: string, keywords: string, url: ?string, available: bool, permitted: bool, current: bool}>
     */
    public static function all(): array
    {
        return array_values(array_map(
            fn (array $item, string $key) => self::item($key, $item),
            self::ITEMS,
            array_keys(self::ITEMS),
        ));
    }

    /**
     * The destinations this person may open.
     *
     * @return list<array{key: string, route: string, label: string, icon: string, keywords: string, url: ?string, available: bool, permitted: bool, current: bool}>
     */
    public static function items(): array
    {
        return array_values(array_filter(
            self::all(),
            fn (array $item) => $item['permitted'],
        ));
    }

    /**
     * What the command palette offers: the destinations that exist and
     * that this person may open.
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
     * Where this person lands when they ask for nothing in particular.
     *
     * The first destination they may open, which is the dashboard for
     * anybody who reads the financial reports and the clients screen for
     * a salesperson — the screen P12.6 built for that role, and the one
     * it now lands on. Written as "the first one" rather than as a list
     * of roles, which is why that changed by itself the day the screen
     * was registered.
     */
    public static function landing(): string
    {
        foreach (self::items() as $item) {
            if ($item['available']) {
                return $item['url'];
            }
        }

        return route('account.index');
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: ?Ability}  $item
     * @return array{key: string, route: string, label: string, icon: string, keywords: string, url: ?string, available: bool, permitted: bool, current: bool}
     */
    private static function item(string $key, array $item): array
    {
        [$route, $label, $icon, $keywords, $ability] = $item;

        $available = Route::has($route);

        return [
            'key' => $key,
            'route' => $route,
            'label' => __($label),
            'icon' => $icon,
            'keywords' => __($keywords),
            'url' => $available ? route($route) : null,
            'available' => $available,
            'permitted' => $ability === null || Gate::allows($ability->value),
            'current' => $available && request()->routeIs($route),
        ];
    }
}
