<?php

namespace App\Reports;

use App\Support\Icon;

/**
 * The mark at the top of the first page: the same square the sidebar
 * carries, drawn as a picture the PDF engine can place.
 *
 * It is built from the same Lucide file the interface inlines, so the
 * logo on a printed report and the logo in the corner of the screen are
 * one shape rather than two that drift. What changes is only what a PDF
 * needs: the gradient becomes the flat violet under it — a print is read
 * on paper as often as on a screen, and a two-stop gradient reproduces
 * badly on an office printer — and the stroke is written in rather than
 * inherited, because there is no `currentColor` inside an image.
 */
final readonly class BrandMark
{
    /** The icon the interface uses for the system itself. */
    private const ICON = 'wallet';

    /** brand-500 → the violet of the square. */
    private const BACKGROUND = '#6d5bff';

    private const FOREGROUND = '#ffffff';

    /**
     * The mark, ready to be put in an `<img src>`.
     */
    public static function source(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg());
    }

    public static function svg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48">'
            .'<rect width="48" height="48" rx="12" fill="'.self::BACKGROUND.'"/>'
            .'<g transform="translate(12 12)" fill="none" stroke="'.self::FOREGROUND.'" '
            .'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            .Icon::body(self::ICON)
            .'</g></svg>';
    }
}
