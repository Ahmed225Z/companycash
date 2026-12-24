<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Models\SettingLine;
use App\Domain\Settings\Timeline;
use App\Support\ActivityLogger;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Takes a line back out of a setting's history.
 *
 * It needs no refusal, for the reason RecordExchangeRate's delete needs
 * none: nothing is computed from this table twice. Every figure already
 * worked out was stored on its own movement with the rate of its day
 * (§2 principle 6, and §12's `tax_egp` and `net_egp` columns), so
 * removing a line changes what the *next* movement is worked out with and
 * not one figure anybody has already read.
 *
 * What it is for is the line that should not be there: a date of effect
 * typed as 2027 when 2026 was meant, or a rise somebody entered before it
 * was agreed. Correcting the value of a line is RecordSettingValue on the
 * same day; removing the line itself is this.
 *
 * The trail line says the value went back to whatever now answers for
 * that day — which is what actually happened, and is more use than the
 * word "deleted" against a row nobody can open.
 */
class DeleteSettingValue
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(SettingLine $line): void
    {
        $key = $line->key;
        $day = $line->effective_from->toDateString();
        $was = $line->value;
        $subject = $this->subjectOf($line);

        $line->delete();

        Timeline::flush();

        // Read after the delete: the answer this day falls back to is the
        // previous line, or the documented default where there is none.
        $now = Timeline::valueOn(
            $key,
            $subject,
            $day,
            $subject === null ? (Settings::DEFAULTS[$key] ?? null) : null,
        );

        $changes = [
            $key => ['from' => $was, 'to' => $now],
            'effective_from' => ['from' => $day, 'to' => null],
        ];

        $subject === null
            ? $this->log->recordOn(ActivityLogger::SETTINGS, 'updated', $changes)
            : $this->log->record('updated', $subject, $changes);
    }

    /**
     * The row a line belongs to, where it belongs to one.
     *
     * Read through the morph map rather than with a relation, because a
     * company-wide line stores an empty subject on purpose (see the
     * migration) and morphTo would have to be asked not to try.
     */
    private function subjectOf(SettingLine $line): ?Model
    {
        if ($line->subject_type === SettingLine::EVERYBODY) {
            return null;
        }

        /** @var class-string<Model>|null $class */
        $class = (Relation::morphMap() ?: [])[$line->subject_type] ?? null;

        return $class === null ? null : $class::find($line->subject_id);
    }
}
