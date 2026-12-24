<?php

namespace App\Backups;

/**
 * What a restore put back.
 *
 * Counts rather than a boolean, because the one question anybody asks
 * after restoring a backup is whether it is all there — and a handful of
 * numbers answer it where "done" does not.
 *
 * The accounts can be zero without anything being wrong: a file written
 * before P12.5 does not carry them, and the list already installed is
 * what its expenses were read against (Restore::banked). The same is true
 * of the clients and the collections for a file written before P12.9.
 */
final readonly class RestoreSummary
{
    public function __construct(
        public int $accounts,
        public int $categories,
        public int $expenses,
        public int $limitOverrides,
        public int $settings,
        public int $clients = 0,
        public int $incomeEntries = 0,
        public int $incomeCosts = 0,
    ) {}
}
