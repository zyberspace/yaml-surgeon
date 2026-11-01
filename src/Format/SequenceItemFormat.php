<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Node\YamlSequenceItem;

/**
 * Records how one entry of a block sequence was spaced, so that an edited {@see YamlSequenceItem} dumps back the way it
 * was written. `-   a` stays `-   a` and does not become `- a`.
 *
 * Each gap behind the "-" is a count of line breaks and a number of spaces. The spaces of a gap on a new line count
 * from the column of the "-", and `null` writes the usual spacing, so one space on the same line, and two columns
 * right of the "-" on a new line.
 */
class SequenceItemFormat
{
    // --------------- //
    // Above the entry //
    // --------------- //

    /**
     * The number of blank lines in front of the entry, ahead of its comment lines. This is 1:
     *
     * ```
     * - a
     *
     * - b
     * ```
     */
    public private(set) int $blankLinesBefore = 0;

    // --------------------------- //
    // Anchor and tag of the value //
    // --------------------------- //

    /**
     * The number of line breaks between the "-" and the first property of the value. 0 puts the property on the line
     * of the "-", and 1 on the line below. A comment behind the "-" ends the line, and the line break behind it counts.
     * This is 1:
     *
     * ```
     * - # c
     *   !t b
     * ```
     */
    public private(set) int $lineBreaksBeforeProperties = 0;

    /**
     * The spaces in front of the first property of the value. On the line of the "-" they are the spaces behind it, and
     * on a new line the columns right of the "-". `null` writes one space or two columns. This is 3:
     *
     * ```
     * -   !t b
     * ```
     */
    public private(set) ?int $spacesBeforeProperties = null;

    /**
     * The number of line breaks between the anchor and the tag of the value. This is 1:
     *
     * ```
     * - &x
     *   !t b
     * ```
     */
    public private(set) int $lineBreaksBetweenProperties = 0;

    /**
     * The spaces between the anchor and the tag of the value, or the columns right of the "-" on a new line. `null`
     * writes one space or two columns. This is 2:
     *
     * ```
     * - &x  !t b
     * ```
     */
    public private(set) ?int $spacesBetweenProperties = null;

    // ----- //
    // Value //
    // ----- //

    /**
     * The number of line breaks in front of the value, counted from the "-" or from the last property. 0 puts the
     * value on the line in front, 1 on the line below, and 2 leaves one blank line in between. This is 2:
     *
     * ```
     * - !t
     *
     *   b
     * ```
     *
     * Comment lines in front of the value hold the blank lines around them and put the value on the line below them.
     * This counts the line breaks in front of the comment, so it is 1 here:
     *
     * ```
     * -
     *   # c
     *   b
     * ```
     *
     * A block collection takes its column from {@see BlockCollectionFormat::$indentation}, also behind the "-", so the
     * parser records 0 for it, and the dumper writes the line break where the collection needs one.
     */
    public private(set) int $lineBreaksBeforeValue = 0;

    /**
     * The spaces in front of the value. On the line in front they are the spaces behind the "-" or the last property,
     * and on a new line the columns right of the "-". `null` writes one space or two columns. This is 3:
     *
     * ```
     * -   a
     * ```
     *
     * This is 4:
     *
     * ```
     * -
     *     [1, 2]
     * ```
     */
    public private(set) ?int $spacesBeforeValue = null;

    // --------------------- //
    // Comments of the value //
    // --------------------- //

    /**
     * Where the comment lines of the value stand. This is {@see LineCommentPlacement::IN_FRONT_OF_PROPERTIES}:
     *
     * ```
     * -
     *   # c
     *   !t b
     * ```
     *
     * This is {@see LineCommentPlacement::BEHIND_PROPERTIES}:
     *
     * ```
     * - !t # c
     *   b
     * ```
     */
    public private(set) LineCommentPlacement $valueCommentPlacement = LineCommentPlacement::IN_FRONT_OF_ENTRY;

    /**
     * Whether the trailing comment of a block collection or an empty value stands behind the "-". Otherwise it stands
     * behind the properties. When the properties stand on the line of the "-", the comment always stands behind them.
     * This is true:
     *
     * ```
     * - # c
     *   !t
     *   a: 1
     * ```
     */
    public private(set) bool $isValueTrailingCommentBehindIndicator = false;

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withBlankLinesBefore(int $blankLinesBefore): self
    {
        $format = clone ($this, ['blankLinesBefore' => $blankLinesBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeProperties(int $lineBreaksBeforeProperties): self
    {
        $format = clone ($this, ['lineBreaksBeforeProperties' => $lineBreaksBeforeProperties]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeProperties(?int $spacesBeforeProperties): self
    {
        return clone ($this, ['spacesBeforeProperties' => $spacesBeforeProperties]);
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

    public function withValueCommentPlacement(LineCommentPlacement $valueCommentPlacement): self
    {
        return clone ($this, ['valueCommentPlacement' => $valueCommentPlacement]);
    }

    public function withIsValueTrailingCommentBehindIndicator(bool $isValueTrailingCommentBehindIndicator): self
    {
        return clone ($this, ['isValueTrailingCommentBehindIndicator' => $isValueTrailingCommentBehindIndicator]);
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
     */
    private function guard(): void
    {
        $counts = [
            'blankLinesBefore' => $this->blankLinesBefore,
            'lineBreaksBeforeProperties' => $this->lineBreaksBeforeProperties,
            'lineBreaksBetweenProperties' => $this->lineBreaksBetweenProperties,
            'lineBreaksBeforeValue' => $this->lineBreaksBeforeValue,
        ];
        foreach ($counts as $name => $value) {
            if ($value < 0) {
                throw new \InvalidArgumentException(\sprintf('SequenceItemFormat $%s must not be negative.', $name));
            }
        }
    }
}
