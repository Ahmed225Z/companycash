<?php

namespace Database\Seeders;

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Organization\Models\Department;
use Illuminate\Database\Seeder;

/**
 * The category tree the specification names: Appendix B, verbatim.
 *
 * This is no longer a tree somebody invented to look plausible. The
 * twelve bands and the lines beneath them are the ones the SRS lists for
 * Xtreme (ملحق ب), and the department in brackets beside each band is in
 * the specification too — which is why the department now sits on the
 * node that names it rather than in a separate map off to one side. The
 * tree says where its own spending belongs.
 *
 * Two of the bands name no department, and that is the specification's
 * answer rather than a gap: salaries and advances are filed "by
 * employee", and nobody knows which team an employee was in until P12.7
 * records it. A category with no department hands the question to the
 * expense, which falls back to the shared department — so every expense
 * still has one.
 *
 * The last band is not a band a person maintains. "بنود نظامية" holds
 * the two categories other modules write into — a receivable written off
 * (§7) and a cost paid out of capital (§8) — and they are marked
 * `is_system`, which is what stops the categories screen from renaming,
 * moving or deleting them.
 *
 * Spending limits are left off here: DemoExpenseSeeder sets them once
 * there is history to measure them against.
 */
class ExpenseCategorySeeder extends Seeder
{
    /**
     * Appendix B.
     *
     * Each band carries its own presentation and type; the lines beneath
     * inherit the type. `department` is the department's slug, or null
     * where the specification says the department is the employee's.
     * `profile` is the monthly spending shape DemoExpenseSeeder reads —
     * [minimum, maximum, payments per month] — and only a leaf has one,
     * because spending is always filed at the bottom of the tree.
     *
     * @var list<array<string, mixed>>
     */
    public const TREE = [
        [
            'ar' => 'المرتبات',
            'en' => 'Salaries',
            'type' => 'fixed',
            'icon' => 'users',
            'color' => '#8B5CF6',
            // "حسب الموظف": the team is the employee's, not the band's.
            'department' => null,
            'children' => [
                ['ar' => 'مرتبات برمجة', 'en' => 'Engineering', 'department' => 'programming', 'profile' => [120000, 135000, 1]],
                ['ar' => 'مرتبات سوشيال', 'en' => 'Social media', 'department' => 'social-media', 'profile' => [45000, 52000, 1]],
                ['ar' => 'مرتبات سيلز', 'en' => 'Sales', 'department' => 'sales-marketing', 'profile' => [38000, 46000, 1]],
                ['ar' => 'مرتبات إدارة/HR', 'en' => 'Administration & HR', 'department' => 'administration', 'profile' => [38000, 42000, 1]],
                ['ar' => 'عمالة ونظافة ومندوب', 'en' => 'Support staff', 'department' => 'shared', 'profile' => [9000, 13000, 1]],
            ],
        ],

        [
            'ar' => 'سيرفرات واستضافة',
            'en' => 'Servers & hosting',
            'type' => 'subscription',
            'icon' => 'database',
            'color' => '#00D1B2',
            'department' => 'hosting',
            'children' => [
                ['ar' => 'سيرفرات', 'en' => 'Servers', 'profile' => [3000, 6500, 2]],
                ['ar' => 'WHMCS', 'en' => 'WHMCS', 'profile' => [1200, 1200, 1]],
                ['ar' => 'دومينات الشركة', 'en' => 'Company domains', 'profile' => [300, 1800, 2]],
            ],
        ],

        [
            'ar' => 'أدوات برمجة',
            'en' => 'Programming tools',
            'type' => 'subscription',
            'icon' => 'monitor',
            'color' => '#6D5BFF',
            'department' => 'programming',
            'children' => [
                ['ar' => 'WPML', 'en' => 'WPML', 'profile' => [900, 900, 1]],
                ['ar' => 'Elementor', 'en' => 'Elementor', 'profile' => [1100, 1100, 1]],
                ['ar' => 'ثيمات وبلجنات', 'en' => 'Themes & plugins', 'profile' => [500, 3500, 2]],
            ],
        ],

        [
            'ar' => 'تسويق الشركة',
            'en' => 'Company marketing',
            'type' => 'variable',
            'icon' => 'trending-up',
            'color' => '#EC4899',
            'department' => 'sales-marketing',
            'children' => [
                ['ar' => 'إعلانات اكستريم (فيسبوك/جوجل/لينكدإن)', 'en' => 'Xtreme ads', 'profile' => [8000, 26000, 3]],
                ['ar' => 'يلو بيدجز', 'en' => 'Yellow Pages', 'profile' => [1500, 1500, 1]],
                ['ar' => 'كروت ومطبوعات', 'en' => 'Cards & print', 'profile' => [600, 4000, 1]],
                ['ar' => 'إعلانات صحف', 'en' => 'Newspaper ads', 'profile' => [2000, 9000, 1]],
            ],
        ],

        [
            'ar' => 'توظيف',
            'en' => 'Recruitment',
            'type' => 'variable',
            'icon' => 'user-plus',
            'color' => '#0EA5E9',
            'department' => 'sales-marketing',
            'children' => [
                ['ar' => 'مواقع توظيف (وظف)', 'en' => 'Job boards', 'profile' => [1200, 4000, 1]],
                ['ar' => 'إعلانات البحث عن موظفين', 'en' => 'Hiring ads', 'profile' => [800, 3500, 1]],
            ],
        ],

        [
            'ar' => 'عمولات ومكافآت سيلز',
            'en' => 'Sales commissions & bonuses',
            'type' => 'variable',
            'icon' => 'banknote',
            'color' => '#F59E0B',
            'department' => 'sales-marketing',
            'children' => [
                ['ar' => 'عمولات', 'en' => 'Commissions', 'profile' => [6000, 22000, 2]],
                ['ar' => 'مكافآت سيلز', 'en' => 'Sales bonuses', 'profile' => [2000, 9000, 1]],
            ],
        ],

        [
            'ar' => 'مكافآت عامة',
            'en' => 'General bonuses',
            'type' => 'variable',
            'icon' => 'tag',
            'color' => '#A855F7',
            'department' => 'shared',
            'children' => [
                // No profile: a yearly bonus paid every month of the demo
                // history would be a yearly bonus nobody would believe.
                ['ar' => 'مكافآت سنوية', 'en' => 'Annual bonuses'],
                ['ar' => 'مكافآت مناسبات', 'en' => 'Occasion bonuses', 'profile' => [1000, 4000, 1]],
            ],
        ],

        [
            'ar' => 'تكلفة المكان',
            'en' => 'Place cost',
            'type' => 'fixed',
            'icon' => 'inbox',
            'color' => '#3B82F6',
            'department' => 'shared',
            'children' => [
                ['ar' => 'إيجار', 'en' => 'Rent', 'profile' => [45000, 45000, 1]],
                ['ar' => 'صيانة عمارة', 'en' => 'Building maintenance', 'profile' => [800, 5500, 2]],
                ['ar' => 'كهربا', 'en' => 'Electricity', 'profile' => [7000, 11500, 1]],
                ['ar' => 'نت', 'en' => 'Internet', 'profile' => [2200, 2200, 1]],
                ['ar' => 'نظافة', 'en' => 'Cleaning', 'profile' => [1200, 2500, 1]],
                ['ar' => 'صيانة أجهزة وتكييف', 'en' => 'Devices & AC maintenance', 'profile' => [1200, 7000, 2]],
                ['ar' => 'أثاث صغير', 'en' => 'Small furniture', 'profile' => [1500, 9000, 1]],
            ],
        ],

        [
            'ar' => 'مصاريف إدارية',
            'en' => 'Administrative expenses',
            'type' => 'variable',
            'icon' => 'receipt',
            'color' => '#14B8A6',
            'department' => 'shared',
            'children' => [
                ['ar' => 'موبايل', 'en' => 'Mobile lines', 'profile' => [1400, 2600, 2]],
                ['ar' => 'إيميلات', 'en' => 'Email', 'profile' => [900, 2600, 1]],
                ['ar' => 'Zoho', 'en' => 'Zoho', 'profile' => [1500, 1500, 1]],
                ['ar' => 'اشتراكات AI', 'en' => 'AI subscriptions', 'profile' => [3400, 5600, 2]],
                ['ar' => 'نثريات', 'en' => 'Sundries', 'profile' => [500, 3500, 3]],
                ['ar' => 'مواصلات', 'en' => 'Transport', 'profile' => [2500, 6000, 4]],
                ['ar' => 'ضيافة', 'en' => 'Hospitality', 'profile' => [1200, 4500, 4]],
            ],
        ],

        [
            'ar' => 'ضرايب ورسوم الشركة',
            'en' => 'Taxes & government fees',
            'type' => 'fixed',
            'icon' => 'file-text',
            'color' => '#94A3B8',
            'department' => 'shared',
            'children' => [
                ['ar' => 'ضريبة دخل', 'en' => 'Income tax', 'profile' => [6000, 18000, 1]],
                // No profile: the register is renewed, not spent monthly.
                ['ar' => 'سجل ضريبي', 'en' => 'Tax register'],
                ['ar' => 'رسوم حكومية', 'en' => 'Government fees', 'profile' => [1500, 6000, 1]],
            ],
        ],

        [
            'ar' => 'السلف',
            'en' => 'Advances',
            'type' => 'advance',
            'icon' => 'wallet',
            'color' => '#EF4444',
            // "باسم كل موظف", and the team is the employee's (P12.7).
            'department' => null,
            'children' => [
                ['ar' => 'أحمد أشرف', 'en' => 'Ahmed Ashraf', 'profile' => [2000, 9000, 2]],
                ['ar' => 'حسام', 'en' => 'Hossam', 'profile' => [1500, 7000, 2]],
                ['ar' => 'منة', 'en' => 'Menna', 'profile' => [1000, 5000, 1]],
                ['ar' => 'كريم', 'en' => 'Karim', 'profile' => [1000, 6000, 1]],
                ['ar' => 'شريف', 'en' => 'Sherif', 'profile' => [800, 4000, 1]],
            ],
        ],

        [
            'ar' => 'بنود نظامية',
            'en' => 'System categories',
            'type' => 'other',
            'icon' => 'shield-check',
            'color' => '#64748B',
            // Written by the receivables and capital screens, which name
            // the client's or the asset's department as they go.
            'department' => null,
            'system' => true,
            'children' => [
                ['ar' => 'ديون معدومة', 'en' => 'Bad debts', 'system' => true],
                ['ar' => 'مصروفات من رأس المال', 'en' => 'Capital-funded expenses', 'system' => true],
            ],
        ],
    ];

    /**
     * The departments by slug, read once rather than per category.
     *
     * @var array<string, int>
     */
    private array $departments = [];

    public function run(): void
    {
        $this->departments = Department::query()->pluck('id', 'slug')->all();

        foreach (self::TREE as $order => $node) {
            $this->createNode($node, null, $order);
        }
    }

    /**
     * Monthly spending profile for every leaf that has one, keyed by slug.
     *
     * @return array<string, array{int, int, int}>
     */
    public static function profiles(): array
    {
        $profiles = [];

        foreach (self::TREE as $node) {
            self::collectProfiles($node, null, $profiles);
        }

        return $profiles;
    }

    /**
     * The slug a node would carry: its own, under its parent's.
     *
     * @param  array<string, mixed>  $node
     */
    public static function slugFor(array $node, ?string $parentSlug = null): string
    {
        $slug = str($node['en'])->slug()->toString();

        return $parentSlug === null ? $slug : $parentSlug.'-'.$slug;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, array{int, int, int}>  $profiles
     */
    private static function collectProfiles(array $node, ?string $parentSlug, array &$profiles): void
    {
        $slug = self::slugFor($node, $parentSlug);
        $children = $node['children'] ?? [];

        if ($children === []) {
            if (isset($node['profile'])) {
                $profiles[$slug] = $node['profile'];
            }

            return;
        }

        foreach ($children as $child) {
            self::collectProfiles($child, $slug, $profiles);
        }
    }

    /**
     * @param  array<string, mixed>  $node
     */
    private function createNode(array $node, ?ExpenseCategory $parent, int $order, ?ExpenseType $inheritedType = null): void
    {
        // Bands carry their own type and presentation; the lines beneath
        // inherit the type and are drawn by the band above them.
        $isRoot = $parent === null;

        $category = ExpenseCategory::create([
            'parent_id' => $parent?->getKey(),
            'name_ar' => $node['ar'],
            'name_en' => $node['en'],
            'slug' => self::slugFor($node, $parent?->slug),
            'default_department_id' => $this->departmentFor($node, $parent),
            'icon' => $isRoot ? $node['icon'] : null,
            'color' => $isRoot ? $node['color'] : null,
            'type' => $isRoot ? ExpenseType::from($node['type']) : ($inheritedType ?? ExpenseType::Variable),
            'is_system' => $node['system'] ?? false,
            'is_active' => true,
            'sort_order' => $order,
            'depth' => $isRoot ? 0 : $parent->depth + 1,
            'path' => $isRoot ? '' : $parent->branch_path,
        ]);

        foreach ($node['children'] ?? [] as $childOrder => $child) {
            $this->createNode($child, $category, $childOrder, $category->type);
        }
    }

    /**
     * Where this node's spending belongs: what Appendix B says beside it,
     * and otherwise what the band above it says.
     *
     * A node whose band names none — salaries and advances, filed by
     * employee — gets none, which is the honest answer rather than a
     * wrong one. Department::forCategory then hands the expense the
     * shared department until P12.7 can name the employee's.
     *
     * @param  array<string, mixed>  $node
     */
    private function departmentFor(array $node, ?ExpenseCategory $parent): ?int
    {
        if (array_key_exists('department', $node)) {
            return $node['department'] === null
                ? null
                : ($this->departments[$node['department']] ?? null);
        }

        return $parent?->default_department_id;
    }
}
