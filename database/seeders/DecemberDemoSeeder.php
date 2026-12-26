<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Actions\CreateClient;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Treasury\Actions\RecordExchangeRate;
use App\Domain\Treasury\Models\Account;
use App\Domain\Treasury\Models\ExchangeRate;
use App\Models\User;
use App\Support\AnalyticsCache;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * December 2026, worked by the three demo accounts.
 *
 * Every row goes through the action a screen would use, signed in as the
 * account that would have typed it and on the day it would have been
 * typed: the salesperson adds their own clients, the office manager and the
 * manager record the money. So the audit trail, the ownership of a client
 * and the net on a collection are the system's own work.
 *
 * Nothing is dated in the future, and a row that is already there is left
 * alone. Running it again later in the month adds only the days that have
 * passed since. Not called by DatabaseSeeder:
 *
 *     php artisan db:seed --class=DecemberDemoSeeder
 */
class DecemberDemoSeeder extends Seeder
{
    private const MONTH = '2026-12-';

    private const MANAGER = AdminUserSeeder::EMAIL;

    private const OFFICE_MANAGER = AdminUserSeeder::OFFICE_MANAGER_EMAIL;

    private const SALES = AdminUserSeeder::SALES_EMAIL;

    /** day, currency, rate */
    private const RATES = [
        [1, 'USD', '48.6000'],
        [14, 'USD', '49.1000'],
        [21, 'USD', '49.3500'],
        [28, 'USD', '49.5000'],
    ];

    /**
     * key => day, who adds it, name, company, phone, country, currency,
     * source, whether the demo salesperson owns it, status
     */
    private const CLIENTS = [
        'nile' => [1, self::SALES, 'هاني فؤاد', 'النيل للمقاولات (تجريبي)', '01000000101', 'مصر', 'EGP', 'facebook', true, 'active'],
        'smile' => [1, self::SALES, 'د. ريم عادل', 'عيادات سمايل (تجريبي)', '01000000102', 'مصر', 'EGP', 'google', true, 'active'],
        'gulf' => [2, self::OFFICE_MANAGER, 'فهد العتيبي', 'Gulf Trade Demo', '01000000103', 'السعودية', 'USD', 'linkedin', true, 'active'],
        'tasty' => [3, self::SALES, 'مروان سامي', 'مطاعم تيستي (تجريبي)', '01000000104', 'مصر', 'EGP', 'referral', true, 'active'],
        'academy' => [6, self::MANAGER, 'سلمى حسن', 'أكاديمية المستقبل (تجريبي)', '01000000105', 'مصر', 'EGP', 'network', false, 'active'],
        'orient' => [8, self::SALES, 'طارق منير', 'أورينت للأثاث (تجريبي)', '01000000106', 'مصر', 'EGP', 'website', true, 'active'],
        'bright' => [10, self::OFFICE_MANAGER, 'Sara Collins', 'Bright Demo LLC', '01000000107', 'الإمارات', 'USD', 'website', false, 'active'],
        'pharma' => [15, self::SALES, 'ياسر كمال', 'فارما بلس (تجريبي)', '01000000108', 'مصر', 'EGP', 'yellow-pages', true, 'active'],
        'travel' => [16, self::SALES, 'نهى جلال', 'رحلات سفاري (تجريبي)', '01000000109', 'مصر', 'EGP', 'facebook', true, 'stopped'],
    ];

    /**
     * day, who, client, service, description, amount, currency, account,
     * tax invoice, costs as [type, amount, account, vendor]
     */
    private const INCOME = [
        [1, self::OFFICE_MANAGER, 'nile', 'development', 'موقع الشركة — دفعة مقدمة', 35000, 'EGP', 'bank', true, []],
        [2, self::OFFICE_MANAGER, 'smile', 'smm', 'إدارة سوشيال ميديا — ديسمبر', 18000, 'EGP', 'instapay', false, [['ad-spend', 6000, 'card', 'Meta']]],
        [3, self::MANAGER, 'gulf', 'sem', 'حملة جوجل — ديسمبر', 1500, 'USD', 'bank', false, [['ad-spend', 700, 'card', 'Google Ads']]],
        [5, self::OFFICE_MANAGER, 'tasty', 'media-production', 'جلسة تصوير منيو', 14000, 'EGP', 'cash', false, [['external-photography', 4500, 'cash', 'مصور خارجي']]],
        [7, self::OFFICE_MANAGER, 'academy', 'hosting', 'استضافة ودومين — سنة', 6500, 'EGP', 'wallet', false, [['domain', 850, 'card', 'مسجل دومينات'], ['client-hosting', 1900, 'card', 'مزود استضافة']]],
        [8, self::OFFICE_MANAGER, 'tasty', 'smm', 'إدارة سوشيال ميديا — ديسمبر', 15000, 'EGP', 'instapay', false, [['ad-spend', 5000, 'card', 'Meta']]],
        [9, self::MANAGER, 'orient', 'identity', 'هوية بصرية كاملة', 22000, 'EGP', 'bank', true, [['client-printing', 3200, 'cash', 'مطبعة']]],
        [10, self::OFFICE_MANAGER, 'nile', 'sem', 'إعلانات جوجل — ديسمبر', 20000, 'EGP', 'bank', false, [['ad-spend', 9000, 'card', 'Google Ads']]],
        [12, self::OFFICE_MANAGER, 'bright', 'development', 'Landing page — full payment', 1200, 'USD', 'bank', false, [['freelancer', 250, 'bank', 'مطور فريلانسر']]],
        [14, self::OFFICE_MANAGER, 'academy', 'development', 'منصة كورسات — دفعة أولى', 40000, 'EGP', 'bank', true, [['freelancer', 8000, 'instapay', 'مصمم واجهات']]],
        [15, self::OFFICE_MANAGER, 'smile', 'hosting', 'تجديد استضافة', 4200, 'EGP', 'wallet', false, [['client-hosting', 1400, 'card', 'مزود استضافة']]],
        [16, self::MANAGER, 'pharma', 'identity', 'تصميم عبوات — دفعة أولى', 16000, 'EGP', 'cash', false, []],
        [17, self::OFFICE_MANAGER, 'travel', 'smm', 'باقة أسبوعين', 7500, 'EGP', 'wallet', false, [['ad-spend', 2500, 'card', 'Meta']]],
        [19, self::OFFICE_MANAGER, 'nile', 'development', 'موقع الشركة — دفعة ثانية', 35000, 'EGP', 'bank', true, []],
        [20, self::OFFICE_MANAGER, 'orient', 'media-production', 'فيديو تعريفي', 19000, 'EGP', 'instapay', false, [['external-photography', 6000, 'cash', 'استوديو تصوير']]],
        [21, self::MANAGER, 'gulf', 'development', 'E-commerce store — milestone 1', 2500, 'USD', 'bank', false, []],
        [22, self::OFFICE_MANAGER, 'pharma', 'sem', 'إعلانات جوجل — إطلاق', 12000, 'EGP', 'instapay', false, [['ad-spend', 5500, 'card', 'Google Ads']]],
        [23, self::OFFICE_MANAGER, 'tasty', 'development', 'منيو أونلاين', 9000, 'EGP', 'cash', false, []],
        [27, self::OFFICE_MANAGER, 'orient', 'smm', 'إدارة سوشيال ميديا — ديسمبر', 13000, 'EGP', 'instapay', false, [['ad-spend', 4000, 'card', 'Meta']]],
        [29, self::OFFICE_MANAGER, 'academy', 'development', 'منصة كورسات — دفعة ثانية', 40000, 'EGP', 'bank', true, []],
        [31, self::MANAGER, 'bright', 'sem', 'Ads management — December', 900, 'USD', 'bank', false, [['ad-spend', 400, 'card', 'Google Ads']]],
    ];

    /**
     * reference => day, who, category, amount, account, title, beneficiary
     *
     * The reference is what a second run recognises a row by, so a line
     * may be added here but a reference is never given to another line.
     * The first days of the month already carry what DemoExpenseSeeder
     * wrote; this is the rest of it.
     */
    private const EXPENSES = [
        'DEC26-001' => [7, self::OFFICE_MANAGER, 'administrative-expenses-transport', 420, 'cash', 'مواصلات زيارة عميل', null],
        'DEC26-002' => [7, self::OFFICE_MANAGER, 'administrative-expenses-hospitality', 350, 'cash', 'ضيافة اجتماع', null],
        'DEC26-003' => [8, self::OFFICE_MANAGER, 'company-marketing-xtreme-ads', 3500, 'card', 'حملة فيسبوك للشركة', 'Meta'],
        'DEC26-004' => [8, self::MANAGER, 'servers-hosting-servers', 2600, 'card', 'سيرفر رئيسي', null],
        'DEC26-005' => [9, self::OFFICE_MANAGER, 'administrative-expenses-mobile-lines', 650, 'wallet', 'شحن خطوط الشركة', null],
        'DEC26-006' => [9, self::OFFICE_MANAGER, 'advances-karim', 1000, 'cash', 'سلفة', 'كريم'],
        'DEC26-007' => [10, self::OFFICE_MANAGER, 'place-cost-electricity', 3900, 'bank', 'فاتورة كهربا', null],
        'DEC26-008' => [10, self::OFFICE_MANAGER, 'administrative-expenses-ai-subscriptions', 2400, 'card', 'اشتراكات أدوات AI', null],
        'DEC26-009' => [11, self::OFFICE_MANAGER, 'place-cost-cleaning', 750, 'cash', 'أدوات نظافة', null],
        'DEC26-010' => [12, self::OFFICE_MANAGER, 'administrative-expenses-hospitality', 600, 'cash', 'غداء الفريق', null],
        'DEC26-011' => [13, self::OFFICE_MANAGER, 'recruitment-job-boards', 900, 'card', 'إعلان وظيفة مبرمج', 'وظف'],
        'DEC26-012' => [13, self::OFFICE_MANAGER, 'administrative-expenses-sundries', 480, 'cash', 'نثريات مكتب', null],
        'DEC26-013' => [14, self::MANAGER, 'taxes-government-fees-income-tax', 7000, 'bank', 'دفعة ضريبة دخل', 'مصلحة الضرائب'],
        'DEC26-014' => [15, self::MANAGER, 'salaries-engineering', 45000, 'bank', 'مرتبات برمجة — النصف الأول', null],
        'DEC26-015' => [15, self::MANAGER, 'salaries-social-media', 20000, 'bank', 'مرتبات سوشيال — النصف الأول', null],
        'DEC26-016' => [15, self::MANAGER, 'salaries-sales', 18000, 'bank', 'مرتبات سيلز — النصف الأول', null],
        'DEC26-017' => [15, self::MANAGER, 'salaries-administration-hr', 14000, 'bank', 'مرتبات إدارة — النصف الأول', null],
        'DEC26-018' => [15, self::OFFICE_MANAGER, 'salaries-support-staff', 4000, 'cash', 'عمالة ونظافة — النصف الأول', null],
        'DEC26-019' => [16, self::OFFICE_MANAGER, 'sales-commissions-bonuses-commissions', 4200, 'instapay', 'عمولات مبيعات', 'محمد سيلز'],
        'DEC26-020' => [16, self::OFFICE_MANAGER, 'administrative-expenses-transport', 780, 'wallet', 'مشاوير مندوب', null],
        'DEC26-021' => [17, self::OFFICE_MANAGER, 'company-marketing-cards-print', 950, 'cash', 'كروت شخصية', null],
        'DEC26-022' => [17, self::OFFICE_MANAGER, 'programming-tools-themes-plugins', 1300, 'card', 'إضافات ووردبريس', null],
        'DEC26-023' => [18, self::OFFICE_MANAGER, 'place-cost-devices-ac-maintenance', 850, 'instapay', 'صيانة تكييف', null],
        'DEC26-024' => [19, self::OFFICE_MANAGER, 'advances-menna', 800, 'instapay', 'سلفة', 'منة'],
        'DEC26-025' => [20, self::OFFICE_MANAGER, 'company-marketing-xtreme-ads', 4200, 'card', 'حملة جوجل للشركة', 'Google Ads'],
        'DEC26-026' => [20, self::OFFICE_MANAGER, 'administrative-expenses-hospitality', 520, 'cash', 'ضيافة عملاء', null],
        'DEC26-027' => [21, self::MANAGER, 'sales-commissions-bonuses-sales-bonuses', 2500, 'instapay', 'مكافأة تارجت', 'محمد سيلز'],
        'DEC26-028' => [22, self::OFFICE_MANAGER, 'administrative-expenses-hospitality', 550, 'wallet', 'غداء الفريق', null],
        'DEC26-029' => [22, self::MANAGER, 'place-cost-small-furniture', 3400, 'bank', 'كراسي مكتب', null],
        'DEC26-030' => [23, self::OFFICE_MANAGER, 'administrative-expenses-sundries', 390, 'cash', 'أدوات مكتبية', null],
        'DEC26-031' => [23, self::OFFICE_MANAGER, 'administrative-expenses-transport', 310, 'cash', 'مواصلات', null],
        'DEC26-032' => [26, self::OFFICE_MANAGER, 'administrative-expenses-hospitality', 450, 'cash', 'ضيافة', null],
        'DEC26-033' => [28, self::MANAGER, 'general-bonuses-occasion-bonuses', 3000, 'cash', 'مكافآت نهاية السنة', null],
        'DEC26-034' => [31, self::MANAGER, 'salaries-engineering', 50000, 'bank', 'مرتبات برمجة — النصف الثاني', null],
        'DEC26-035' => [31, self::MANAGER, 'salaries-social-media', 21000, 'bank', 'مرتبات سوشيال — النصف الثاني', null],
        'DEC26-036' => [31, self::MANAGER, 'salaries-sales', 20000, 'bank', 'مرتبات سيلز — النصف الثاني', null],
        'DEC26-037' => [31, self::MANAGER, 'salaries-administration-hr', 16000, 'bank', 'مرتبات إدارة — النصف الثاني', null],
        'DEC26-038' => [31, self::OFFICE_MANAGER, 'salaries-support-staff', 4000, 'cash', 'عمالة ونظافة — النصف الثاني', null],
    ];

    private string $today;

    /** @var array<string, User> */
    private array $users = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data does not belong on a production installation.');
        }

        $this->today = today()->toDateString();

        foreach ([self::MANAGER, self::OFFICE_MANAGER, self::SALES] as $email) {
            $this->users[$email] = User::query()->where('email', $email)->firstOrFail();
        }

        // All of it or none of it: a slug that has been renamed should
        // not leave half a month behind.
        $added = DB::transaction(fn () => [
            'rates' => $this->rates(),
            'clients' => $this->clients(),
            'collections' => $this->income(),
            'expenses' => $this->expenses(),
        ]);

        AnalyticsCache::bump();

        foreach ($added as $what => $count) {
            $this->command?->info("  Added {$count} {$what}.");
        }
    }

    private function rates(): int
    {
        $added = 0;

        foreach (self::RATES as [$day, $currency, $rate]) {
            // A rate somebody recorded for that day is theirs, and the
            // action would write over it.
            if ($this->isAhead($day) || ExchangeRate::query()
                ->where('currency', $currency)
                ->whereDate('rate_date', $this->date($day))
                ->exists()) {
                continue;
            }

            $this->as(self::MANAGER, $day, fn () => app(RecordExchangeRate::class)
                ->handle($currency, $rate, $this->date($day)));
            $added++;
        }

        return $added;
    }

    private function clients(): int
    {
        $added = 0;

        foreach (self::CLIENTS as [$day, $by, $name, $company, $phone, $country, $currency, $source, $owned, $status]) {
            if ($this->isAhead($day) || Client::query()->where('phone', $phone)->exists()) {
                continue;
            }

            $this->as($by, $day, fn () => app(CreateClient::class)->handle([
                'name' => $name,
                'company' => $company,
                'phone' => $phone,
                'country' => $country,
                'default_currency' => $currency,
                'source_id' => ClientSource::query()->where('slug', $source)->firstOrFail()->getKey(),
                'sales_user_id' => $owned ? $this->users[self::SALES]->getKey() : null,
                'first_deal_at' => $this->date($day),
                'status' => $status,
            ]));
            $added++;
        }

        return $added;
    }

    private function income(): int
    {
        $added = 0;

        foreach (self::INCOME as [$day, $by, $client, $service, $description, $amount, $currency, $account, $invoice, $costs]) {
            if ($this->isAhead($day)) {
                continue;
            }

            $clientId = Client::query()->where('phone', self::CLIENTS[$client][4])->firstOrFail()->getKey();

            // The trash included: one deleted while trying the screen out
            // stays deleted.
            if (IncomeEntry::withTrashed()
                ->where('client_id', $clientId)
                ->where('collected_at', $this->date($day))
                ->where('description', $description)
                ->exists()) {
                continue;
            }

            $rate = $currency === ExchangeRate::base()
                ? null
                : ExchangeRate::latestFor($currency, $this->date($day))?->rate;

            $this->as($by, $day, fn () => app(RecordIncome::class)->handle([
                'collected_at' => $this->date($day),
                'client_id' => $clientId,
                'service_id' => Service::query()->where('code', $service)->firstOrFail()->getKey(),
                'description' => $description,
                'amount' => $amount,
                'currency' => $currency,
                'fx_rate' => $rate,
                'account_id' => $this->account($account),
                'is_tax_invoice' => $invoice,
            ], array_map(fn (array $cost) => [
                'cost_type_id' => DirectCostType::query()->where('slug', $cost[0])->firstOrFail()->getKey(),
                'amount' => $cost[1],
                'currency' => $currency,
                'fx_rate' => $rate,
                'account_id' => $this->account($cost[2]),
                'vendor' => $cost[3],
            ], $costs)));
            $added++;
        }

        return $added;
    }

    private function expenses(): int
    {
        $added = 0;

        foreach (self::EXPENSES as $reference => [$day, $by, $category, $amount, $account, $title, $beneficiary]) {
            if ($this->isAhead($day) || Expense::withTrashed()->where('reference', $reference)->exists()) {
                continue;
            }

            // "food" was added by hand and is not in Appendix B, so a
            // fresh installation does not have it.
            $categoryId = ExpenseCategory::query()->where('slug', $category)->value('id');

            if ($categoryId === null) {
                $this->command?->warn("  No category {$category}: {$reference} skipped.");

                continue;
            }

            $this->as($by, $day, fn () => app(CreateExpense::class)->handle([
                'expense_category_id' => $categoryId,
                'title' => $title,
                'amount' => $amount,
                'currency' => 'EGP',
                'spent_at' => $this->date($day),
                'account_id' => $this->account($account),
                'reference' => $reference,
                'beneficiary' => $beneficiary,
            ]));
            $added++;
        }

        return $added;
    }

    /**
     * Do something as one of the accounts, on the day it happened, and
     * leave the clock and the session as they were.
     */
    private function as(string $email, int $day, Closure $work): void
    {
        $before = Auth::user();

        Auth::setUser($this->users[$email]);
        Carbon::setTestNow(Carbon::parse($this->date($day).' 11:00'));

        try {
            $work();
        } finally {
            Carbon::setTestNow();
            $before === null ? Auth::forgetUser() : Auth::setUser($before);
        }
    }

    private function account(string $slug): int
    {
        return Account::query()->where('slug', $slug)->firstOrFail()->getKey();
    }

    private function date(int $day): string
    {
        return self::MONTH.str_pad((string) $day, 2, '0', STR_PAD_LEFT);
    }

    private function isAhead(int $day): bool
    {
        return $this->date($day) > $this->today;
    }
}
