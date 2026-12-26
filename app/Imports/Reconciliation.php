<?php

namespace App\Imports;

use App\Support\Money;

/**
 * §11's report: what the file says for each month and service, and what
 * the system says, side by side.
 *
 * The file's side is added up from every row that has a figure in it, the
 * refused ones included and the total rows not. A row that was refused is
 * therefore a difference here, which is the point: "the year is short by
 * 4,000, and it is in March".
 *
 * The system's side is everything it holds for that month and service,
 * wherever it came from and whether or not it has been approved.
 */
final readonly class Reconciliation
{
    /**
     * @param  list<array{month: string, group: string, file: string, system: string}>  $lines
     */
    public function __construct(public array $lines) {}

    /**
     * @param  array<string, array<string, string>>  $file  month => group key => total
     * @param  array<string, array<string, string>>  $system  the same, already added up
     * @param  array<string, string>  $labels  group key => what to call it
     */
    public static function between(array $file, array $system, array $labels): self
    {
        ksort($file);
        $lines = [];

        foreach ($file as $month => $groups) {
            foreach ($groups as $group => $total) {
                $lines[] = [
                    'month' => (string) $month,
                    'group' => $labels[$group] ?? (string) $group,
                    'file' => Money::of($total),
                    'system' => Money::of($system[$month][$group] ?? 0),
                ];
            }
        }

        return new self($lines);
    }

    /**
     * @return array<string, array{file: string, system: string, difference: string}>
     */
    public function years(): array
    {
        $years = [];

        foreach ($this->lines as $line) {
            $year = substr($line['month'], 0, 4);
            $years[$year]['file'] = Money::add($years[$year]['file'] ?? null, $line['file']);
            $years[$year]['system'] = Money::add($years[$year]['system'] ?? null, $line['system']);
        }

        return array_map(fn (array $year) => $year + [
            'difference' => Money::subtract($year['system'], $year['file']),
        ], $years);
    }

    /**
     * The lines whose two sides are not the same figure.
     *
     * @return list<array{month: string, group: string, file: string, system: string, difference: string}>
     */
    public function differences(): array
    {
        return array_values(array_filter(
            array_map(fn (array $line) => $line + [
                'difference' => Money::subtract($line['system'], $line['file']),
            ], $this->lines),
            fn (array $line) => ! Money::isZero($line['difference']),
        ));
    }

    public function matches(): bool
    {
        return $this->differences() === [];
    }
}
