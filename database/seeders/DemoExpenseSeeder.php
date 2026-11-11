<?php

namespace Database\Seeders;

use App\Domain\Expenses\Enums\ExpenseType;
use App\Domain\Expenses\Enums\LimitPeriod;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Models\User;
use App\Support\AnalyticsCache;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Eighteen months of spending, then limits calibrated against it.
 *
 * Limits are set last and on purpose: rather than guessing numbers and
 * hoping the random history lands where the warnings need it, the seeder
 * measures what each category actually spent this month and works the
 * limit backwards from the state it wants to demonstrate.
 */
class DemoExpenseSeeder extends Seeder
{
    public const MONTHS = 18;

    /**
     * The state each category should be in once seeding finishes, so every
     * warning in the system has something real to show.
     */
    public const CALIBRATION = [
        'electricity' => 'exceeded',
        'hospitality' => 'exceeded',
        'advances' => 'exceeded',
        'transport' => 'near',
        'marketing' => 'near',
        'maintenance' => 'under_min',
        'subscriptions' => 'normal',
        'rent' => 'normal',
        'salaries' => 'normal',
        'water' => 'normal',
        'internet-telecom' => 'normal',
        'tools-equipment' => 'normal',
    ];

    public function run(): void
    {
        $leaves = ExpenseCategory::query()
            ->whereIn('slug', array_keys(ExpenseCategorySeeder::profiles()))
            ->get()
            ->keyBy('slug');

        $this->seedHistory($leaves);
        $this->calibrateLimits();
        $this->setGlobalCeiling();

        AnalyticsCache::bump();
    }

    /**
     * @param  Collection<string, ExpenseCategory>  $leaves
     */
    private function seedHistory(Collection $leaves): void
    {
        $author = User::query()->value('id');
        $today = today();
        $rows = [];

        /*
         * Which months each category has already been seeded for.
         *
         * The history is written relative to "today", so a database seeded
         * last month is a database that stops last month — and running the
         * seeder again to catch up used to write all eighteen months a
         * second time. Now a month a category already has spending in is
         * left exactly as it is, and only the months since the last run are
         * filled in. On an empty database this reads nothing and nothing
         * changes.
         */
        $seeded = DB::table('expenses')
            ->selectRaw('expense_category_id, substr(spent_at, 1, 7) as month')
            ->distinct()
            ->get()
            ->map(fn ($row) => $row->expense_category_id.'@'.$row->month)
            ->flip();

        foreach (ExpenseCategorySeeder::profiles() as $slug => $profile) {
            $category = $leaves->get($slug);

            if ($category === null) {
                continue;
            }

            [$min, $max, $perMonth] = $profile;

            for ($monthsAgo = self::MONTHS - 1; $monthsAgo >= 0; $monthsAgo--) {
                $month = $today->copy()->startOfMonth()->subMonths($monthsAgo);

                if ($seeded->has($category->id.'@'.$month->format('Y-m'))) {
                    continue;
                }

                // Nothing is dated in the future: the current month stops today.
                $running = $month->isSameMonth($today);
                $lastDay = $running
                    ? $today->day
                    : $month->copy()->endOfMonth()->day;

                $isRecurringBill = $perMonth === 1 && $min === $max;

                /*
                 * A month that is still running has only been spent for as
                 * many days as have passed, so that is what it gets: ten
                 * days of a budget on the tenth. Otherwise a month seeded
                 * on its tenth day carries a whole month of spending in a
                 * third of the time, and every figure that reads a rate off
                 * it — the pace, the projection, the comparison with last
                 * month — reads three times what the company spends. A bill
                 * is not divisible that way and is left alone: rent on the
                 * fifth is rent.
                 */
                $budget = random_int($min, $max);

                if ($running && ! $isRecurringBill) {
                    $elapsed = $lastDay / $month->copy()->endOfMonth()->day;
                    $budget = (int) max($perMonth * 50, round($budget * $elapsed));
                }

                foreach ($this->split($budget, $perMonth) as $index => $amount) {
                    $day = $isRecurringBill
                        ? min(5, $lastDay)
                        : random_int(1, max(1, $lastDay));

                    $rows[] = [
                        'expense_category_id' => $category->id,
                        'title' => $this->titleFor($category, $month),
                        'amount' => $amount,
                        'currency' => 'EGP',
                        'spent_at' => $month->copy()->setDay($day)->toDateString(),
                        'payment_method' => $this->paymentMethodFor($category),
                        'reference' => $this->referenceFor($category, $month, $index),
                        'beneficiary' => $this->beneficiaryFor($category),
                        'notes' => null,
                        'attachment_path' => null,
                        'created_by' => $author,
                        'updated_by' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('expenses')->insert($chunk);
        }

        $this->command?->info('  Seeded '.count($rows).' expenses across '.self::MONTHS.' months.');
    }

    /**
     * Work each limit backwards from what the category has already spent
     * this month, so the dashboard opens with every warning state visible.
     */
    private function calibrateLimits(): void
    {
        $start = today()->startOfMonth();
        $end = today()->endOfMonth();

        foreach (self::CALIBRATION as $slug => $state) {
            $category = ExpenseCategory::query()->where('slug', $slug)->first();

            if ($category === null) {
                continue;
            }

            $spent = (float) Expense::query()
                ->forCategoryTree($category)
                ->between($start, $end)
                ->sum('amount');

            if ($spent <= 0) {
                continue;
            }

            $category->update(match ($state) {
                // Already a fifth past the ceiling: the warning is showing now.
                'exceeded' => ['max_limit' => $this->round($spent / 1.2)],
                // Just under 90% of the ceiling: the early warning is showing.
                'near' => ['max_limit' => $this->round($spent / 0.88)],
                // Spending sits at 60% of the floor this category should hit.
                'under_min' => [
                    'min_limit' => $this->round($spent / 0.6),
                    'max_limit' => $this->round($spent / 0.35),
                ],
                default => ['max_limit' => $this->round($spent / 0.55)],
            });
        }

        // One yearly limit, so the period logic has real data behind it.
        ExpenseCategory::query()
            ->where('slug', 'government-fees')
            ->update(['limit_period' => LimitPeriod::Yearly, 'max_limit' => 60000]);
    }

    private function setGlobalCeiling(): void
    {
        $monthlyAverage = (float) DB::table('expenses')
            ->selectRaw('SUM(amount) as total')
            ->groupByRaw('substr(spent_at, 1, 7)')
            ->pluck('total')
            ->avg();

        Settings::set('global_monthly_max', $this->round($monthlyAverage * 1.15));
    }

    /**
     * Split a monthly total into payments that still look typed in by a
     * person rather than divided by a machine.
     *
     * @return list<float>
     */
    private function split(int $total, int $parts): array
    {
        if ($parts <= 1) {
            return [(float) $total];
        }

        $amounts = [];
        $remaining = $total;

        for ($i = 0; $i < $parts - 1; $i++) {
            $partsLeft = $parts - $i;
            $share = (int) round($total / $parts * (random_int(70, 130) / 100));
            $share = max(50, min($share, $remaining - 50 * ($partsLeft - 1)));

            $amounts[] = (float) $share;
            $remaining -= $share;
        }

        $amounts[] = (float) max(50, $remaining);

        return $amounts;
    }

    private function titleFor(ExpenseCategory $category, Carbon $month): ?string
    {
        return in_array($category->type, [ExpenseType::Fixed, ExpenseType::Subscription], true)
            ? $category->name_ar.' — '.$month->translatedFormat('F Y')
            : null;
    }

    private function paymentMethodFor(ExpenseCategory $category): string
    {
        return match ($category->type) {
            ExpenseType::Subscription => 'card',
            ExpenseType::Fixed => 'bank',
            ExpenseType::Advance => 'cash',
            default => ['cash', 'card', 'wallet', 'bank'][random_int(0, 3)],
        };
    }

    private function referenceFor(ExpenseCategory $category, Carbon $month, int $index): ?string
    {
        if ($category->type !== ExpenseType::Fixed) {
            return null;
        }

        return 'INV-'.$month->format('Ym').'-'.str_pad((string) ($category->id * 10 + $index), 4, '0', STR_PAD_LEFT);
    }

    private function beneficiaryFor(ExpenseCategory $category): ?string
    {
        $carriesAName = in_array($category->type, [ExpenseType::Advance, ExpenseType::Fixed], true);

        return $carriesAName && $category->depth > 0 ? $category->name_ar : null;
    }

    private function round(float $amount): float
    {
        return (float) max(100, round($amount, -2));
    }
}
