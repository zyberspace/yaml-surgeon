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
class NullFormat
{
    /**
     * Empty, `~` or the word `null`.
     */
    public private(set) NullType $type = NullType::WORD;

    /**
     * The casing of the word, as in `null`, `Null` or `NULL`. Null for the two spellings without a word.
     */
    public private(set) ?LetterCase $letterCase = LetterCase::LOWERCASE;

    /**
     * Writes the word, as in `null`. Sets {@see $letterCase} to lowercase when it was null.
     */
    public function asWord(): self
    {
        return clone ($this, [
            'type' => NullType::WORD,
            'letterCase' => $this->letterCase ?? LetterCase::LOWERCASE,
        ]);
    }

    /**
     * Writes `~`. Sets {@see $letterCase} to null.
     */
    public function asTilde(): self
    {
        return clone ($this, [
            'type' => NullType::TILDE,
            'letterCase' => null,
        ]);
    }

    /**
     * Writes nothing, as in `a:`. Sets {@see $letterCase} to null.
     */
    public function asEmpty(): self
    {
        return clone ($this, [
            'type' => NullType::EMPTY,
            'letterCase' => null,
        ]);
    }

    /**
     * @throws \InvalidArgumentException When the type has no word and a casing is passed, or when the type is the word
     *                                   and null is passed. Call {@see asWord()} first, if needed.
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
