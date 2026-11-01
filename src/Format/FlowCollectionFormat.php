<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;

/**
 * Records how a flow collection was spelled in the source, so that an edited {@see YamlFlowSequence} or
 * {@see YamlFlowMapping} dumps back in its original style. `[ 1 , 2 , ]` stays `[ 1 , 2 , ]` and does not become
 * `[1, 2]`, and `[   ]` does not become `[]`.
 *
 * The gaps in front of each entry and its comma belong to the entries. This DTO records the rest, which is the
 * brackets, the comma behind the last entry, the gap in front of the closer and the indentation of the entries. A gap
 * on a new line counts its spaces from the column of the key, the "-" or the flow entry that holds the collection, and
 * `null` writes the usual spacing, so no space on the same line, and that column on a new line.
 */
class FlowCollectionFormat
{
    // ------------------------------------------------------- //
    // Brackets, trailing comma and indentation of the entries //
    // ------------------------------------------------------- //

    /**
     * The number of columns the entries sit to the right of the key, the "-" or the flow entry that holds the
     * collection. It is the column an entry on a new line takes when its spaces are `null`. This is 4:
     *
     * ```
     * a: [
     *     1,
     * ]
     * ```
     */
    public private(set) int $indentation = 2;

    /**
     * Whether the collection has brackets of its own. It is false only for a mapping written right inside a flow
     * sequence, such as the `a: b` of:
     *
     * ```
     * [a: b]
     * ```
     */
    public private(set) bool $hasBraces = true;

    /**
     * Whether a comma follows the last entry. This is true:
     *
     * ```
     * [1, 2, ]
     * ```
     */
    public private(set) bool $hasTrailingComma = false;

    // -------------------------- //
    // Closing comment and closer //
    // -------------------------- //

    /**
     * The number of line breaks in front of the closing comment, counted from the last comma, or from the last entry
     * without a comma behind it. 0 puts the comment on the line of the opener or the last comma. This is 2:
     *
     * ```
     * a: [1,
     *
     *   # c
     * ]
     * ```
     */
    public private(set) int $lineBreaksBeforeClosingComment = 0;

    /**
     * The number of line breaks in front of the closer, counted from the end of the closing comment, or from the last
     * comma, or from the last entry without a comma behind it. The line break that ends the closing comment counts, so
     * the closer always stands on a new line behind a closing comment. This is 1:
     *
     * ```
     * a: [
     *   1
     * ]
     * ```
     */
    public private(set) int $lineBreaksBeforeCloser = 0;

    /**
     * The spaces in front of the closer. On the same line they are the spaces behind the last comma or entry, and on a
     * new line the columns right of the key, the "-" or the flow entry that holds the collection. `null` writes no
     * space or that column. This is 3:
     *
     * ```
     * [   ]
     * ```
     *
     * This is 2:
     *
     * ```
     * a: [
     *   1
     *   ]
     * ```
     */
    public private(set) ?int $spacesBeforeCloser = null;

    /**
     * Gives a flow mapping inside a flow sequence its own braces, so `[a: b]` becomes `[{a: b}]`. A new format has
     * braces already.
     */
    public function asBraced(): self
    {
        return clone ($this, ['hasBraces' => true]);
    }

    /**
     * Takes the braces off a flow mapping inside a flow sequence, so `[{a: b}]` becomes `[a: b]`. YAML allows this
     * only for a mapping with a single pair. Only braces can hold a trailing comma and the gap in front of a closer, so
     * this also sets {@see $hasTrailingComma} to false, both line break counts to 0 and {@see $spacesBeforeCloser} to
     * `null`, and `[{a: b, }]` becomes `[a: b]`.
     */
    public function asBraceless(): self
    {
        return clone ($this, [
            'hasBraces' => false,
            'hasTrailingComma' => false,
            'lineBreaksBeforeClosingComment' => 0,
            'lineBreaksBeforeCloser' => 0,
            'spacesBeforeCloser' => null,
        ]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withIndentation(int $indentation): self
    {
        $format = clone ($this, ['indentation' => $indentation]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the collection has no braces to hold a comma. Call
     *                                   {@see asBraced()} first.
     */
    public function withHasTrailingComma(bool $hasTrailingComma): self
    {
        $format = clone ($this, ['hasTrailingComma' => $hasTrailingComma]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative, or the collection has no braces to hold a closing
     *                                   comment. Call {@see asBraced()} first, if needed.
     */
    public function withLineBreaksBeforeClosingComment(int $lineBreaksBeforeClosingComment): self
    {
        $format = clone ($this, ['lineBreaksBeforeClosingComment' => $lineBreaksBeforeClosingComment]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative, or the collection has no braces to hold a closer.
     *                                   Call {@see asBraced()} first, if needed.
     */
    public function withLineBreaksBeforeCloser(int $lineBreaksBeforeCloser): self
    {
        $format = clone ($this, ['lineBreaksBeforeCloser' => $lineBreaksBeforeCloser]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the collection has no braces to hold a closer. Call {@see asBraced()}
     *                                   first.
     */
    public function withSpacesBeforeCloser(?int $spacesBeforeCloser): self
    {
        $format = clone ($this, ['spacesBeforeCloser' => $spacesBeforeCloser]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        match ($this->hasBraces) {
            true => $this->guardCounts(),
            false => $this->guardBraceless(),
        };
    }

    /**
     * `a: b` as the single pair of `[a: b]` has no brackets of its own. They belong to the collection around it, so
     * there is no comma and no gap in front of a closer to record.
     */
    private function guardBraceless(): void
    {
        $this->guardCounts();

        $closerGap = [
            'hasTrailingComma' => $this->hasTrailingComma,
            'lineBreaksBeforeClosingComment' => $this->lineBreaksBeforeClosingComment !== 0,
            'lineBreaksBeforeCloser' => $this->lineBreaksBeforeCloser !== 0,
            'spacesBeforeCloser' => $this->spacesBeforeCloser !== null,
        ];
        foreach ($closerGap as $name => $isSet) {
            if ($isSet) {
                throw new \InvalidArgumentException(\sprintf(
                    'FlowCollectionFormat $%s must keep its default when the collection has no braces.',
                    $name,
                ));
            }
        }
    }

    private function guardCounts(): void
    {
        $counts = [
            'indentation' => $this->indentation,
            'lineBreaksBeforeClosingComment' => $this->lineBreaksBeforeClosingComment,
            'lineBreaksBeforeCloser' => $this->lineBreaksBeforeCloser,
        ];
        foreach ($counts as $name => $value) {
            if ($value < 0) {
                throw new \InvalidArgumentException(\sprintf('FlowCollectionFormat $%s must not be negative.', $name));
            }
        }
    }
}
