<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;

/**
 * Records how one pair of a block mapping was spelled, so that an edited {@see YamlMappingKeyValuePair} or
 * {@see YamlMappingMergeKey} dumps back the way it was written. `"a" :   1` stays `"a" :   1` and does not become
 * `a: 1`.
 */
readonly class MappingKeyValuePairFormat
{
    /**
     * @param StringType $keyType                           The quoting of the key, such as plain `a`, single-quoted
     *                                                      `'true'` or double-quoted `"a\tb"`. A key is never a block
     *                                                      scalar.
     * @param string     $blankLinesBefore                  The blank lines in front of the pair, ahead of its comment
     *                                                      lines, such as the "\n" of `a: 1` over a blank line over
     *                                                      `b: 2`. It is empty when the pair follows the line above
     *                                                      directly.
     * @param string     $whitespaceBeforeColon             The whitespace between the key and the colon, as in `a :`.
     * @param string     $whitespaceAfterColon              The whitespace between the colon and the value, its
     *                                                      properties or its comment lines, such as the "   " of
     *                                                      `a:   1`. When they start on a line below the key, it holds
     *                                                      the line breaks and the indentation of that line, as in `a:`
     *                                                      over `  [1, 2]`. A comment behind the colon ends the key's
     *                                                      line, so the whitespace then starts behind that comment, as
     *                                                      the "\n  " of `a: # c` over `  !t b`. In front of comment
     *                                                      lines it ends with the line break, because a comment line
     *                                                      holds its own indentation. When properties follow the
     *                                                      comment lines, the indentation of the properties' line
     *                                                      follows that line break, as the "\n  " of `a:` over `  # c`
     *                                                      over `  !t b`. It is empty for a block collection without
     *                                                      properties and when there is no value.
     * @param bool       $isValueCommentBehindKey           Whether the comment lines of the value stand between the key
     *                                                      and the value, as the `# c` of `a: !t # c` over `  b`, or of
     *                                                      `a:` over `  # c` over `  b`. Otherwise they stand in front
     *                                                      of the key, as in `# c` over `a: b`.
     * @param bool       $isValueCommentInFrontOfProperties Whether the comment lines of the value stand between the key
     *                                                      and the properties, as the `# c` of `a:` over `  # c` over
     *                                                      `  !t b`. Otherwise they stand behind the properties, as in
     *                                                      `a: !t # c` over `  b`.
     * @param bool       $isValueTrailingCommentBehindKey   Whether the trailing comment of a block collection or an
     *                                                      empty value stands behind the key, as the `# c` of `a: # c`
     *                                                      over `  !t` over `  b: 1`. Otherwise it stands behind the
     *                                                      properties, as in `a:` over `  !t # c` over `  b: 1`. When
     *                                                      the properties stand on the key's line, the comment always
     *                                                      stands behind them.
     * @param string     $whitespaceBeforeValue             The whitespace in front of a value that starts a line of its
     *                                                      own below its properties or its comment lines, such as the
     *                                                      "  " of `a: !t` over `  b`. Below the properties it holds
     *                                                      the blank lines too, as the "\n  " of `a: !t` over a blank
     *                                                      line over `  b`. Comment lines keep the blank lines behind
     *                                                      them. It is empty when the value follows on the line of its
     *                                                      properties, and for a block collection, whose format holds
     *                                                      its indentation.
     */
    public function __construct(
        public StringType $keyType = StringType::PLAIN,
        public string $blankLinesBefore = '',
        public string $whitespaceBeforeColon = '',
        public string $whitespaceAfterColon = ' ',
        public bool $isValueCommentBehindKey = false,
        public bool $isValueCommentInFrontOfProperties = false,
        public bool $isValueTrailingCommentBehindKey = false,
        public string $whitespaceBeforeValue = '',
    ) {
        $this->guard();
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
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withBlankLinesBefore(string $blankLinesBefore): self
    {
        $format = clone ($this, ['blankLinesBefore' => $blankLinesBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or holds a line break.
     */
    public function withWhitespaceBeforeColon(string $whitespaceBeforeColon): self
    {
        $format = clone ($this, ['whitespaceBeforeColon' => $whitespaceBeforeColon]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfterColon(string $whitespaceAfterColon): self
    {
        $format = clone ($this, ['whitespaceAfterColon' => $whitespaceAfterColon]);
        $format->guard();

        return $format;
    }

    public function withIsValueCommentBehindKey(bool $isValueCommentBehindKey): self
    {
        return clone ($this, ['isValueCommentBehindKey' => $isValueCommentBehindKey]);
    }

    public function withIsValueCommentInFrontOfProperties(bool $isValueCommentInFrontOfProperties): self
    {
        return clone ($this, ['isValueCommentInFrontOfProperties' => $isValueCommentInFrontOfProperties]);
    }

    public function withIsValueTrailingCommentBehindKey(bool $isValueTrailingCommentBehindKey): self
    {
        return clone ($this, ['isValueTrailingCommentBehindKey' => $isValueTrailingCommentBehindKey]);
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceBeforeValue(string $whitespaceBeforeValue): self
    {
        $format = clone ($this, ['whitespaceBeforeValue' => $whitespaceBeforeValue]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        match ($this->keyType) {
            StringType::PLAIN => $this->guardPlainKey(),
            StringType::SINGLE_QUOTED => $this->guardSingleQuotedKey(),
            StringType::DOUBLE_QUOTED => $this->guardDoubleQuotedKey(),
            StringType::LITERAL, StringType::FOLDED => $this->guardBlockScalarKey(),
        };
    }

    private function guardPlainKey(): void
    {
        $this->guardSpacingIsWhitespace();
        $this->guardBlankLinesBeforeEndALine();
        $this->guardKeyLineHasNoLineBreak();
    }

    private function guardSingleQuotedKey(): void
    {
        $this->guardSpacingIsWhitespace();
        $this->guardBlankLinesBeforeEndALine();
        $this->guardKeyLineHasNoLineBreak();
    }

    private function guardDoubleQuotedKey(): void
    {
        $this->guardSpacingIsWhitespace();
        $this->guardBlankLinesBeforeEndALine();
        $this->guardKeyLineHasNoLineBreak();
    }

    private function guardBlockScalarKey(): void
    {
        throw new \InvalidArgumentException(\sprintf(
            'MappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
            $this->keyType->name,
        ));
    }

    private function guardSpacingIsWhitespace(): void
    {
        $spacing = [
            'blankLinesBefore' => $this->blankLinesBefore,
            'whitespaceBeforeColon' => $this->whitespaceBeforeColon,
            'whitespaceAfterColon' => $this->whitespaceAfterColon,
            'whitespaceBeforeValue' => $this->whitespaceBeforeValue,
        ];

        foreach ($spacing as $name => $value) {
            if (trim($value) !== '') {
                throw new \InvalidArgumentException(\sprintf(
                    'MappingKeyValuePairFormat $%s must be whitespace only.',
                    $name,
                ));
            }
        }
    }

    /**
     * The spaces in front of the comment lines or the key belong to their line, so the blank lines end in a line
     * break.
     */
    private function guardBlankLinesBeforeEndALine(): void
    {
        if ($this->blankLinesBefore !== '' && !str_ends_with($this->blankLinesBefore, "\n")) {
            throw new \InvalidArgumentException(
                'MappingKeyValuePairFormat $blankLinesBefore must end in a line break when it is not empty.',
            );
        }
    }

    private function guardKeyLineHasNoLineBreak(): void
    {
        if (str_contains($this->whitespaceBeforeColon, "\n")) {
            throw new \InvalidArgumentException(
                'MappingKeyValuePairFormat $whitespaceBeforeColon must not hold a line break.',
            );
        }
    }
}
