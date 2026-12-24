<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Exceptions\SettingException;
use App\Domain\Settings\Models\SettingLine;
use App\Domain\Settings\Timeline;
use App\Support\ActivityLogger;
use App\Support\Settings;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * Writes down what a rate becomes, and the day it becomes it.
 *
 * This is the only way a dated setting is written — the screen, the
 * seeders and the import in P13 all arrive here — which is what makes
 * three claims true in one place rather than in each of them.
 *
 * A value is checked against the setting's own rule. §2's seventh
 * principle puts the rates in the settings so they can be edited; it does
 * not make 140% a share of anything.
 *
 * One line per day, so entering today's rate twice is a correction and
 * not two rates. The unique index says the same thing, and this is the
 * sentence that makes it a correction rather than an error on screen —
 * the same reading as RecordExchangeRate and as a transfer recorded twice
 * in one day (D-079).
 *
 * And nothing is recomputed afterwards. That is the whole point of the
 * date: the figures already stored on the movements of past months were
 * computed with the rate of their own day and they stay as they are
 * (§15-4). What a new line changes is what the next movement is worked
 * out with.
 */
class RecordSettingValue
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  Model|null  $subject  whose rate this is; null is the company's own
     *
     * @throws SettingException
     */
    public function handle(
        string $key,
        mixed $value,
        DateTimeInterface|string|null $from = null,
        ?Model $subject = null,
    ): SettingLine {
        $day = SettingLine::day($from);
        $value = $this->checked($key, $value, $subject);

        // What the answer was on that day before this line existed —
        // which is what the trail is about, and not what today's answer
        // happens to be.
        $before = Timeline::valueOn($key, $subject, $day, $this->fallback($key, $subject));

        $line = SettingLine::query()
            ->where('key', $key)
            ->ownedBy($subject)
            ->whereDate('effective_from', $day)
            ->first();

        $wasThere = $line !== null;

        $line ??= new SettingLine([
            'key' => $key,
            'subject_type' => SettingLine::typeOf($subject),
            'subject_id' => $subject === null ? 0 : (int) $subject->getKey(),
            'effective_from' => $day,
        ]);

        $line->value = $value;
        $line->save();

        Timeline::flush();

        // A correction that corrects nothing leaves no line in the trail,
        // the same reading as Settings::trail: compared as stored,
        // because "15" from a form and 15 in the column are not an edit.
        if (! $wasThere || json_encode($before) !== json_encode($value)) {
            $this->trail($key, $subject, $before, $value, $day);
        }

        return $line;
    }

    /**
     * The value as it will be stored, or a refusal naming what is wrong.
     *
     * @throws SettingException
     */
    private function checked(string $key, mixed $value, ?Model $subject): mixed
    {
        if ($subject !== null) {
            if (! in_array($key, Timeline::RATES, true)) {
                throw SettingException::unknown($key);
            }

            $this->validate($key, $value, Timeline::RATE_RULES, __('settings.rates.'.$key));

            return $value === null || $value === '' ? null : number_format((float) $value, 2, '.', '');
        }

        if (! array_key_exists($key, Settings::DEFAULTS)) {
            throw SettingException::unknown($key);
        }

        if (! in_array($key, Settings::DATED, true)) {
            throw SettingException::notDated($key);
        }

        $this->validate($key, $value, Settings::rules()[$key] ?? [], __('settings.fields.'.$key));

        return Settings::cast($key, $value);
    }

    /**
     * @param  list<mixed>  $rules
     *
     * @throws SettingException
     */
    private function validate(string $key, mixed $value, array $rules, string $name): void
    {
        $validator = Validator::make(['value' => $value], ['value' => $rules], [], ['value' => $name]);

        if ($validator->fails()) {
            throw SettingException::invalid($key, (string) $validator->errors()->first('value'));
        }
    }

    /**
     * What answers for this setting where no line has started yet: the
     * documented default for a company setting, and nobody's rate for one
     * that belongs to a row.
     */
    private function fallback(string $key, ?Model $subject): mixed
    {
        return $subject === null ? (Settings::DEFAULTS[$key] ?? null) : null;
    }

    /**
     * One line in the trail, with the day of effect on it.
     *
     * The date is a field of its own rather than part of the message:
     * "15% from the first of next month" and "15% from today" are
     * different decisions, and the trail is read to tell them apart. A
     * rate that belongs to a row is recorded against that row, so it
     * turns up under the service or the employee where somebody would
     * look for it; the company's own settings have no row to point at and
     * are recorded against the module (D-074).
     */
    private function trail(string $key, ?Model $subject, mixed $from, mixed $to, string $day): void
    {
        $changes = [
            $key => ['from' => $from, 'to' => $to],
            'effective_from' => ['from' => null, 'to' => $day],
        ];

        $subject === null
            ? $this->log->recordOn(ActivityLogger::SETTINGS, 'updated', $changes)
            : $this->log->record('updated', $subject, $changes);
    }
}
