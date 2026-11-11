<?php

namespace App\Imports;

/**
 * What to do with a file that has bad rows in it.
 *
 * The specification calls for the first and the acceptance criterion is
 * written about it: any error in any row, and the whole import rolls
 * back. It is the default here for the same reason it is the criterion —
 * a ledger half-imported is worse than one not imported, because nobody
 * can tell by looking which half is in.
 *
 * The second exists because the opposite is also true of a different
 * file: three thousand rows out of a bank statement with four unreadable
 * dates in it are three thousand rows somebody would otherwise re-type.
 * What makes the choice safe is that it is made **after** the preview,
 * with the count of bad rows and their reasons on the screen, rather than
 * being a setting somebody chose once and forgot (D-058).
 */
enum ImportMode: string
{
    case AllOrNothing = 'all';
    case Partial = 'partial';

    public function label(): string
    {
        return __('imports.modes.'.$this->value);
    }

    public function description(): string
    {
        return __('imports.modes.'.$this->value.'_hint');
    }
}
