<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;

/**
 * Records how one pair of a flow mapping was spelled, so that an edited {@see YamlFlowMappingKeyValuePair} dumps back
 * the way it was written. `{"a":1}` stays `{"a":1}` and does not become `{a: 1}`.
 *
 * The key's quoting has to be recorded here too, because a colon may be glued to its key only when that key is
 * quoted. Dumping `{"a":1}` without knowing about the quotes would write the invalid `{a:1}`.
 *
 * Each gap is a count of line breaks and a number of spaces. On a new line, the gap in front of the pair and the gap
 * in front of its comma count their spaces from the key, the "-" or the flow entry that holds the mapping. Every other
 * gap counts from the column of the pair. `null` writes the usual spacing, which the docblock of each gap names.
 */
class FlowMappingKeyValuePairFormat
{
    // --------------------- //
    // In front of the entry //
    // --------------------- //

    /**
     * The number of line breaks between the opener or the comma in front of the pair and the pair. Comment lines in
     * front of the pair hold the indentation of their own line, put the pair on the line below them, and this counts
     * the line breaks in front of them. This is 1:
     *
     * ```
     * {
     *   a: 1}
     * ```
     */
    public private(set) int $lineBreaksBefore = 0;

    /**
     * The spaces in front of the pair. On the same line they are the spaces behind the opener or the comma, and on a
     * new line the columns right of the holder of the mapping. `null` writes no space behind the opener, one space
     * behind a comma, and {@see FlowCollectionFormat::$indentation} on a new line. This is 1:
     *
     * ```
     * { a: 1}
     * ```
     */
    public private(set) ?int $spacesBefore = null;

    // ------------- //
    // Key and colon //
    // ------------- //

    /**
     * Plain, or one of the two quoting styles. A key is never a block scalar.
     */
    public private(set) StringType $keyType = StringType::PLAIN;

    /**
     * The number of line breaks between the anchor and the tag of the key. This is 1:
     *
     * ```
     * {&x
     *   !!str 12: a}
     * ```
     */
    public private(set) int $lineBreaksBetweenKeyProperties = 0;

    /**
     * The spaces between the anchor and the tag of the key, or the columns right of the pair on a new line. `null`
     * writes one space or two columns. This is 2:
     *
     * ```
     * {&x  !!str 12: a}
     * ```
     */
    public private(set) ?int $spacesBetweenKeyProperties = null;

    /**
     * The number of line breaks between the anchor or the tag of the key and the key. The dumper reads it only when
     * the key has an anchor or a tag. This is 1:
     *
     * ```
     * {!!str
     *   12: a}
     * ```
     */
    public private(set) int $lineBreaksBeforeKey = 0;

    /**
     * The spaces between the anchor or the tag of the key and the key, or the columns right of the pair on a new line.
     * `null` writes one space or two columns. This is 2:
     *
     * ```
     * {&x  base: a}
     * ```
     */
    public private(set) ?int $spacesBeforeKey = null;

    /**
     * The number of line breaks between the key and the colon. This is 1:
     *
     * ```
     * {b
     *   : 1}
     * ```
     */
    public private(set) int $lineBreaksBeforeColon = 0;

    /**
     * The spaces between the key and the colon, or the columns right of the pair on a new line. `null` writes no space
     * or two columns. This is 1:
     *
     * ```
     * {b : 1}
     * ```
     */
    public private(set) ?int $spacesBeforeColon = null;

    // --------------------------- //
    // Anchor and tag of the value //
    // --------------------------- //

    /**
     * The number of line breaks between the colon and the first property of the value. A comment behind the colon
     * ends the line, and the line break behind it counts. This is 1:
     *
     * ```
     * {a: # c
     *   !t b}
     * ```
     */
    public private(set) int $lineBreaksBeforeProperties = 0;

    /**
     * The spaces in front of the first property of the value, or the columns right of the pair on a new line. `null`
     * writes one space or two columns. This is 3:
     *
     * ```
     * {a:   !t b}
     * ```
     */
    public private(set) ?int $spacesBeforeProperties = null;

    /**
     * The number of line breaks between the anchor and the tag of the value. This is 1:
     *
     * ```
     * {a: &x
     *   !t b}
     * ```
     */
    public private(set) int $lineBreaksBetweenProperties = 0;

    /**
     * The spaces between the anchor and the tag of the value, or the columns right of the pair on a new line. `null`
     * writes one space or two columns. This is 2:
     *
     * ```
     * {a: &x  !t b}
     * ```
     */
    public private(set) ?int $spacesBetweenProperties = null;

    // ----- //
    // Value //
    // ----- //

    /**
     * The number of line breaks in front of the value, counted from the colon or from the last property. Comment
     * lines in front of the value hold the blank lines around them and put the value on the line below them, and this
     * counts the line breaks in front of them. This is 2:
     *
     * ```
     * {a: !t
     *
     *   b}
     * ```
     */
    public private(set) int $lineBreaksBeforeValue = 0;

    /**
     * The spaces in front of the value, or the columns right of the pair on a new line. `null` writes one space or two
     * columns. Behind the colon of a plain key the dumper writes at least one space. This is 0:
     *
     * ```
     * {"a":1}
     * ```
     */
    public private(set) ?int $spacesBeforeValue = null;

    // ----- //
    // Comma //
    // ----- //

    /**
     * The number of line breaks between the value and the comma behind it. A comment behind the value ends the line,
     * and the line break behind it counts. This is 1:
     *
     * ```
     * {a: 1
     *   , b: 2}
     * ```
     */
    public private(set) int $lineBreaksBeforeComma = 0;

    /**
     * The spaces in front of the comma. On the same line they are the spaces behind the value, and on a new line the
     * columns right of the holder of the mapping. `null` writes no space or that column. This is 1:
     *
     * ```
     * {a: 1 , b: 2}
     * ```
     */
    public private(set) ?int $spacesBeforeComma = null;

    // --------------------- //
    // Comments of the value //
    // --------------------- //

    /**
     * Where the comment lines of the value stand. This is {@see LineCommentPlacement::IN_FRONT_OF_PROPERTIES}:
     *
     * ```
     * {a:
     *   # c
     *   !t b}
     * ```
     *
     * This is {@see LineCommentPlacement::BEHIND_PROPERTIES}:
     *
     * ```
     * {a: !t
     *   # c
     *   b}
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
     * @throws \InvalidArgumentException When a key can not have the type.
     */
    public function withKeyType(StringType $keyType): self
    {
        $format = clone ($this, ['keyType' => $keyType]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBetweenKeyProperties(int $lineBreaksBetweenKeyProperties): self
    {
        $format = clone ($this, ['lineBreaksBetweenKeyProperties' => $lineBreaksBetweenKeyProperties]);
        $format->guard();

        return $format;
    }

    public function withSpacesBetweenKeyProperties(?int $spacesBetweenKeyProperties): self
    {
        return clone ($this, ['spacesBetweenKeyProperties' => $spacesBetweenKeyProperties]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeKey(int $lineBreaksBeforeKey): self
    {
        $format = clone ($this, ['lineBreaksBeforeKey' => $lineBreaksBeforeKey]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeKey(?int $spacesBeforeKey): self
    {
        return clone ($this, ['spacesBeforeKey' => $spacesBeforeKey]);
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withLineBreaksBeforeColon(int $lineBreaksBeforeColon): self
    {
        $format = clone ($this, ['lineBreaksBeforeColon' => $lineBreaksBeforeColon]);
        $format->guard();

        return $format;
    }

    public function withSpacesBeforeColon(?int $spacesBeforeColon): self
    {
        return clone ($this, ['spacesBeforeColon' => $spacesBeforeColon]);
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

    public function withValueCommentPlacement(LineCommentPlacement $valueCommentPlacement): self
    {
        return clone ($this, ['valueCommentPlacement' => $valueCommentPlacement]);
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        match ($this->keyType) {
            StringType::PLAIN, StringType::SINGLE_QUOTED, StringType::DOUBLE_QUOTED => $this->guardCounts(),
            StringType::LITERAL, StringType::FOLDED => $this->guardBlockScalarKey(),
        };
    }

    private function guardBlockScalarKey(): void
    {
        throw new \InvalidArgumentException(\sprintf(
            'FlowMappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
            $this->keyType->name,
        ));
    }

    private function guardCounts(): void
    {
        $counts = [
            'lineBreaksBefore' => $this->lineBreaksBefore,
            'lineBreaksBetweenKeyProperties' => $this->lineBreaksBetweenKeyProperties,
            'lineBreaksBeforeKey' => $this->lineBreaksBeforeKey,
            'lineBreaksBeforeColon' => $this->lineBreaksBeforeColon,
            'lineBreaksBeforeProperties' => $this->lineBreaksBeforeProperties,
            'lineBreaksBetweenProperties' => $this->lineBreaksBetweenProperties,
            'lineBreaksBeforeValue' => $this->lineBreaksBeforeValue,
            'lineBreaksBeforeComma' => $this->lineBreaksBeforeComma,
        ];
        foreach ($counts as $name => $value) {
            if ($value < 0) {
                throw new \InvalidArgumentException(\sprintf(
                    'FlowMappingKeyValuePairFormat $%s must not be negative.',
                    $name,
                ));
            }
        }
    }
}
