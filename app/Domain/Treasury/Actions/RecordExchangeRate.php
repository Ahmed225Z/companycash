<?php

namespace App\Domain\Treasury\Actions;

use App\Domain\Treasury\Models\ExchangeRate;
use App\Support\ActivityLogger;

/**
 * Writes down what a currency was worth on a day.
 *
 * One row per currency per day, so recording the dollar twice for today
 * is a correction and not a second dollar — the unique index says the
 * same thing, and this is the sentence that makes it a correction rather
 * than an error on screen.
 *
 * Nothing recomputes afterwards, and that is section 2's sixth principle:
 * a movement stores the rate it was entered with, and the stored rate
 * never changes. So fixing today's rate at five o'clock does not move a
 * figure anybody has already seen; it changes what the next movement is
 * offered.
 */
class RecordExchangeRate
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(string $currency, string $rate, ?string $on = null): ExchangeRate
    {
        $day = ExchangeRate::day($on);

        $existing = ExchangeRate::query()
            ->where('currency', $currency)
            ->whereDate('rate_date', $day)
            ->first();

        if ($existing === null) {
            $record = new ExchangeRate([
                'currency' => $currency,
                'rate' => $rate,
                'rate_date' => $day,
            ]);

            $record->save();

            $this->log->record('created', $record, $this->log->arriving($record));

            return $record;
        }

        $existing->rate = $rate;

        $changes = $this->log->pendingChanges($existing);

        $existing->save();

        if ($changes !== []) {
            $this->log->record('updated', $existing, $changes);
        }

        return $existing;
    }
}
