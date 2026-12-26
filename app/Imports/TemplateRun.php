<?php

namespace App\Imports;

/**
 * What reading a template's file came to, whether or not it was kept.
 */
final readonly class TemplateRun
{
    /**
     * @param  list<Draft>  $sample  the first rows, as the file has them
     * @param  list<Draft>  $failures
     * @param  list<string>  $newClients
     * @param  list<string>  $conflicts  months imported before
     */
    public function __construct(
        public int $rows,
        public int $written,
        public array $sample,
        public array $failures,
        public array $newClients,
        public array $conflicts,
        public Reconciliation $reconciliation,
        public bool $kept,
    ) {}
}
