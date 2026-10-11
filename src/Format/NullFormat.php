<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Node\YamlNull;

/**
 * Records how a null was spelled in the source, so that an edited {@see YamlNull} dumps back in its original style.
 * `a:` stays `a:`, `~` stays `~` and `NULL` stays `NULL`.
 */
readonly class NullFormat
{
    /**
     * @param NullType        $type       Empty, `~` or the word `null`.
     * @param null|LetterCase $letterCase The casing of the word, as in `null`, `Null` or `NULL`. Null for the two
     *                                    spellings without a word.
     */
    public function __construct(
        public NullType $type = NullType::WORD,
        public ?LetterCase $letterCase = LetterCase::LOWERCASE,
    ) {
        $this->guard();
    }

    public function withType(NullType $type): self
    {
        return match ($type) {
            NullType::EMPTY, NullType::TILDE => clone ($this, [
                'type' => $type,
                'letterCase' => null,
            ]),
            NullType::WORD => clone ($this, [
                'type' => $type,
                'letterCase' => $this->letterCase ?? LetterCase::LOWERCASE,
            ]),
        };
    }

    /**
     * @throws \InvalidArgumentException When the type has no word and a casing is passed, or when the type is the word
     *                                   and null is passed. Call {@see withType()} first to switch the type, if needed.
     */
    public function withLetterCase(?LetterCase $letterCase): self
    {
        $format = clone ($this, ['letterCase' => $letterCase]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
     */
    private function guard(): void
    {
        match ($this->type) {
            NullType::EMPTY => $this->guardEmpty(),
            NullType::TILDE => $this->guardTilde(),
            NullType::WORD => $this->guardWord(),
        };
    }

    /**
     * `a:` writes nothing, so it has no casing.
     */
    private function guardEmpty(): void
    {
        $this->guardHasNoLetterCase();
    }

    /**
     * `~` has no letters, so it has no casing.
     */
    private function guardTilde(): void
    {
        $this->guardHasNoLetterCase();
    }

    /**
     * `null`, `Null` and `NULL` need a casing.
     */
    private function guardWord(): void
    {
        if ($this->letterCase === null) {
            throw new \InvalidArgumentException('NullFormat $letterCase must not be null when $type is WORD.');
        }
    }

    private function guardHasNoLetterCase(): void
    {
        if ($this->letterCase !== null) {
            throw new \InvalidArgumentException(
                \sprintf('NullFormat $letterCase must be null when $type is %s.', $this->type->name),
            );
        }
    }
}
