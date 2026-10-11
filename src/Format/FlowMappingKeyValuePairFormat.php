<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;

/**
 * Records how one pair of a flow mapping was spelled, so that an edited {@see YamlFlowMappingKeyValuePair} dumps back
 * the way it was written. `{"a":1}` stays `{"a":1}` and does not become `{a: 1}`.
 *
 * The key's quoting has to be recorded here too, because a colon may be glued to its key only when that key is
 * quoted. Dumping `{"a":1}` without knowing about the quotes would write the invalid `{a:1}`.
 */
readonly class FlowMappingKeyValuePairFormat
{
    /**
     * @param StringType $keyType                           Plain, or one of the two quoting styles. A key is never a
     *                                                      block scalar.
     * @param string     $whitespaceBeforeLineComment       The whitespace between the opener or the comma in front of
     *                                                      the pair and the comment lines in front of the pair, such as
     *                                                      the "\n" of `{` over `  # c` over `  a: 1}`. It is empty
     *                                                      without comment lines, and when they start on the line of
     *                                                      the opener or the comma.
     * @param string     $whitespaceBefore                  The whitespace between the opener, the comma or the comment
     *                                                      lines in front of the pair and the key.
     * @param string     $whitespaceBeforeColon             The whitespace between the key and the colon, as in
     *                                                      `{b : c}`.
     * @param string     $whitespaceAfterColon              The whitespace between the colon and the value, its
     *                                                      properties or its comment lines. It is empty for the glued
     *                                                      colon of `{"a":1}` and for a pair without a value. In front
     *                                                      of comment lines it ends with the line break, because a
     *                                                      comment line holds the blank lines in front of it and its
     *                                                      own indentation. When properties follow the comment lines,
     *                                                      the indentation of the properties' line follows that line
     *                                                      break, as the "\n  " of `{a:` over `  # c` over `  !t b}`.
     * @param bool       $isValueCommentBehindColon         Whether the comment lines of the value stand between the
     *                                                      colon and the value, as the `# c` of `{a: !t` over `  # c`
     *                                                      over `  b}`, or of `{a:` over `  # c` over `  b}`. Otherwise
     *                                                      they stand in front of the pair, as in `{# c` over
     *                                                      `  a: b}`.
     * @param bool       $isValueCommentInFrontOfProperties Whether the comment lines of the value stand between the
     *                                                      colon and the properties, as the `# c` of `{a:` over `  # c`
     *                                                      over `  !t b}`. Otherwise they stand behind the properties,
     *                                                      as in `{a: !t` over `  # c` over `  b}`.
     * @param string     $whitespaceBeforeValue             The whitespace in front of a value that starts a line of its
     *                                                      own below its properties or its comment lines, such as the
     *                                                      "  " of `{a: !t` over `  b}`. Below the properties it holds
     *                                                      the blank lines too, as the "\n  " of `{a: !t` over a blank
     *                                                      line over `  b}`. Comment lines keep the blank lines behind
     *                                                      them. It is empty when the value follows on the line of its
     *                                                      properties.
     * @param string     $whitespaceAfter                   The whitespace between the value and the comma or closer
     *                                                      behind it.
     */
    public function __construct(
        public StringType $keyType = StringType::PLAIN,
        public string $whitespaceBeforeLineComment = '',
        public string $whitespaceBefore = '',
        public string $whitespaceBeforeColon = '',
        public string $whitespaceAfterColon = ' ',
        public bool $isValueCommentBehindColon = false,
        public bool $isValueCommentInFrontOfProperties = false,
        public string $whitespaceBeforeValue = '',
        public string $whitespaceAfter = '',
    ) {
        $this->guard();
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
     * @throws \InvalidArgumentException When the value holds anything besides whitespace, or is not empty and does
     *                                   not end in a line break.
     */
    public function withWhitespaceBeforeLineComment(string $whitespaceBeforeLineComment): self
    {
        $format = clone ($this, ['whitespaceBeforeLineComment' => $whitespaceBeforeLineComment]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceBefore(string $whitespaceBefore): self
    {
        $format = clone ($this, ['whitespaceBefore' => $whitespaceBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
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

    public function withIsValueCommentBehindColon(bool $isValueCommentBehindColon): self
    {
        return clone ($this, ['isValueCommentBehindColon' => $isValueCommentBehindColon]);
    }

    public function withIsValueCommentInFrontOfProperties(bool $isValueCommentInFrontOfProperties): self
    {
        return clone ($this, ['isValueCommentInFrontOfProperties' => $isValueCommentInFrontOfProperties]);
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
     * @throws \InvalidArgumentException When the value holds anything besides whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $format = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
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

    /**
     * `{a: 1}` has an ordinary key, so only its spacing is recorded.
     */
    private function guardPlainKey(): void
    {
        $this->guardSpacingIsWhitespace();
        $this->guardWhitespaceBeforeLineCommentEndsALine();
    }

    /**
     * `{'a': 1}` is quoted, and the quotes allow `{'a':1}` to glue the colon on.
     */
    private function guardSingleQuotedKey(): void
    {
        $this->guardSpacingIsWhitespace();
        $this->guardWhitespaceBeforeLineCommentEndsALine();
    }

    /**
     * `{"a": 1}` is the JSON spelling, and the reason this DTO records the key type at all.
     */
    private function guardDoubleQuotedKey(): void
    {
        $this->guardSpacingIsWhitespace();
        $this->guardWhitespaceBeforeLineCommentEndsALine();
    }

    private function guardBlockScalarKey(): void
    {
        throw new \InvalidArgumentException(\sprintf(
            'FlowMappingKeyValuePairFormat $keyType must not be %s. A key is never a block scalar.',
            $this->keyType->name,
        ));
    }

    private function guardSpacingIsWhitespace(): void
    {
        $spacing = [
            'whitespaceBeforeLineComment' => $this->whitespaceBeforeLineComment,
            'whitespaceBefore' => $this->whitespaceBefore,
            'whitespaceBeforeColon' => $this->whitespaceBeforeColon,
            'whitespaceAfterColon' => $this->whitespaceAfterColon,
            'whitespaceBeforeValue' => $this->whitespaceBeforeValue,
            'whitespaceAfter' => $this->whitespaceAfter,
        ];

        foreach ($spacing as $name => $value) {
            if (trim($value) !== '') {
                throw new \InvalidArgumentException(\sprintf(
                    'FlowMappingKeyValuePairFormat $%s must be whitespace only.',
                    $name,
                ));
            }
        }
    }

    /**
     * The spaces in front of the '#' sign belong to the comment, so the whitespace in front of the comment lines ends
     * in a line break.
     */
    private function guardWhitespaceBeforeLineCommentEndsALine(): void
    {
        if ($this->whitespaceBeforeLineComment !== '' && !str_ends_with($this->whitespaceBeforeLineComment, "\n")) {
            throw new \InvalidArgumentException(
                'FlowMappingKeyValuePairFormat $whitespaceBeforeLineComment must end in a line break when it is not '
                .'empty.',
            );
        }
    }
}
