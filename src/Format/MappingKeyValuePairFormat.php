<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;

/**
 * Records how one pair of a block mapping was spelled, so that an edited {@see YamlMappingKeyValuePair} or
 * {@see YamlMappingMergeKey} dumps back the way it was written. `"a" :   1` stays `"a" :   1` and does not become
 * `a: 1`.
 *
 * Each gap behind the colon is a count of line breaks and a number of spaces. The spaces of a gap on a new line count
 * from the column of the key, and `null` writes the usual spacing, so one space on the same line, and two columns
 * right of the key on a new line.
 */
class MappingKeyValuePairFormat
{
    // --------------- //
    // Above the entry //
    // --------------- //

    /**
     * The number of blank lines in front of the pair, ahead of its comment lines. This is 1:
     *
     * ```
     * a: 1
     *
     * b: 2
     * ```
     */
    public private(set) int $blankLinesBefore = 0;

    // ------------- //
    // Key and colon //
    // ------------- //

    /**
     * The quoting of the key, such as plain `a`, single-quoted `'true'` or double-quoted `"a\tb"`. A key is never a
     * block scalar.
     */
    public private(set) StringType $keyType = StringType::PLAIN;

    /**
     * The spaces between the tag of the key and the key. The dumper reads it only when the key has a tag. This is 3:
     *
     * ```
     * !!str   12: a
     * ```
     */
    public private(set) int $spacesBeforeKey = 1;

    /**
     * The spaces between the key and the colon. This is 1:
     *
     * ```
     * a : 1
     * ```
     */
    public private(set) int $spacesBeforeColon = 0;

    // --------------------------- //
    // Anchor and tag of the value //
    // --------------------------- //

    /**
     * The number of line breaks between the colon and the first property of the value. 0 puts the property on the
     * line of the key, and 1 on the line below. A comment behind the colon ends the line, and the line break behind it
     * counts. This is 1:
     *
     * ```
     * a: # c
     *   !t b
     * ```
     */
    public private(set) int $lineBreaksBeforeProperties = 0;

    /**
     * The spaces in front of the first property of the value. On the line of the key they are the spaces behind the
     * colon, and on a new line the columns right of the key. `null` writes one space or two columns. This is 3:
     *
     * ```
     * a:   !t b
     * ```
     *
     * This is 4:
     *
     * ```
     * a:
     *     !t b
     * ```
     */
    public private(set) ?int $spacesBeforeProperties = null;

    /**
     * The number of line breaks between the anchor and the tag of the value. This is 1:
     *
     * ```
     * a: &x
     *   !t b
     * ```
     */
    public private(set) int $lineBreaksBetweenProperties = 0;

    /**
     * The spaces between the anchor and the tag of the value, or the columns right of the key on a new line. `null`
     * writes one space or two columns. This is 2:
     *
     * ```
     * a: &x  !t b
     * ```
     */
    public private(set) ?int $spacesBetweenProperties = null;

    // ----- //
    // Value //
    // ----- //

    /**
     * The number of line breaks in front of the value, counted from the colon or from the last property. 0 puts the
     * value on the line in front, 1 on the line below, and 2 leaves one blank line in between. This is 1:
     *
     * ```
     * a:
     *   b
     * ```
     *
     * This is 2:
     *
     * ```
     * a: !t
     *
     *   b
     * ```
     *
     * Comment lines in front of the value hold the blank lines around them and put the value on the line below them.
     * This counts the line breaks in front of the comment, so it is 1 here:
     *
     * ```
     * a:
     *   # c
     *
     *   b
     * ```
     *
     * A block collection starts on a new line and takes its column from {@see BlockCollectionFormat::$indentation},
     * so the parser records 0 for it, and the dumper writes the line break itself.
     */
    public private(set) int $lineBreaksBeforeValue = 0;

    /**
     * The spaces in front of the value. On the line in front they are the spaces behind the colon or the last
     * property, and on a new line the columns right of the key. `null` writes one space or two columns. This is 4, so
     * aligned values stay aligned after an edit:
     *
     * ```
     * host:    localhost
     * ```
     *
     * This is 4 as well:
     *
     * ```
     * a:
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
     * a:
     *   # c
     *   !t b
     * ```
     *
     * This is {@see LineCommentPlacement::BEHIND_PROPERTIES}:
     *
     * ```
     * a: !t
     *   # c
     *   b
     * ```
     */
    public private(set) LineCommentPlacement $valueCommentPlacement = LineCommentPlacement::IN_FRONT_OF_ENTRY;

    /**
     * Whether the trailing comment of a block collection or an empty value stands behind the key. Otherwise it stands
     * behind the properties. When the properties stand on the key's line, the comment always stands behind them. This
     * is true:
     *
     * ```
     * a: # c
     *   !t
     *   b: 1
     * ```
     */
    public private(set) bool $isValueTrailingCommentBehindKey = false;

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
     * @throws \InvalidArgumentException When the type is a block scalar.
     */
    public function withKeyType(StringType $keyType): self
    {
        $format = clone ($this, ['keyType' => $keyType]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is less than 1, because a tag ends at a space.
     */
    public function withSpacesBeforeKey(int $spacesBeforeKey): self
    {
        $format = clone ($this, ['spacesBeforeKey' => $spacesBeforeKey]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function withSpacesBeforeColon(int $spacesBeforeColon): self
    {
        $format = clone ($this, ['spacesBeforeColon' => $spacesBeforeColon]);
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

    public function withIsValueTrailingCommentBehindKey(bool $isValueTrailingCommentBehindKey): self
    {
        return clone ($this, ['isValueTrailingCommentBehindKey' => $isValueTrailingCommentBehindKey]);
    }

    /**
     * @throws \InvalidArgumentException On an invalid value. See the withX() methods above.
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
            'MappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
            $this->keyType->name,
        ));
    }

    private function guardCounts(): void
    {
        $counts = [
            'blankLinesBefore' => $this->blankLinesBefore,
            'spacesBeforeColon' => $this->spacesBeforeColon,
            'lineBreaksBeforeProperties' => $this->lineBreaksBeforeProperties,
            'lineBreaksBetweenProperties' => $this->lineBreaksBetweenProperties,
            'lineBreaksBeforeValue' => $this->lineBreaksBeforeValue,
        ];
        foreach ($counts as $name => $value) {
            if ($value < 0) {
                throw new \InvalidArgumentException(\sprintf(
                    'MappingKeyValuePairFormat $%s must not be negative.',
                    $name,
                ));
            }
        }

        if ($this->spacesBeforeKey < 1) {
            throw new \InvalidArgumentException(
                'MappingKeyValuePairFormat $spacesBeforeKey must be at least 1, because a tag ends at a space.',
            );
        }
    }
}
