<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Node\YamlFlowSequenceItem;

/**
 * Records how one entry of a flow sequence was spaced, so that an edited {@see YamlFlowSequenceItem} dumps back the way
 * it was written. `[ 1 , 2 ]` stays `[ 1 , 2 ]` and does not become `[1, 2]`.
 *
 * A flow entry has no indicator of its own, unlike the `-` of a block sequence entry, so the gaps on either side are
 * its whole spelling. On a new line, the gap in front of the entry and the gap in front of its comma count their spaces
 * from the key, the "-" or the flow entry that holds the sequence. The gaps behind the anchor and the tag count from
 * the column of the entry. `null` writes the usual spacing, which the docblock of each gap names.
 */
class FlowSequenceItemFormat
{
    // ----------------------------------------------------- //
    // In front of the entry, and between its anchor and tag //
    // ----------------------------------------------------- //

    /**
     * The number of line breaks between the opener or the comma in front of the entry and the entry. Comment lines in
     * front of the entry hold the indentation of their own line, put the entry on the line below them, and this counts
     * the line breaks in front of them. This is 1:
     *
     * ```
     * [
     *   1]
     * ```
     */
    public private(set) int $lineBreaksBefore = 0;

    /**
     * The spaces in front of the entry. On the same line they are the spaces behind the opener or the comma, and on a
     * new line the columns right of the holder of the sequence. `null` writes no space behind the opener, one space
     * behind a comma, and {@see FlowCollectionFormat::$indentation} on a new line. This is 1:
     *
     * ```
     * [ 1, 2]
     * ```
     */
    public private(set) ?int $spacesBefore = null;

    /**
     * The number of line breaks between the anchor and the tag of the value. This is 1:
     *
     * ```
     * [&x
     *   !t a]
     * ```
     */
    public private(set) int $lineBreaksBetweenProperties = 0;

    /**
     * The spaces between the anchor and the tag of the value, or the columns right of the entry on a new line. `null`
     * writes one space or two columns. This is 2:
     *
     * ```
     * [&x  !t a]
     * ```
     */
    public private(set) ?int $spacesBetweenProperties = null;

    // ----- //
    // Value //
    // ----- //

    /**
     * The number of line breaks between the last property and the value. Comment lines in front of the value hold the
     * blank lines around them and put the value on the line below them, and this counts the line breaks in front of
     * them. This is 1:
     *
     * ```
     * [!t
     *   a]
     * ```
     */
    public private(set) int $lineBreaksBeforeValue = 0;

    /**
     * The spaces between the last property and the value, or the columns right of the entry on a new line. `null`
     * writes one space or two columns. This is 3:
     *
     * ```
     * [!t   a]
     * ```
     */
    public private(set) ?int $spacesBeforeValue = null;

    // ----- //
    // Comma //
    // ----- //

    /**
     * The number of line breaks between the entry and the comma behind it. A comment behind the entry ends the line,
     * and the line break behind it counts. This is 1:
     *
     * ```
     * [1
     *   , 2]
     * ```
     */
    public private(set) int $lineBreaksBeforeComma = 0;

    /**
     * The spaces in front of the comma. On the same line they are the spaces behind the entry, and on a new line the
     * columns right of the holder of the sequence. `null` writes no space or that column. This is 1:
     *
     * ```
     * [1 , 2]
     * ```
     */
    public private(set) ?int $spacesBeforeComma = null;

    // --------------------- //
    // Comments of the value //
    // --------------------- //

    /**
     * Where the comment lines of the value stand. An entry starts with its properties, so no comment line stands in
     * front of them inside the entry. This is {@see LineCommentPlacement::BEHIND_PROPERTIES}:
     *
     * ```
     * [!t
     *   # c
     *   a]
     * ```
     */
    public private(set) LineCommentPlacement $valueCommentPlacement = LineCommentPlacement::IN_FRONT_OF_ENTRY;

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBefore(int $lineBreaksBefore): self
    {
        $format = clone ($this, ['lineBreaksBefore' => $lineBreaksBefore]);
        $format->guard();

        return $format;
    }

    public function withSpacesBefore(?int $spacesBefore): self
    {
        return clone ($this, ['spacesBefore' => $spacesBefore]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBetweenProperties(int $lineBreaksBetweenProperties): self
    {
        $format = clone ($this, ['lineBreaksBetweenProperties' => $lineBreaksBetweenProperties]);
        $format->guard();

        return $format;
    }

    public function withSpacesBetweenProperties(?int $spacesBetweenProperties): self
    {
        return clone ($this, ['spacesBetweenProperties' => $spacesBetweenProperties]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeValue(int $lineBreaksBeforeValue): self
    {
        $format = clone ($this, ['lineBreaksBeforeValue' => $lineBreaksBeforeValue]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeValue(?int $spacesBeforeValue): self
    {
        return clone ($this, ['spacesBeforeValue' => $spacesBeforeValue]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeComma(int $lineBreaksBeforeComma): self
    {
        $format = clone ($this, ['lineBreaksBeforeComma' => $lineBreaksBeforeComma]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeComma(?int $spacesBeforeComma): self
    {
        return clone ($this, ['spacesBeforeComma' => $spacesBeforeComma]);
    }

    /**
     * @throws \InvalidArgumentException When the placement is {@see LineCommentPlacement::IN_FRONT_OF_PROPERTIES}.
     */
    public function withValueCommentPlacement(LineCommentPlacement $valueCommentPlacement): self
    {
        $format = clone ($this, ['valueCommentPlacement' => $valueCommentPlacement]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        if ($this->valueCommentPlacement === LineCommentPlacement::IN_FRONT_OF_PROPERTIES) {
            throw new \InvalidArgumentException(
                'FlowSequenceItemFormat $valueCommentPlacement must not be IN_FRONT_OF_PROPERTIES. A flow sequence '
                .'entry starts with its properties.',
            );
        }

        $counts = [
            'lineBreaksBefore' => $this->lineBreaksBefore,
            'lineBreaksBetweenProperties' => $this->lineBreaksBetweenProperties,
            'lineBreaksBeforeValue' => $this->lineBreaksBeforeValue,
            'lineBreaksBeforeComma' => $this->lineBreaksBeforeComma,
        ];
        foreach ($counts as $name => $value) {
            if ($value < 0) {
                throw new \InvalidArgumentException(
                    \sprintf('FlowSequenceItemFormat $%s must not be negative.', $name),
                );
            }
        }
    }
}
