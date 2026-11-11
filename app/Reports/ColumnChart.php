<?php

namespace App\Reports;

use App\Domain\Expenses\DTOs\Series;
use App\Domain\Expenses\DTOs\SeriesPoint;
use App\Support\Locale;
use App\Support\Money;

/**
 * The period's shape, as an image — and nothing but shapes.
 *
 * The task asks for a chart in the report as an image, and ApexCharts
 * draws the ones on the dashboard in a browser, where this document never
 * goes. So it is drawn here instead, as an SVG the PDF engine embeds: a
 * bar per day or per month, a baseline, and three gridlines.
 *
 * There is no text inside it, deliberately. An SVG is laid out by the PDF
 * engine's own renderer, which does not join Arabic letters or run a line
 * of them right to left — a month label written into this picture would
 * come out as the broken Arabic this task exists to avoid (D-053). The
 * words belong to the page around it, where they are typeset properly:
 * the view draws a row of equal columns underneath, the same count and
 * the same width as the bars, so a label stands under the bar it names.
 *
 * Which is why `labels()` is part of this object rather than left to the
 * caller: the picture and the row beneath it have to agree about how many
 * columns there are, and this is the one place that knows.
 */
final readonly class ColumnChart
{
    /** The drawing's own coordinate space; the PDF scales it to the page. */
    private const WIDTH = 1000;

    private const HEIGHT = 240;

    /** Room under the bars for the baseline to sit on. */
    private const FOOT = 6;

    /** How much of a column the bar takes, the rest being the gap. */
    private const FILL = 0.68;

    /** brand-500: the violet a bar is. */
    private const BAR = '#6d5bff';

    /** brand-600: the darkest bar, so the biggest one reads as the biggest. */
    private const PEAK = '#5844e6';

    /** line: the hairlines behind the bars. */
    private const GRID = '#e6e8f0';

    /**
     * @param  list<SeriesPoint>  $points
     * @param  bool  $rtl  draw the earliest point on the right
     */
    private function __construct(
        public array $points,
        public string $max,
        public bool $rtl,
    ) {}

    public static function of(Series $series, ?bool $rtl = null): self
    {
        return new self(
            array_values($series->points),
            $series->max,
            $rtl ?? Locale::isRtl(),
        );
    }

    public function isEmpty(): bool
    {
        return $this->points === [] || Money::isZero($this->max);
    }

    public function count(): int
    {
        return count($this->points);
    }

    /**
     * The picture, ready to be put in an `<img src>`.
     *
     * A data URI rather than a file on disk: the report is built and
     * handed over inside one request, and a temporary file is one more
     * thing to write, find and clean up afterwards.
     */
    public function source(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->svg());
    }

    public function svg(): string
    {
        $shapes = $this->gridlines();

        foreach ($this->points as $index => $point) {
            $shapes[] = $this->bar($index, $point);
        }

        $shapes[] = sprintf(
            '<rect x="0" y="%s" width="%d" height="1.5" fill="%s"/>',
            self::HEIGHT - self::FOOT,
            self::WIDTH,
            self::GRID,
        );

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::WIDTH.'" height="'.self::HEIGHT.'" '
            .'viewBox="0 0 '.self::WIDTH.' '.self::HEIGHT.'">'
            .implode('', $shapes)
            .'</svg>';
    }

    /**
     * What to write under each column, with the crowded ones left blank.
     *
     * A month of daily bars is thirty-one labels across the width of a
     * page, which is unreadable however small the type gets. Every nth
     * one is kept and the rest come back as an empty string — the cell is
     * still there, so the ones that are kept stay under their own bar.
     *
     * @return list<string>
     */
    public function labels(): array
    {
        $every = (int) max(1, ceil($this->count() / 12));

        return array_values(array_map(
            fn (int $index) => $index % $every === 0 ? $this->points[$index]->label : '',
            array_keys($this->points),
        ));
    }

    /**
     * The tallest point, which is what the scale is read against.
     */
    public function peak(): string
    {
        return $this->max;
    }

    /**
     * Which column of the drawing a point occupies.
     *
     * The row of labels under the picture is a table, and the PDF engine
     * lays a table out in the document's own direction — in Arabic the
     * first cell is the rightmost one. The picture is an image and is not
     * mirrored for it, so the earliest point has to be put on the right
     * here instead. Without this the chart reads backwards against its
     * own axis: the quiet days at the end of a month sit under the first
     * of it.
     */
    private function slot(int $index): int
    {
        return $this->rtl ? $this->count() - 1 - $index : $index;
    }

    private function bar(int $index, SeriesPoint $point): string
    {
        $column = self::WIDTH / max(1, $this->count());
        $width = $column * self::FILL;
        $available = self::HEIGHT - self::FOOT;

        $height = Money::isZero($this->max)
            ? 0.0
            : $available * (Money::percentOf($point->value, $this->max) / 100);

        // A day with something in it should never be an invisible bar: a
        // hairline says "a little" where nothing at all says "none".
        if ($height < 1.5 && Money::isPositive($point->value)) {
            $height = 1.5;
        }

        if ($height <= 0) {
            return '';
        }

        return sprintf(
            '<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" rx="2" fill="%s"/>',
            $this->slot($index) * $column + ($column - $width) / 2,
            $available - $height,
            $width,
            $height,
            Money::compare($point->value, $this->max) === 0 ? self::PEAK : self::BAR,
        );
    }

    /**
     * Three hairlines at a quarter, a half and three quarters of the peak.
     *
     * Unlabelled on purpose — see the note at the top. They are there to
     * let the eye compare two bars, and the figures that matter are in the
     * summary and the table, written out in words and digits.
     *
     * @return list<string>
     */
    private function gridlines(): array
    {
        $available = self::HEIGHT - self::FOOT;

        return array_map(fn (float $share) => sprintf(
            '<rect x="0" y="%.2f" width="%d" height="0.75" fill="%s"/>',
            $available * (1 - $share),
            self::WIDTH,
            self::GRID,
        ), [0.25, 0.5, 0.75]);
    }
}
