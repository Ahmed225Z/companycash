<?php

namespace App\Backups;

/**
 * What a restore put back.
 *
 * Counts rather than a boolean, because the one question anybody asks
 * after restoring a backup is whether it is all there — and four numbers
 * answer it where "done" does not.
 */
final readonly class RestoreSummary
{
    public function __construct(
        public int $categories,
        public int $expenses,
        public int $limitOverrides,
        public int $settings,
    ) {}
}
