<?php

namespace App\Reports;

/**
 * Something PdfDocument can print: what it is called, what it covers, and
 * the view that lays it out.
 */
interface Printable
{
    public function title(): string;

    /** The period in words, on the cover. */
    public function period(): string;

    /** The two dates themselves, where there are two. */
    public function dates(): ?string;

    public function printedAt(): string;

    public function fileName(): string;

    public function view(): string;
}
