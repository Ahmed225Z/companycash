<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * P12.4 — the real tree moves in, and the spending already recorded
 * moves with it.
 *
 * The forty-one categories this system started with were generic on
 * purpose ("Electricity", "Water", "Miscellaneous"). Appendix B is the
 * tree Xtreme actually runs on, and it is not a rename: bands appear
 * that had no equivalent, bands disappear that the specification does
 * not keep, and the money filed under them has to end up somewhere
 * defensible. This migration is the "somewhere".
 *
 * Three readings decide everything it does:
 *
 *  1. **A tree is replaced, not re-seeded.** There are a thousand
 *     expenses standing on the old tree on the machine this runs on, and
 *     a migration that dropped the categories and let the seeder plant
 *     new ones would be a migration that deleted the ledger. Every old
 *     category names where its spending goes, and nothing is removed
 *     until its expenses have left.
 *
 *  2. **Where the two trees mean the same category, the row stays.**
 *     Appendix B keeps "السلف" with a line per employee and "المرتبات"
 *     with a line per team — so those rows are adopted and renamed in
 *     place, keeping their expenses, their limits and their ids. Only
 *     what Appendix B has no room for is re-filed.
 *
 *  3. **Where Appendix B names no leaf for an old one, the band is the
 *     answer.** Water is a cost of the place and the specification does
 *     not break it out, so it goes on "تكلفة المكان" itself rather than
 *     on whichever leaf was nearest. A parent is a true answer; a wrong
 *     leaf is a lie that reads as a fact in every report afterwards.
 *
 * The tree below is a frozen copy of the seeder's, not a read of it:
 * the seeder is the present and keeps changing, this is the day the
 * tree was replaced, and a migration that reads today's seeder is a
 * migration that stops meaning the same thing next week (the same
 * reading as the department map in P12.3).
 */
return new class extends Migration
{
    /**
     * Appendix B, as it stood the day the tree was replaced.
     *
     * @var list<array<string, mixed>>
     */
    private const TREE = [
        ['ar' => 'المرتبات', 'en' => 'Salaries', 'type' => 'fixed', 'icon' => 'users', 'color' => '#8B5CF6', 'department' => null, 'children' => [
            ['ar' => 'مرتبات برمجة', 'en' => 'Engineering', 'department' => 'programming'],
            ['ar' => 'مرتبات سوشيال', 'en' => 'Social media', 'department' => 'social-media'],
            ['ar' => 'مرتبات سيلز', 'en' => 'Sales', 'department' => 'sales-marketing'],
            ['ar' => 'مرتبات إدارة/HR', 'en' => 'Administration & HR', 'department' => 'administration'],
            ['ar' => 'عمالة ونظافة ومندوب', 'en' => 'Support staff', 'department' => 'shared'],
        ]],

        ['ar' => 'سيرفرات واستضافة', 'en' => 'Servers & hosting', 'type' => 'subscription', 'icon' => 'database', 'color' => '#00D1B2', 'department' => 'hosting', 'children' => [
            ['ar' => 'سيرفرات', 'en' => 'Servers'],
            ['ar' => 'WHMCS', 'en' => 'WHMCS'],
            ['ar' => 'دومينات الشركة', 'en' => 'Company domains'],
        ]],

        ['ar' => 'أدوات برمجة', 'en' => 'Programming tools', 'type' => 'subscription', 'icon' => 'monitor', 'color' => '#6D5BFF', 'department' => 'programming', 'children' => [
            ['ar' => 'WPML', 'en' => 'WPML'],
            ['ar' => 'Elementor', 'en' => 'Elementor'],
            ['ar' => 'ثيمات وبلجنات', 'en' => 'Themes & plugins'],
        ]],

        ['ar' => 'تسويق الشركة', 'en' => 'Company marketing', 'type' => 'variable', 'icon' => 'trending-up', 'color' => '#EC4899', 'department' => 'sales-marketing', 'children' => [
            ['ar' => 'إعلانات اكستريم (فيسبوك/جوجل/لينكدإن)', 'en' => 'Xtreme ads'],
            ['ar' => 'يلو بيدجز', 'en' => 'Yellow Pages'],
            ['ar' => 'كروت ومطبوعات', 'en' => 'Cards & print'],
            ['ar' => 'إعلانات صحف', 'en' => 'Newspaper ads'],
        ]],

        ['ar' => 'توظيف', 'en' => 'Recruitment', 'type' => 'variable', 'icon' => 'user-plus', 'color' => '#0EA5E9', 'department' => 'sales-marketing', 'children' => [
            ['ar' => 'مواقع توظيف (وظف)', 'en' => 'Job boards'],
            ['ar' => 'إعلانات البحث عن موظفين', 'en' => 'Hiring ads'],
        ]],

        ['ar' => 'عمولات ومكافآت سيلز', 'en' => 'Sales commissions & bonuses', 'type' => 'variable', 'icon' => 'banknote', 'color' => '#F59E0B', 'department' => 'sales-marketing', 'children' => [
            ['ar' => 'عمولات', 'en' => 'Commissions'],
            ['ar' => 'مكافآت سيلز', 'en' => 'Sales bonuses'],
        ]],

        ['ar' => 'مكافآت عامة', 'en' => 'General bonuses', 'type' => 'variable', 'icon' => 'tag', 'color' => '#A855F7', 'department' => 'shared', 'children' => [
            ['ar' => 'مكافآت سنوية', 'en' => 'Annual bonuses'],
            ['ar' => 'مكافآت مناسبات', 'en' => 'Occasion bonuses'],
        ]],

        ['ar' => 'تكلفة المكان', 'en' => 'Place cost', 'type' => 'fixed', 'icon' => 'inbox', 'color' => '#3B82F6', 'department' => 'shared', 'children' => [
            ['ar' => 'إيجار', 'en' => 'Rent'],
            ['ar' => 'صيانة عمارة', 'en' => 'Building maintenance'],
            ['ar' => 'كهربا', 'en' => 'Electricity'],
            ['ar' => 'نت', 'en' => 'Internet'],
            ['ar' => 'نظافة', 'en' => 'Cleaning'],
            ['ar' => 'صيانة أجهزة وتكييف', 'en' => 'Devices & AC maintenance'],
            ['ar' => 'أثاث صغير', 'en' => 'Small furniture'],
        ]],

        ['ar' => 'مصاريف إدارية', 'en' => 'Administrative expenses', 'type' => 'variable', 'icon' => 'receipt', 'color' => '#14B8A6', 'department' => 'shared', 'children' => [
            ['ar' => 'موبايل', 'en' => 'Mobile lines'],
            ['ar' => 'إيميلات', 'en' => 'Email'],
            ['ar' => 'Zoho', 'en' => 'Zoho'],
            ['ar' => 'اشتراكات AI', 'en' => 'AI subscriptions'],
            ['ar' => 'نثريات', 'en' => 'Sundries'],
            ['ar' => 'مواصلات', 'en' => 'Transport'],
            ['ar' => 'ضيافة', 'en' => 'Hospitality'],
        ]],

        ['ar' => 'ضرايب ورسوم الشركة', 'en' => 'Taxes & government fees', 'type' => 'fixed', 'icon' => 'file-text', 'color' => '#94A3B8', 'department' => 'shared', 'children' => [
            ['ar' => 'ضريبة دخل', 'en' => 'Income tax'],
            ['ar' => 'سجل ضريبي', 'en' => 'Tax register'],
            ['ar' => 'رسوم حكومية', 'en' => 'Government fees'],
        ]],

        ['ar' => 'السلف', 'en' => 'Advances', 'type' => 'advance', 'icon' => 'wallet', 'color' => '#EF4444', 'department' => null, 'children' => [
            ['ar' => 'أحمد أشرف', 'en' => 'Ahmed Ashraf'],
            ['ar' => 'حسام', 'en' => 'Hossam'],
            ['ar' => 'منة', 'en' => 'Menna'],
            ['ar' => 'كريم', 'en' => 'Karim'],
            ['ar' => 'شريف', 'en' => 'Sherif'],
        ]],

        ['ar' => 'بنود نظامية', 'en' => 'System categories', 'type' => 'other', 'icon' => 'shield-check', 'color' => '#64748B', 'department' => null, 'system' => true, 'children' => [
            ['ar' => 'ديون معدومة', 'en' => 'Bad debts', 'system' => true],
            ['ar' => 'مصروفات من رأس المال', 'en' => 'Capital-funded expenses', 'system' => true],
        ]],
    ];

    /**
     * Where each category of the starting tree sends its spending.
     *
     * Keyed by the old slug, valued by the new one. Eight rows are
     * missing from this list on purpose — "advances", its five people,
     * "salaries" and "salaries-engineering" keep both their slug and
     * their row, because Appendix B asks for the same category.
     *
     * The targets that are bands rather than leaves are the ones
     * Appendix B has no leaf for: water and the maintenance band under
     * "تكلفة المكان", the old developer tools under "أدوات برمجة", the
     * subscriptions band under "مصاريف إدارية", and "محتوى وتصميم"
     * under "تسويق الشركة".
     *
     * @var array<string, string>
     */
    private const REFILED = [
        'electricity' => 'place-cost-electricity',
        'water' => 'place-cost',
        'rent' => 'place-cost-rent',
        'government-fees' => 'taxes-government-fees-government-fees',

        'internet-telecom' => 'place-cost',
        'internet-telecom-internet-line' => 'place-cost-internet',
        'internet-telecom-mobile-lines' => 'administrative-expenses-mobile-lines',

        'subscriptions' => 'administrative-expenses',
        'subscriptions-ai-tools' => 'administrative-expenses-ai-subscriptions',
        'subscriptions-ai-tools-claude' => 'administrative-expenses-ai-subscriptions',
        'subscriptions-ai-tools-chatgpt' => 'administrative-expenses-ai-subscriptions',
        'subscriptions-developer-tools' => 'programming-tools',
        'subscriptions-developer-tools-github' => 'programming-tools',
        'subscriptions-developer-tools-figma' => 'programming-tools',
        'subscriptions-cloud-services' => 'servers-hosting',
        'subscriptions-cloud-services-google-workspace' => 'administrative-expenses-email',
        'subscriptions-cloud-services-hosting-servers' => 'servers-hosting-servers',

        'salaries-marketing-team' => 'salaries-sales',
        'salaries-administration' => 'salaries-administration-hr',

        'maintenance' => 'place-cost',
        'maintenance-equipment' => 'place-cost-devices-ac-maintenance',
        'maintenance-premises' => 'place-cost-building-maintenance',

        'transport' => 'administrative-expenses-transport',
        'transport-fuel' => 'administrative-expenses-transport',
        'transport-ride-hailing' => 'administrative-expenses-transport',

        'hospitality' => 'administrative-expenses-hospitality',
        'hospitality-office-pantry' => 'administrative-expenses-hospitality',
        'hospitality-client-hosting' => 'administrative-expenses-hospitality',

        'marketing' => 'company-marketing',
        'marketing-paid-ads' => 'company-marketing-xtreme-ads',
        'marketing-content-design' => 'company-marketing',

        'tools-equipment' => 'place-cost-small-furniture',
        'miscellaneous' => 'administrative-expenses-sundries',
    ];

    /**
     * Enough of the old roots to be sure this is the starting tree and
     * not somebody's own category that happens to share a name.
     */
    private const PROBE = ['electricity', 'water', 'rent', 'subscriptions', 'maintenance', 'miscellaneous'];

    public function up(): void
    {
        if (! $this->startingTreeIsHere()) {
            // A database that never had the generic tree — a fresh
            // install, where the seeder plants Appendix B itself. There
            // is nothing to replace and nothing to re-file.
            return;
        }

        DB::transaction(function (): void {
            $planted = $this->plant();

            $this->refile($planted);
        });
    }

    /**
     * One way only, and said out loud rather than pretended otherwise.
     *
     * The old tree's rows are gone and their ids are not kept, so there
     * is no honest way to put the spending back where it was. The way
     * back is the backup the system already takes (app/Backups), which
     * carries the categories and the expenses together. Rolling this
     * migration back is therefore a no-op rather than a lie: the tree
     * the database holds afterwards is the tree.
     */
    public function down(): void
    {
        //
    }

    private function startingTreeIsHere(): bool
    {
        return DB::table('expense_categories')
            ->whereIn('slug', self::PROBE)
            ->count() >= 3;
    }

    /**
     * Put Appendix B in the table, adopting any row already answering to
     * a slug it needs.
     *
     * @return array<string, int> the new tree's ids, by slug
     */
    private function plant(): array
    {
        $departments = DB::table('departments')->pluck('id', 'slug');
        $planted = [];

        foreach (self::TREE as $order => $root) {
            $rootId = $this->write($root, null, $order, $departments, $planted);

            foreach ($root['children'] as $childOrder => $child) {
                $this->write($child, [
                    'id' => $rootId,
                    'slug' => Str::slug($root['en']),
                    'type' => $root['type'],
                    'department' => $root['department'],
                    'system' => $root['system'] ?? false,
                ], $childOrder, $departments, $planted);
            }
        }

        return $planted;
    }

    /**
     * One node: inserted, or updated in place where its slug is already
     * taken by the category it is replacing.
     *
     * @param  array<string, mixed>  $node
     * @param  array{id: int, slug: string, type: string, department: ?string, system: bool}|null  $parent
     * @param  Collection<string, int>  $departments
     * @param  array<string, int>  $planted
     */
    private function write(array $node, ?array $parent, int $order, $departments, array &$planted): int
    {
        $slug = $parent === null
            ? Str::slug($node['en'])
            : $parent['slug'].'-'.Str::slug($node['en']);

        $department = array_key_exists('department', $node)
            ? $node['department']
            : $parent['department'] ?? null;

        $attributes = [
            'parent_id' => $parent['id'] ?? null,
            'name_ar' => $node['ar'],
            'name_en' => $node['en'],
            'default_department_id' => $department === null ? null : $departments->get($department),
            'icon' => $parent === null ? $node['icon'] : null,
            'color' => $parent === null ? $node['color'] : null,
            'type' => $parent === null ? $node['type'] : $parent['type'],
            'is_system' => ($node['system'] ?? $parent['system'] ?? false) ? 1 : 0,
            'is_active' => 1,
            'sort_order' => $order,
            'depth' => $parent === null ? 0 : 1,
            'path' => $parent === null ? '' : (string) $parent['id'],
            'updated_at' => now(),
        ];

        $existing = DB::table('expense_categories')->where('slug', $slug)->first(['id']);

        if ($existing === null) {
            $id = (int) DB::table('expense_categories')->insertGetId([
                ...$attributes,
                'slug' => $slug,
                'created_at' => now(),
            ]);
        } else {
            $id = (int) $existing->id;

            // Adopted: the same category under a new name, keeping its
            // expenses and its limits. Brought back out of the trash if
            // somebody had put it there — Appendix B needs it.
            DB::table('expense_categories')->where('id', $id)->update([
                ...$attributes,
                'deleted_at' => null,
            ]);
        }

        $planted[$slug] = $id;

        return $id;
    }

    /**
     * Move the spending off the categories Appendix B does not keep, and
     * then take those categories out of the tree.
     *
     * Deepest first, so a band is only looked at once its lines have
     * already gone — which is what lets it be deleted rather than left
     * standing empty.
     *
     * @param  array<string, int>  $planted
     */
    private function refile(array $planted): void
    {
        $old = DB::table('expense_categories')
            ->whereIn('slug', array_keys(self::REFILED))
            ->orderByDesc('depth')
            ->get(['id', 'slug']);

        foreach ($old as $category) {
            $target = $planted[self::REFILED[$category->slug]] ?? null;

            if ($target === null) {
                continue;
            }

            // Trashed expenses move too: a row in the trash comes back
            // under the category it was filed in, and that category is
            // about to stop existing.
            DB::table('expenses')
                ->where('expense_category_id', $category->id)
                ->update(['expense_category_id' => $target, 'updated_at' => now()]);

            // A limit for one month of a category that is going. Nothing
            // else points at these, and the limit of a category nobody
            // can file under is not a limit.
            DB::table('category_limit_overrides')
                ->where('expense_category_id', $category->id)
                ->delete();

            $this->remove((int) $category->id);
        }
    }

    /**
     * Take one old category out — unless something unexpected is still
     * standing on it.
     *
     * A category somebody added by hand under "Subscriptions" is not
     * this migration's to delete, and neither is an expense that arrived
     * between the two statements above. Either way the row is deactivated
     * instead: out of the pickers and the tree, still there to be looked
     * at.
     */
    private function remove(int $id): void
    {
        $standing = DB::table('expense_categories')->where('parent_id', $id)->count()
            + DB::table('expenses')->where('expense_category_id', $id)->count();

        if ($standing > 0) {
            DB::table('expense_categories')->where('id', $id)->update([
                'is_active' => 0,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('expense_categories')->where('id', $id)->delete();
    }
};
