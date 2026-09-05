<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;

/**
 * How one pair of a flow mapping was spelled, so that an edited {@see YamlFlowMappingKeyValuePair} can be dumped back
 * the way it was written: `{"a":1}` as `{"a":1}` and not as `{a: 1}`.
 *
 * The key's quoting has to be recorded here and not only on the block side, because a colon may be glued to its key
 * only when that key is quoted. Dumping `{"a":1}` without knowing about the quotes would write the invalid `{a:1}`.
 */
readonly class FlowMappingKeyValuePairFormat
{
    /**
     * @param StringType $keyType               Plain, or one of the two quoting styles. A key is never a block
     *                                          scalar.
     * @param string     $whitespaceBefore      The whitespace between the opener or the comma in front of the pair
     *                                          and the key.
     * @param string     $whitespaceBeforeColon The whitespace between the key and the colon, as in `{b : c}`.
     * @param string     $whitespaceAfterColon  The whitespace between the colon and the value. Empty for the glued
     *                                          colon of `{"a":1}`, and for a pair without a value.
     * @param string     $whitespaceAfter       The whitespace between the value and the comma or closer behind it.
     */
    public function __construct(
        public StringType $keyType,
        public string $whitespaceBefore,
        public string $whitespaceBeforeColon,
        public string $whitespaceAfterColon,
        public string $whitespaceAfter,
    ) {
        $this->guard();
    }

    /**
     * @throws \InvalidArgumentException When the type is one a key can not have.
     */
    public function withKeyType(StringType $keyType): self
    {
        $format = clone ($this, ['keyType' => $keyType]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not whitespace.
     */
    public function withWhitespaceBefore(string $whitespaceBefore): self
    {
        $format = clone ($this, ['whitespaceBefore' => $whitespaceBefore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not whitespace.
     */
    public function withWhitespaceBeforeColon(string $whitespaceBeforeColon): self
    {
        $format = clone ($this, ['whitespaceBeforeColon' => $whitespaceBeforeColon]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not whitespace.
     */
    public function withWhitespaceAfterColon(string $whitespaceAfterColon): self
    {
        $format = clone ($this, ['whitespaceAfterColon' => $whitespaceAfterColon]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the whitespace is not whitespace.
     */
    public function withWhitespaceAfter(string $whitespaceAfter): self
    {
        $format = clone ($this, ['whitespaceAfter' => $whitespaceAfter]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On wrong combinations. See withXXX methods above.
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
     * `{a: 1}` — a key like any other, with nothing but its spacing to record.
     */
    private function guardPlainKey(): void
    {
        $this->guardSpacingIsWhitespace();
    }

    /**
     * `{'a': 1}` — the quotes are what allow `{'a':1}` to glue the colon on.
     */
    private function guardSingleQuotedKey(): void
    {
        $this->guardSpacingIsWhitespace();
    }

    /**
     * `{"a": 1}` — the JSON spelling, and the reason this type is recorded at all.
     */
    private function guardDoubleQuotedKey(): void
    {
        $this->guardSpacingIsWhitespace();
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
            'whitespaceBefore' => $this->whitespaceBefore,
            'whitespaceBeforeColon' => $this->whitespaceBeforeColon,
            'whitespaceAfterColon' => $this->whitespaceAfterColon,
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
}
