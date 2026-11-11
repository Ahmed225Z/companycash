<?php

namespace App\Reports;

use App\Support\Locale;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * A report, turned into a PDF that reads correctly in Arabic.
 *
 * The acceptance criterion for this task is a single sentence — the
 * Arabic has to come out joined and the right way round — and it is the
 * whole reason this class exists rather than a two-line call to the
 * HTML-to-PDF converter the project already had. See D-052: the engine
 * named in the plan draws every glyph in its isolated form and in the
 * order the bytes happen to be in, which turns "تقرير المصروفات" into a
 * line of disconnected letters running backwards. mPDF applies the
 * OpenType tables and the bidirectional algorithm, so it does not.
 *
 * Three settings carry that, and none of them is optional:
 *
 *  - the font is registered from `resources/fonts` and embedded in the
 *    file. The interface's own typeface, in TrueType rather than the
 *    WOFF2 the browser gets, because a PDF carries its letters with it —
 *    a reader who does not have the font installed still has to see them;
 *  - `useOTL` turns the shaping on. Without it the glyphs are the right
 *    ones and still unjoined;
 *  - the document's direction follows the language it was asked for, so
 *    the Arabic report is laid out right to left — tables, columns and
 *    all — and the English one is not.
 *
 * The stylesheet is handed over separately rather than written into the
 * view. mPDF takes CSS as its own parse pass, and keeping it out of the
 * Blade keeps the view to markup and `__()` — which is also what lets the
 * document use the physical `left`/`right` a print engine needs without
 * putting them where the interface's own layout rules are enforced.
 */
class PdfDocument
{
    /** The family name the stylesheet asks for. */
    public const FONT = 'plexarabic';

    public const STYLESHEET = 'reports/document.css';

    /**
     * Build the document and hand it to the browser.
     *
     * Streamed, like the CSV and unlike a plain response carrying the
     * bytes: Livewire turns an action's return value into a download only
     * when it is a streamed or a file response, and anything else it puts
     * through JSON — where the first byte of a PDF ends the request with
     * a complaint about malformed UTF-8.
     */
    public function download(PeriodReport $report): Response
    {
        $contents = $this->render($report);

        return response()->streamDownload(
            fn () => print ($contents),
            $report->fileName().'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * The file itself, as a string.
     */
    public function render(PeriodReport $report): string
    {
        $pdf = $this->engine($report);

        $pdf->WriteHTML($this->stylesheet(), HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(view('reports.period', ['report' => $report])->render(), HTMLParserMode::HTML_BODY);

        return (string) $pdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * A configured engine: the embedded font, the page, and the direction
     * the language reads in.
     */
    protected function engine(PeriodReport $report): Mpdf
    {
        $rtl = Locale::isRtl();

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'directionality' => $rtl ? 'rtl' : 'ltr',
            'default_font' => self::FONT,
            'default_font_size' => 9.5,
            'margin_top' => 14,
            'margin_bottom' => 18,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_footer' => 8,
            'fontDir' => array_merge(
                (new ConfigVariables)->getDefaults()['fontDir'],
                [resource_path('fonts')],
            ),
            'fontdata' => (new FontVariables)->getDefaults()['fontdata'] + [
                self::FONT => [
                    'R' => 'IBMPlexSansArabic-Regular.ttf',
                    'B' => 'IBMPlexSansArabic-Bold.ttf',
                    // The shaping. Everything this task is judged on is
                    // behind this one flag.
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'tempDir' => $this->tempDir(),
        ]);

        /*
         * Properties of the file rather than of the page: a report that
         * ends up in somebody's downloads folder should say what it is
         * when they hover over it.
         */
        $pdf->SetTitle($report->title().' — '.$report->period());
        $pdf->SetAuthor(__('common.app_name'));
        $pdf->SetCreator(__('common.app_name'));

        /*
         * The engine's own font substitution stays off. Left on, it reads
         * a run of Arabic as a language, decides that language needs a
         * different face and swaps in one of its own — so a report came
         * out with two Arabic typefaces embedded in it and the brand's
         * only on some of the lines. The one registered above covers both
         * scripts, which is the reason it is the interface's typeface in
         * the first place.
         *
         * None of this touches the shaping: that is `useOTL` and the
         * engine's own bidirectional pass, and both stay.
         */
        $pdf->autoScriptToLang = false;
        $pdf->autoLangToFont = false;
        $pdf->SetDirectionality($rtl ? 'rtl' : 'ltr');

        return $pdf;
    }

    protected function stylesheet(): string
    {
        return (string) file_get_contents(resource_path(self::STYLESHEET));
    }

    /**
     * Where the engine unpacks the font while it works.
     *
     * On the private disk, because what passes through it is the font
     * subset of a document holding the company's spending. It is made
     * here rather than committed as an empty directory: a deployment that
     * has never printed a report has no reason to carry one.
     */
    protected function tempDir(): string
    {
        $path = storage_path('app/private/mpdf');

        if (! is_dir($path)) {
            mkdir($path, 0775, true);
        }

        return $path;
    }
}
