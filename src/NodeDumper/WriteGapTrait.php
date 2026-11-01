<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

/**
 * Writes a gap that a format records as a count of line breaks and a number of spaces.
 */
trait WriteGapTrait
{
    /**
     * Returns the line breaks of the gap and the spaces behind them. On the same line the spaces are a count, and on a
     * new line a column right of the base column. A column left of 0 is written as 0.
     *
     * @param int $sameLineSpaces The spaces to write for `null` on the same line.
     * @param int $minimumSpaces  The spaces the syntax needs on the same line, written for fewer spaces on record.
     * @param int $baseColumn     The column the spaces on a new line count from.
     * @param int $newLineSpaces  The columns right of the base column to write for `null` on a new line.
     */
    protected function writeGap(
        int $lineBreaks,
        ?int $spaces,
        int $sameLineSpaces,
        int $minimumSpaces,
        int $baseColumn,
        int $newLineSpaces,
    ): string {
        if ($lineBreaks === 0) {
            return str_repeat(' ', $spaces === null ? $sameLineSpaces : max($minimumSpaces, $spaces));
        }

        return str_repeat("\n", $lineBreaks).str_repeat(' ', max(0, $baseColumn + ($spaces ?? $newLineSpaces)));
    }
}
