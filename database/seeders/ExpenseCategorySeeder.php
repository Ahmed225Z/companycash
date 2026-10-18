<?php

namespace Database\Seeders;

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

/**
 * The category tree a company like Xtreme actually runs on.
 *
 * This is starting data rather than demo data: the structure is what the
 * accountant would have built by hand on day one. Spending limits are left
 * off here — DemoExpenseSeeder sets them once there is history to measure
 * them against.
 */
class ExpenseCategorySeeder extends Seeder
{
    /**
     * Monthly spending profile per leaf: [minimum, maximum, payments per month].
     */
    public const TREE = [
        ['الكهرباء', 'Electricity', 'fixed', 'zap', '#F59E0B', [7000, 11500, 1]],
        ['المياه', 'Water', 'fixed', 'droplet', '#38BDF8', [900, 1800, 1]],
        ['الإيجار', 'Rent', 'fixed', 'building-2', '#6D5BFF', [45000, 45000, 1]],
        ['رسوم حكومية', 'Government fees', 'fixed', 'landmark', '#94A3B8', [1500, 6000, 1]],

        ['الإنترنت والاتصالات', 'Internet & telecom', 'fixed', 'wifi', '#3B82F6', null, [
            ['باقة الإنترنت', 'Internet line', [2200, 2200, 1]],
            ['خطوط الموبايل', 'Mobile lines', [1400, 2600, 2]],
        ]],

        ['الاشتراكات', 'Subscriptions', 'subscription', 'credit-card', '#00D1B2', null, [
            ['أدوات الذكاء الاصطناعي', 'AI tools', null, [
                ['اشتراك Claude', 'Claude', [3400, 3400, 1]],
                ['اشتراك ChatGPT', 'ChatGPT', [1200, 1200, 1]],
            ]],
            ['أدوات التطوير', 'Developer tools', null, [
                ['اشتراك GitHub', 'GitHub', [2100, 2100, 1]],
                ['اشتراك Figma', 'Figma', [1800, 1800, 1]],
            ]],
            ['خدمات سحابية', 'Cloud services', null, [
                ['Google Workspace', 'Google Workspace', [2600, 2600, 1]],
                ['استضافة وخوادم', 'Hosting & servers', [3000, 6500, 2]],
            ]],
        ]],

        ['السلف', 'Advances', 'advance', 'hand-coins', '#EF4444', null, [
            ['أحمد أشرف', 'Ahmed Ashraf', [2000, 9000, 2]],
            ['حسام', 'Hossam', [1500, 7000, 2]],
            ['منة', 'Menna', [1000, 5000, 1]],
            ['كريم', 'Karim', [1000, 6000, 1]],
            ['شريف', 'Sherif', [800, 4000, 1]],
        ]],

        ['المرتبات', 'Salaries', 'fixed', 'users', '#8B5CF6', null, [
            ['فريق التطوير', 'Engineering', [120000, 135000, 1]],
            ['فريق التسويق', 'Marketing team', [45000, 52000, 1]],
            ['الإدارة', 'Administration', [38000, 42000, 1]],
        ]],

        ['الصيانة', 'Maintenance', 'variable', 'wrench', '#F97316', null, [
            ['صيانة الأجهزة', 'Equipment', [1200, 7000, 2]],
            ['صيانة المقر', 'Premises', [800, 5500, 2]],
        ]],

        ['المواصلات', 'Transport', 'variable', 'car', '#14B8A6', null, [
            ['وقود', 'Fuel', [2500, 6000, 4]],
            ['تاكسي وتطبيقات', 'Ride hailing', [900, 3500, 6]],
        ]],

        ['الضيافة', 'Hospitality', 'variable', 'coffee', '#A855F7', null, [
            ['بوفيه المكتب', 'Office pantry', [1200, 3200, 4]],
            ['ضيافة العملاء', 'Client hosting', [600, 4500, 2]],
        ]],

        ['التسويق', 'Marketing', 'variable', 'megaphone', '#EC4899', null, [
            ['إعلانات مدفوعة', 'Paid ads', [8000, 26000, 3]],
            ['محتوى وتصميم', 'Content & design', [3000, 12000, 2]],
        ]],

        ['أدوات ومعدات', 'Tools & equipment', 'variable', 'hammer', '#0EA5E9', [1500, 14000, 2]],
        ['متنوع', 'Miscellaneous', 'other', 'ellipsis', '#64748B', [500, 3500, 3]],
    ];

    public function run(): void
    {
        foreach (self::TREE as $index => $node) {
            $this->createNode($node, null, $index);
        }
    }

    /**
     * Monthly spending profile for every leaf, keyed by slug.
     *
     * Only leaves carry one: spending is always filed at the bottom of the
     * tree, and the parents get their totals by rollup.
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
     * @param  array<int, mixed>  $node
     * @param  array<string, array{int, int, int}>  $profiles
     */
    private static function collectProfiles(array $node, ?string $parentSlug, array &$profiles): void
    {
        $isRoot = $parentSlug === null;
        $slug = ($isRoot ? '' : $parentSlug.'-').str($node[1])->slug()->toString();

        $profile = $isRoot ? ($node[5] ?? null) : ($node[2] ?? null);
        $children = $isRoot ? ($node[6] ?? []) : ($node[3] ?? []);

        if ($children === []) {
            if ($profile !== null) {
                $profiles[$slug] = $profile;
            }

            return;
        }

        foreach ($children as $child) {
            self::collectProfiles($child, $slug, $profiles);
        }
    }

    /**
     * @param  array<int, mixed>  $node
     */
    private function createNode(array $node, ?ExpenseCategory $parent, int $order, ?ExpenseType $inheritedType = null): void
    {
        // Roots carry their own type and presentation; deeper nodes inherit them.
        $isRoot = $parent === null;

        [$nameAr, $nameEn] = $node;
        $type = $isRoot ? ExpenseType::from($node[2]) : ($inheritedType ?? ExpenseType::Variable);
        $icon = $isRoot ? $node[3] : null;
        $color = $isRoot ? $node[4] : null;
        $children = $isRoot ? ($node[6] ?? []) : ($node[3] ?? []);

        $category = ExpenseCategory::create([
            'parent_id' => $parent?->getKey(),
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'slug' => $this->slugFor($nameEn, $parent),
            'icon' => $icon,
            'color' => $color,
            'type' => $type,
            'is_active' => true,
            'sort_order' => $order,
            'depth' => $parent === null ? 0 : $parent->depth + 1,
            'path' => $parent === null ? '' : $parent->branch_path,
        ]);

        foreach ($children as $childOrder => $child) {
            $this->createNode($child, $category, $childOrder, $type);
        }
    }

    private function slugFor(string $nameEn, ?ExpenseCategory $parent): string
    {
        $slug = str($nameEn)->slug()->toString();

        return $parent === null ? $slug : $parent->slug.'-'.$slug;
    }
}
