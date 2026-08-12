<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Node\YamlNumber;

/**
 * How a number was spelled in the source, so that an edited {@see YamlNumber} can be dumped back in
 * its original style: `0x1A` as `0x1A`, `1_000` as `1_000`, `1e3` as `1e3`, etc.
 */
readonly class NumberFormat
{
    /**
     * @param NumberType      $type                Integer, float, octal, hexadecimal, etc.
     * @param NumberSign      $sign                + / -
     * @param bool            $splitByUnderscore   If the original number was split by an underscore, e.g. 1_000.
     * @param null|bool       $lettersUseUppercase 0x1affff or 0x1AFFFF.
     * @param null|NumberSign $exponentSign        Exponents have their own sign: `1E+3` / `1e-3`
     */
    public function __construct(
        public NumberType $type,
        public NumberSign $sign,
        public bool $splitByUnderscore,
        public ?bool $lettersUseUppercase,
        public ?NumberSign $exponentSign,
    ) {
        $this->guard();
    }

    public function withType(NumberType $type): self
    {
        return match ($type) {
            NumberType::INTEGER, NumberType::FLOAT => clone ($this, [
                'type' => $type,
                'lettersUseUppercase' => null,
                'exponentSign' => null,
            ]),
            NumberType::EXPONENTIAL => clone ($this, [
                'type' => $type,
                'lettersUseUppercase' => $this->lettersUseUppercase ?? false,
                'exponentSign' => $this->exponentSign ?? NumberSign::NONE,
            ]),
            NumberType::OCTAL => clone ($this, [
                'type' => $type,
                'sign' => NumberSign::NONE,
                'lettersUseUppercase' => null,
                'exponentSign' => null,
            ]),
            NumberType::HEXADECIMAL => clone ($this, [
                'type' => $type,
                'sign' => NumberSign::NONE,
                'lettersUseUppercase' => $this->lettersUseUppercase ?? false,
                'exponentSign' => null,
            ]),
            NumberType::INFINITY => clone ($this, [
                'type' => $type,
                'splitByUnderscore' => false,
                'lettersUseUppercase' => $this->lettersUseUppercase ?? false,
                'exponentSign' => null,
            ]),
            NumberType::NOT_A_NUMBER => clone ($this, [
                'type' => $type,
                'sign' => NumberSign::NONE,
                'splitByUnderscore' => false,
                'lettersUseUppercase' => $this->lettersUseUppercase ?? false,
                'exponentSign' => null,
            ]),
        };
    }

    /**
     * @throws \InvalidArgumentException When the type can not carry a sign. Use {@see withType()} first to switch the
     *                                   type, if needed.
     */
    public function withSign(NumberSign $sign): self
    {
        $format = clone ($this, ['sign' => $sign]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no digits to split.Use {@see withType()} first to switch the
     *                                   type, if needed.
     */
    public function withSplitByUnderscore(bool $splitByUnderscore): self
    {
        $format = clone ($this, ['splitByUnderscore' => $splitByUnderscore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no letters but not-null value is passed. Or the type needs a
     *                                   casing and null is passed. Use {@see withType()} first to switch the type, if
     *                                   needed.
     */
    public function withLettersUseUppercase(?bool $lettersUseUppercase): self
    {
        $format = clone ($this, ['lettersUseUppercase' => $lettersUseUppercase]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no exponent but not-null value is passed. Or the type is
     *                                   exponential and null is passed. Use {@see withType()} first to switch the
     *                                   type, if needed.
     */
    public function withExponentSign(?NumberSign $exponentSign): self
    {
        $format = clone ($this, ['exponentSign' => $exponentSign]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On wrong combinations. See withXXX methods above.
     */
    private function guard(): void
    {
        match ($this->type) {
            NumberType::INTEGER => $this->guardInteger(),
            NumberType::FLOAT => $this->guardFloat(),
            NumberType::EXPONENTIAL => $this->guardExponential(),
            NumberType::OCTAL => $this->guardOctal(),
            NumberType::HEXADECIMAL => $this->guardHexadecimal(),
            NumberType::INFINITY => $this->guardInfinity(),
            NumberType::NOT_A_NUMBER => $this->guardNotANumber(),
        };
    }

    /**
     * `1`, `-1`, `1_000` — any sign, no letters, no exponent.
     */
    private function guardInteger(): void
    {
        $this->guardHasNoExponentSign();
        $this->guardHasNoLetterCasing();
    }

    /**
     * `1.5`, `-.5`, `1.` — any sign, no letters, no exponent.
     */
    private function guardFloat(): void
    {
        $this->guardHasNoExponentSign();
        $this->guardHasNoLetterCasing();
    }

    /**
     * `1e3`, `-1.5e-3` — any sign, and both an exponent sign and a casing for the `e`.
     */
    private function guardExponential(): void
    {
        if ($this->exponentSign === null) {
            throw new \InvalidArgumentException(
                'NumberFormat $exponentSign must not be null when $type is EXPONENTIAL.',
            );
        }

        $this->guardHasLetterCasing();
    }

    /**
     * `0o14` — no sign, no exponent, and no casing to record: the `o` is required to be lowercase.
     */
    private function guardOctal(): void
    {
        $this->guardSignIsNone();
        $this->guardHasNoExponentSign();
        $this->guardHasNoLetterCasing();
    }

    /**
     * `0x1A` — no sign, no exponent, and the casing of the first hex digit that is a letter.
     */
    private function guardHexadecimal(): void
    {
        $this->guardSignIsNone();
        $this->guardHasNoExponentSign();
        $this->guardHasLetterCasing();
    }

    /**
     * `.inf` — any sign and a casing, but no digits, so it can not be split by an underscore.
     */
    private function guardInfinity(): void
    {
        $this->guardHasNoExponentSign();
        $this->guardHasLetterCasing();
        $this->guardIsNotSplitByUnderscore();
    }

    /**
     * `.nan` — like infinity, but it can not carry a sign either.
     */
    private function guardNotANumber(): void
    {
        $this->guardSignIsNone();
        $this->guardHasNoExponentSign();
        $this->guardHasLetterCasing();
        $this->guardIsNotSplitByUnderscore();
    }

    private function guardSignIsNone(): void
    {
        if ($this->sign !== NumberSign::NONE) {
            throw new \InvalidArgumentException(
                \sprintf('NumberFormat $sign must be NONE when $type is %s.', $this->type->name),
            );
        }
    }

    private function guardHasNoExponentSign(): void
    {
        if ($this->exponentSign !== null) {
            throw new \InvalidArgumentException(
                'NumberFormat $exponentSign must be null unless $type is EXPONENTIAL.',
            );
        }
    }

    private function guardHasLetterCasing(): void
    {
        if ($this->lettersUseUppercase === null) {
            throw new \InvalidArgumentException(\sprintf(
                'NumberFormat $lettersUseUppercase must not be null when $type is %s.',
                $this->type->name,
            ));
        }
    }

    private function guardHasNoLetterCasing(): void
    {
        if ($this->lettersUseUppercase !== null) {
            throw new \InvalidArgumentException(\sprintf(
                'NumberFormat $lettersUseUppercase must be null when $type is %s.',
                $this->type->name,
            ));
        }
    }

    private function guardIsNotSplitByUnderscore(): void
    {
        if ($this->splitByUnderscore) {
            throw new \InvalidArgumentException(
                \sprintf('NumberFormat $splitByUnderscore must be false when $type is %s.', $this->type->name),
            );
        }
    }
}
