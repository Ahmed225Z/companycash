<?php

namespace App\Livewire\Concerns;

use App\Domain\Expenses\DTOs\DateRange;
use App\Reports\PdfDocument;
use App\Reports\PeriodReport;
use App\Reports\Printable;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a screen needs to hand its period over as something to print.
 *
 * It sits beside ExportsData rather than inside it, and the line between
 * them is the line D-050 drew: a sheet is a table on its way to another
 * machine, and the four screens that produce one all have a table to
 * give. A report is a document — a masthead, a summary, a chart and a
 * footer around that same table — and the only thing on the dashboard
 * that has a period to report on is the filter the whole screen is read
 * over. So one screen carries this and the other three do not (D-054).
 *
 * The file is built inside the request and handed straight over. There is
 * no threshold and no worker here: a period report has a row per category
 * and a bar per day, both bounded by things that do not grow with the
 * number of expenses, so it is the same size for a thousand rows as for a
 * million.
 */
trait PrintsReport
{
    /**
     * The period as a printed report.
     */
    public function printReport(): Response
    {
        return app(PdfDocument::class)->download($this->printable());
    }

    /**
     * The document itself: the period's own, unless the screen has
     * another one in front of the reader.
     */
    protected function printable(): Printable
    {
        return PeriodReport::for($this->reportRange());
    }

    /**
     * The period the report covers, with the screen's filter in force.
     */
    abstract protected function reportRange(): DateRange;
}
