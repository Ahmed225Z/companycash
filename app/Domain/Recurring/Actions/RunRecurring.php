<?php

namespace App\Domain\Recurring\Actions;

use App\Domain\Expenses\Actions\CreateExpense;
use App\Domain\Expenses\Enums\SystemSource;
use App\Domain\Periods\Models\PeriodLock;
use App\Domain\Receivables\Actions\SaveReceivable;
use App\Domain\Recurring\Enums\RecurringKind;
use App\Domain\Recurring\Models\RecurringTemplate;
use App\Domain\Treasury\Models\ExchangeRate;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Raise everything whose day has come (§3-8, §7).
 *
 * An expense arrives as a draft, whatever its amount: it is a reminder
 * that something is due, and not yet money that left. A client's package
 * arrives as a receivable, which was never in the figures to begin with.
 */
class RunRecurring
{
    /** A template left off for years does not flood the approvals. */
    private const MOST = 24;

    public function __construct(
        private readonly CreateExpense $expenses,
        private readonly SaveReceivable $receivables,
    ) {}

    /**
     * @return array{raised: int, failed: array<string, string>}
     */
    public function handle(): array
    {
        $raised = 0;
        $failed = [];

        foreach (RecurringTemplate::query()->due()->orderBy('id')->get() as $template) {
            try {
                for ($turn = 0; $turn < self::MOST && $this->isDue($template); $turn++) {
                    // The date moves in the same transaction as the row,
                    // so a second run on the same day finds nothing to do.
                    DB::transaction(function () use ($template) {
                        $this->raise($template);
                        $template->update(['next_on' => $template->following()]);
                    });

                    $raised++;
                }
            } catch (Throwable $exception) {
                // One template that cannot run does not stop the rent.
                report($exception);
                $failed[$template->title] = $exception->getMessage();
            }
        }

        return ['raised' => $raised, 'failed' => $failed];
    }

    private function isDue(RecurringTemplate $template): bool
    {
        return $template->next_on->lte(today())
            && ($template->ends_on === null || $template->next_on->lte($template->ends_on));
    }

    private function raise(RecurringTemplate $template): void
    {
        $day = $template->next_on->toDateString();

        if ($template->kind === RecurringKind::Receivable) {
            $this->receivables->handle([
                'client_id' => $template->client_id,
                'service_id' => $template->service_id,
                'description' => $template->title,
                'due_at' => $day,
                'amount' => $template->amount,
                'currency' => $template->currency,
                'fx_rate' => $template->currency === ExchangeRate::base()
                    ? null
                    : ExchangeRate::latestFor($template->currency, $day)?->rate,
                'recurring_template_id' => $template->getKey(),
            ]);

            return;
        }

        $this->expenses->handle([
            'expense_category_id' => $template->expense_category_id,
            'department_id' => $template->department_id,
            'account_id' => $template->account_id,
            'title' => $template->title,
            'beneficiary' => $template->beneficiary,
            'amount' => $template->amount,
            'currency' => $template->currency,
            // A closed month takes nothing by itself, so what was due in
            // one is raised today instead of being lost.
            'spent_at' => PeriodLock::covers($day) ? today()->toDateString() : $day,
            'system_source' => SystemSource::Recurring,
            'recurring_template_id' => $template->getKey(),
        ]);
    }
}
