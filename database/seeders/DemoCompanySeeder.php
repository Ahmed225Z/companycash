<?php

namespace Database\Seeders;

use App\Domain\Access\Enums\Role;
use App\Domain\Capital\Actions\SaveCapitalMovement;
use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Actions\CreateClient;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Expenses\Actions\DeleteExpense;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Income\Actions\DeleteIncome;
use App\Domain\Income\Actions\RecordIncome;
use App\Domain\Income\Models\IncomeEntry;
use App\Domain\Organization\Actions\CreateEmployee;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Domain\Payroll\Actions\ApprovePayroll;
use App\Domain\Payroll\Actions\GiveAdvance;
use App\Domain\Payroll\Services\PayrollBuilder;
use App\Domain\Periods\Actions\LockPeriod;
use App\Domain\Receivables\Actions\SaveReceivable;
use App\Domain\Receivables\Actions\WriteOffReceivable;
use App\Domain\Recurring\Actions\RunRecurring;
use App\Domain\Recurring\Actions\SaveTemplate;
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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A company that has been using the system for eighteen months: every
 * module has something in it.
 *
 * Only ever into empty books. Invented figures beside real ones cannot be
 * told apart afterwards, so one row in any ledger stops it, and there is
 * no switch for that. A production installation also has to ask by name:
 *
 *     DEMO_DATA=1 php artisan db:seed --class=DemoCompanySeeder --force
 *
 * Accounts it has to make get a random password nobody is shown: the
 * manager resets it from the users screen. Existing accounts are not
 * touched.
 */
class DemoCompanySeeder extends Seeder
{
    private const LEDGERS = [
        'expenses', 'income_entries', 'clients', 'employees', 'receivables',
        'capital_movements', 'payroll_sheets', 'recurring_templates',
    ];

    /** How many of the latest months stay open for editing. */
    private const OPEN_MONTHS = 3;

    /** The salaries lines payroll posts to; the rest is ordinary spending. */
    private const PAYROLL_LINES = [
        'salaries-engineering', 'salaries-social-media', 'salaries-sales', 'salaries-administration-hr',
    ];

    /** name, job title, department, salary, commission rate or null */
    private const EMPLOYEES = [
        ['أحمد أشرف', 'مدير البرمجة', 'programming', 34000, null],
        ['حسام', 'مبرمج أول', 'programming', 27000, null],
        ['شريف', 'مبرمج', 'programming', 22000, null],
        ['عمر سامح', 'مبرمج واجهات', 'programming', 20000, null],
        ['يوسف عماد', 'مبرمج', 'programming', 18000, null],
        ['منة', 'مديرة سوشيال ميديا', 'social-media', 19000, null],
        ['نور هشام', 'مصممة', 'social-media', 15000, null],
        ['مريم خالد', 'كاتبة محتوى', 'social-media', 13000, null],
        ['كريم', 'مسؤول مبيعات', 'sales-marketing', 16000, 4],
        ['محمد عادل', 'مسؤول مبيعات', 'sales-marketing', 13000, 3],
        ['هبة مصطفى', 'مديرة مكتب', 'administration', 21000, null],
        ['سارة محمود', 'موارد بشرية', 'administration', 17000, null],
    ];

    /**
     * months ago they arrived, name, company, country, currency, source,
     * whose client (0 the first salesperson, 1 the second, null nobody),
     * status, monthly package as [service, amount, ad spend] or null
     */
    private const CLIENTS = [
        [17, 'هاني فؤاد', 'النيل للمقاولات', 'مصر', 'EGP', 'facebook', 0, 'active', ['sem', 78000, 26000]],
        [17, 'ريم عادل', 'عيادات سمايل', 'مصر', 'EGP', 'google', 0, 'active', ['smm', 62000, 17000]],
        [17, 'فهد العتيبي', 'Gulf Trade', 'السعودية', 'USD', 'linkedin', 0, 'active', ['sem', 2600, 900]],
        [17, 'مروان سامي', 'مطاعم تيستي', 'مصر', 'EGP', 'referral', 1, 'active', ['smm', 54000, 14000]],
        [16, 'سلمى حسن', 'أكاديمية المستقبل', 'مصر', 'EGP', 'network', null, 'active', ['smm', 48000, 11000]],
        [15, 'طارق منير', 'أورينت للأثاث', 'مصر', 'EGP', 'website', 1, 'active', ['sem', 66000, 24000]],
        [14, 'Sara Collins', 'Bright Media LLC', 'الإمارات', 'USD', 'website', null, 'active', ['smm', 1900, 500]],
        [12, 'ياسر كمال', 'فارما بلس', 'مصر', 'EGP', 'yellow-pages', 0, 'active', ['smm', 58000, 15000]],
        [10, 'نهى جلال', 'رحلات سفاري', 'مصر', 'EGP', 'facebook', 1, 'stopped', null],
        [9, 'عبد الله الحربي', 'مجموعة الرواد', 'السعودية', 'USD', 'referral', 0, 'active', ['sem', 2200, 800]],
        [7, 'دينا شوقي', 'ستايل هاوس', 'مصر', 'EGP', 'facebook', 1, 'active', ['smm', 44000, 12000]],
        [5, 'وليد نصر', 'نصر للسيارات', 'مصر', 'EGP', 'google', 0, 'active', ['sem', 70000, 25000]],
        [3, 'إيمان رشدي', 'حضانة بيبي ستار', 'مصر', 'EGP', 'referral', 1, 'active', ['smm', 36000, 9000]],
        [1, 'كريم زكي', 'زكي جروب', 'مصر', 'EGP', 'linkedin', 0, 'active', null],
    ];

    /** service, description, least, most, cost type, cost as a share of the sum */
    private const PROJECTS = [
        ['development', 'تطوير موقع — دفعة', 70000, 160000, 'freelancer', 15],
        ['development', 'متجر إلكتروني — دفعة', 80000, 170000, 'freelancer', 18],
        ['identity', 'هوية بصرية كاملة', 30000, 65000, 'client-printing', 14],
        ['media-production', 'جلسة تصوير وفيديو', 28000, 60000, 'external-photography', 30],
        ['hosting', 'استضافة ودومين — سنة', 7000, 18000, 'client-hosting', 28],
    ];

    /** months ago, type, party, description, amount, account */
    private const CAPITAL = [
        [17, 'capital_deposit', 'الشريك الأول', 'رأس مال تشغيل', 600000, 'bank'],
        [17, 'capital_deposit', 'الشريك الثاني', 'رأس مال تشغيل', 400000, 'bank'],
        [15, 'asset_purchase', 'مورد أجهزة', 'أجهزة لابتوب لقسم البرمجة', 210000, 'bank'],
        [9, 'asset_purchase', 'مورد كاميرات', 'كاميرا ومعدات تصوير', 95000, 'bank'],
        [6, 'asset_sale', 'مشتري خارجي', 'بيع أجهزة قديمة', 32000, 'cash'],
        [2, 'capital_withdraw', 'الشريك الأول', 'مسحوبات شريك', 60000, 'bank'],
    ];

    private Carbon $today;

    private User $manager;

    private User $officeManager;

    private User $sales;

    /** @var list<Employee> */
    private array $sellers = [];

    /** @var list<array{client: Client, since: int, seller: ?int, package: ?array{string, int, int}, status: string}> */
    private array $clients = [];

    public function run(): void
    {
        $this->guard();

        $this->today = today();

        // The same company every time it is built on the same day.
        mt_srand(2026);

        // All of it or none of it.
        DB::transaction(function () {
            if (ExpenseCategory::query()->where('slug', 'salaries')->doesntExist()) {
                $this->call(ExpenseCategorySeeder::class);
            }

            $this->accounts();
            $this->employees();

            for ($ago = DemoExpenseSeeder::MONTHS - 1; $ago >= 0; $ago--) {
                $this->rate($ago);
                $this->arrivals($ago);
                $this->capital($ago);
                $this->packages($ago);
                $this->projects($ago);
                $this->payroll($ago);
            }

            $this->receivables();

            // Everything else the company spends. It leaves alone any month
            // a category already has, so what payroll posted stays single.
            $this->call(DemoExpenseSeeder::class);
            $this->dropDoubledSalaries();

            $this->recurring();
            $this->trash();
            $this->closeMonths();
        });

        AnalyticsCache::bump();

        foreach (self::LEDGERS as $table) {
            $this->command?->info('  '.$table.': '.DB::table($table)->count());
        }
    }

    private function guard(): void
    {
        if (app()->isProduction() && getenv('DEMO_DATA') !== '1') {
            throw new RuntimeException('Demo data on a production installation has to be asked for: DEMO_DATA=1.');
        }

        foreach (self::LEDGERS as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("Nothing was written: {$table} already has rows, and demo data only goes into empty books.");
            }
        }
    }

    private function accounts(): void
    {
        $this->manager = User::query()
            ->where('role', Role::Manager->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->first() ?? throw new RuntimeException('There is no active general manager to record this as.');

        $this->officeManager = $this->account(AdminUserSeeder::OFFICE_MANAGER_EMAIL, 'مدير المكتب', Role::OfficeManager);
        $this->sales = $this->account(AdminUserSeeder::SALES_EMAIL, 'كريم', Role::Sales);
    }

    private function account(string $email, string $name, Role $role): User
    {
        return User::query()->where('email', $email)->first() ?? User::create([
            'email' => $email,
            'name' => $name,
            'password' => Hash::make(Str::random(40)),
            'role' => $role->value,
            'is_active' => true,
        ]);
    }

    private function employees(): void
    {
        $first = $this->month(DemoExpenseSeeder::MONTHS - 1);

        foreach (self::EMPLOYEES as [$name, $job, $department, $salary, $rate]) {
            $attributes = [
                'name' => $name,
                'job_title' => $job,
                'department_id' => Department::query()->where('slug', $department)->firstOrFail()->getKey(),
                'salary' => $salary,
                'started_on' => $first->toDateString(),
                'is_sales' => $rate !== null,
            ];

            if ($rate !== null) {
                $attributes['commission_rate'] = $rate;
                // The first salesperson is the one with a sign-in.
                $attributes['user_id'] = $this->sellers === [] ? $this->sales->getKey() : null;
            }

            $employee = $this->as($this->manager, $first, fn () => app(CreateEmployee::class)->handle($attributes));

            if ($rate !== null) {
                $this->sellers[] = $employee;
            }
        }
    }

    private function rate(int $ago): void
    {
        $day = $this->month($ago);
        $rate = number_format(47.2 + (DemoExpenseSeeder::MONTHS - $ago) * 0.13, 4, '.', '');

        $this->as($this->manager, $day, fn () => app(RecordExchangeRate::class)->handle('USD', $rate, $day->toDateString()));
    }

    private function arrivals(int $ago): void
    {
        foreach (self::CLIENTS as $index => [$since, $name, $company, $country, $currency, $source, $seller, $status, $package]) {
            if ($since !== $ago) {
                continue;
            }

            $day = $this->month($ago);

            $client = $this->as($this->manager, $day, fn () => app(CreateClient::class)->handle([
                'name' => $name,
                'company' => $company,
                'phone' => '010000002'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'country' => $country,
                'default_currency' => $currency,
                'source_id' => ClientSource::query()->where('slug', $source)->firstOrFail()->getKey(),
                'sales_user_id' => $seller === 0 ? $this->sales->getKey() : null,
                'first_deal_at' => $day->toDateString(),
                'status' => $status,
            ]));

            $this->clients[] = compact('client', 'since', 'seller', 'package', 'status');
        }
    }

    private function capital(int $ago): void
    {
        foreach (self::CAPITAL as [$when, $type, $party, $description, $amount, $account]) {
            $day = $this->month($when)->addDays(2);

            if ($when !== $ago || $day->isAfter($this->today)) {
                continue;
            }

            $this->as($this->manager, $day, fn () => app(SaveCapitalMovement::class)->handle([
                'type' => $type,
                'moved_at' => $day->toDateString(),
                'party' => $party,
                'description' => $description,
                'amount' => $amount,
                'currency' => 'EGP',
                'account_id' => $this->treasury($account),
            ]));
        }
    }

    private function packages(int $ago): void
    {
        foreach ($this->clients as $row) {
            if ($row['package'] === null) {
                continue;
            }

            [$service, $amount, $spend] = $row['package'];
            $day = $this->month($ago)->addDays(mt_rand(1, 9));
            $name = $service === 'sem' ? 'إعلانات جوجل' : 'إدارة سوشيال ميديا';

            $this->collect($row, $day, $service, $name.' — '.$day->format('Y-m'), $amount, [
                ['ad-spend', (int) round($spend * mt_rand(85, 115) / 100), 'card'],
            ]);
        }
    }

    private function projects(int $ago): void
    {
        for ($i = 0, $count = mt_rand(4, 6); $i < $count; $i++) {
            // A client who has stopped was only billed while they stayed.
            $pool = array_values(array_filter(
                $this->clients,
                fn (array $row) => $row['status'] === 'active' || $row['since'] - $ago <= 4,
            ));
            $row = $pool[mt_rand(0, count($pool) - 1)];
            [$service, $description, $least, $most, $type, $share] = self::PROJECTS[mt_rand(0, count(self::PROJECTS) - 1)];

            $amount = mt_rand((int) ($least / 500), (int) ($most / 500)) * 500;

            if ($row['client']->default_currency === 'USD') {
                $amount = (int) round($amount / 50, -1);
            }

            $this->collect($row, $this->month($ago)->addDays(mt_rand(3, 27)), $service, $description, $amount, [
                [$type, max(10, (int) round($amount * $share / 100)), 'bank'],
            ]);
        }
    }

    /**
     * @param  array{client: Client, since: int, seller: ?int, package: ?array{string, int, int}, status: string}  $row
     * @param  list<array{string, int, string}>  $costs
     */
    private function collect(array $row, Carbon $day, string $service, string $description, int|string $amount, array $costs = [], ?int $receivable = null): void
    {
        if ($day->isAfter($this->today)) {
            return;
        }

        $currency = $receivable === null ? $row['client']->default_currency : 'EGP';
        $rate = $this->rateFor($currency, $day);

        $this->as($this->officeManager, $day, fn () => app(RecordIncome::class)->handle([
            'collected_at' => $day->toDateString(),
            'client_id' => $row['client']->getKey(),
            'service_id' => $this->service($service),
            'description' => $description,
            'amount' => $amount,
            'currency' => $currency,
            'fx_rate' => $rate,
            'account_id' => $this->treasury($currency === 'USD' ? 'bank' : ['bank', 'instapay', 'wallet', 'cash'][mt_rand(0, 3)]),
            'sales_employee_id' => $row['seller'] === null ? null : $this->sellers[$row['seller']]->getKey(),
            'is_tax_invoice' => mt_rand(1, 4) === 1,
            'receivable_id' => $receivable,
        ], array_map(fn (array $cost) => [
            'cost_type_id' => DirectCostType::query()->where('slug', $cost[0])->firstOrFail()->getKey(),
            'amount' => $cost[1],
            'currency' => $currency,
            'fx_rate' => $rate,
            'account_id' => $this->treasury($cost[2]),
        ], $costs)));
    }

    /**
     * An advance or two, the sheet, and its approval. The month that is
     * running stays a draft until its last week, as it would.
     */
    private function payroll(int $ago): void
    {
        $month = $this->month($ago)->format('Y-m');
        $paid = $this->month($ago)->addDays(9);

        if ($paid->lte($this->today)) {
            $borrowers = Employee::query()->whereIn('name', ['حسام', 'منة', 'شريف'])->orderBy('id')->get();
            $employee = $borrowers[$ago % $borrowers->count()];

            $this->as($this->officeManager, $paid, fn () => app(GiveAdvance::class)
                ->handle($employee, (string) (mt_rand(2, 6) * 500), $paid->toDateString(), $month, $this->treasury('cash')));
        }

        $end = $this->month($ago)->endOfMonth()->startOfDay();
        $day = $end->isAfter($this->today) ? $this->today->copy() : $end;

        $this->as($this->manager, $day, function () use ($month, $ago, $day) {
            $sheet = app(PayrollBuilder::class)->open($month);

            $line = $sheet->lines()->orderBy('id')->skip($ago % count(self::EMPLOYEES))->first();
            $line?->update(['bonus' => 1500, 'note' => 'مكافأة شهر متميز']);

            if ($ago > 0 || $day->day >= 25) {
                app(ApprovePayroll::class)->handle($sheet, $this->treasury('bank'));
            }
        });
    }

    /**
     * One of each state: paid, paid in part, late, to come, written off.
     */
    private function receivables(): void
    {
        $lines = [
            // client, days from today it falls due, service, sum, share paid, written off
            [0, -75, 'development', 90000, 100, false],
            [3, -50, 'identity', 45000, 100, false],
            [5, -40, 'development', 120000, 50, false],
            [7, -20, 'development', 60000, 0, false],
            [4, -8, 'media-production', 38000, 40, false],
            [1, 10, 'development', 75000, 0, false],
            [11, 25, 'identity', 52000, 0, false],
            [13, 40, 'development', 140000, 0, false],
            [8, -200, 'development', 28000, 0, true],
        ];

        foreach ($lines as [$index, $offset, $service, $amount, $share, $lost]) {
            $row = $this->clients[$index];
            $due = $this->today->copy()->addDays($offset);
            $filed = $due->copy()->subDays(45)->min($this->today);

            $receivable = $this->as($this->officeManager, $filed, fn () => app(SaveReceivable::class)->handle([
                'client_id' => $row['client']->getKey(),
                'service_id' => $this->service($service),
                'description' => 'دفعة مستحقة على التعاقد',
                'due_at' => $due->toDateString(),
                'amount' => $amount,
                'currency' => 'EGP',
            ]));

            if ($share > 0) {
                $this->collect($row, $due->copy()->addDays(3), $service, 'تحصيل دفعة مستحقة', intdiv($amount * $share, 100), [], $receivable->getKey());
            }

            if ($lost) {
                $this->as($this->manager, $this->today, fn () => app(WriteOffReceivable::class)->handle($receivable));
            }
        }
    }

    private function dropDoubledSalaries(): void
    {
        Expense::query()
            ->whereIn('expense_category_id', ExpenseCategory::query()->whereIn('slug', self::PAYROLL_LINES)->pluck('id'))
            ->whereNull('payroll_line_id')
            ->forceDelete();
    }

    /**
     * Templates whose next turn is next month, and one that is due today:
     * run at once, so there is a draft waiting for approval.
     */
    private function recurring(): void
    {
        $next = $this->today->copy()->startOfMonth()->addMonth();
        $expense = fn (string $slug) => ExpenseCategory::query()->where('slug', $slug)->firstOrFail()->getKey();

        $templates = [
            ['expense', 'monthly', 'إيجار المقر', 45000, $next->copy()->addDays(4), ['expense_category_id' => $expense('place-cost-rent'), 'account_id' => $this->treasury('bank')]],
            ['expense', 'monthly', 'اشتراك الإنترنت', 2200, $next->copy()->addDays(9), ['expense_category_id' => $expense('place-cost-internet'), 'account_id' => $this->treasury('bank')]],
            ['expense', 'yearly', 'تجديد دومينات الشركة', 5400, $this->today->copy(), ['expense_category_id' => $expense('servers-hosting-company-domains'), 'account_id' => $this->treasury('card')]],
            ['receivable', 'monthly', 'باقة صيانة شهرية', 9000, $next->copy()->addDays(1), ['client_id' => $this->clients[0]['client']->getKey(), 'service_id' => $this->service('development')]],
        ];

        $this->as($this->manager, $this->today, function () use ($templates) {
            foreach ($templates as [$kind, $frequency, $title, $amount, $on, $more]) {
                app(SaveTemplate::class)->handle($more + [
                    'kind' => $kind,
                    'frequency' => $frequency,
                    'title' => $title,
                    'amount' => $amount,
                    'currency' => 'EGP',
                    'next_on' => $on->toDateString(),
                    'is_active' => true,
                ]);
            }

            $result = app(RunRecurring::class)->handle();

            if ($result['failed'] !== []) {
                throw new RuntimeException('Recurring: '.implode(' · ', $result['failed']));
            }
        });
    }

    private function trash(): void
    {
        $this->as($this->manager, $this->today, function () {
            $expense = Expense::query()
                ->whereHas('category', fn ($query) => $query->where('slug', 'administrative-expenses-sundries'))
                ->orderByDesc('spent_at')
                ->orderByDesc('id')
                ->first();
            $income = IncomeEntry::query()->whereNull('receivable_id')->orderByDesc('collected_at')->orderByDesc('id')->first();

            if ($expense !== null) {
                app(DeleteExpense::class)->handle($expense);
            }

            if ($income !== null) {
                app(DeleteIncome::class)->handle($income);
            }
        });
    }

    private function closeMonths(): void
    {
        for ($ago = DemoExpenseSeeder::MONTHS - 1; $ago >= self::OPEN_MONTHS; $ago--) {
            $this->as($this->manager, $this->today, fn () => app(LockPeriod::class)->handle($this->month($ago)));
        }
    }

    /** @var array<string, int> */
    private array $services = [];

    private function service(string $code): int
    {
        return $this->services[$code] ??= Service::query()->where('code', $code)->firstOrFail()->getKey();
    }

    /** @var array<string, int> */
    private array $treasury = [];

    private function treasury(string $slug): int
    {
        return $this->treasury[$slug] ??= (Account::query()->where('slug', $slug)->first()
            ?? Account::default()
            ?? throw new RuntimeException('There is no account to move money through.'))->getKey();
    }

    private function rateFor(string $currency, Carbon $day): ?string
    {
        return $currency === ExchangeRate::base()
            ? null
            : (string) ExchangeRate::latestFor($currency, $day->toDateString())?->rate;
    }

    private function month(int $ago): Carbon
    {
        return $this->today->copy()->startOfMonth()->subMonths($ago);
    }

    /**
     * Do something as somebody, on the day it happened, and leave the
     * clock and the session as they were.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function as(User $user, Carbon $day, Closure $work): mixed
    {
        $before = Auth::user();
        $clock = Carbon::getTestNow();

        Auth::setUser($user);
        Carbon::setTestNow($day->copy()->setTime(11, 0));

        try {
            return $work();
        } finally {
            Carbon::setTestNow($clock);
            $before === null ? Auth::forgetUser() : Auth::setUser($before);
        }
    }
}
