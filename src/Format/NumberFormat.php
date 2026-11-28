<?php

declare(strict_types=1);

namespace YamlSurgeon\Format;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Node\YamlNumber;

/**
 * Records how a number was spelled in the source, so that an edited {@see YamlNumber} dumps back in its original
 * style. `0x1A` stays `0x1A`, `1_000` stays `1_000` and `1e3` stays `1e3`.
 */
class NumberFormat implements BlockScalarFormatInterface
{
    use BlockScalarFormatTrait;

    /**
     * Integer, float, octal, hexadecimal and so on.
     */
    public private(set) NumberType $type = NumberType::INTEGER;

    /**
     * "+", "-" or none.
     */
    public private(set) NumberSign $sign = NumberSign::NONE;

    /**
     * Whether the number was split by an underscore, as in 1_000.
     */
    public private(set) bool $splitByUnderscore = false;

    /**
     * The casing of the letters, as in `0x1A` or `0x1a`, `1E3` or `1e3`, and `.INF`, `.Inf` or `.inf`.
     */
    public private(set) ?LetterCase $letterCase = null;

    /**
     * The exponent's own sign, as in `1E+3` or `1e-3`.
     */
    public private(set) ?NumberSign $exponentSign = null;

    /**
     * Writes an integer, as in `42`. Sets {@see $letterCase} and {@see $exponentSign} to null.
     */
    public function asInteger(): self
    {
        return clone ($this, [
            'type' => NumberType::INTEGER,
            'letterCase' => null,
            'exponentSign' => null,
        ]);
    }

    /**
     * Writes a float, as in `1.5`. Sets {@see $letterCase} and {@see $exponentSign} to null.
     */
    public function asFloat(): self
    {
        return clone ($this, [
            'type' => NumberType::FLOAT,
            'letterCase' => null,
            'exponentSign' => null,
        ]);
    }

    /**
     * Writes a float with an exponent, as in `1.5e3`. Keeps an uppercase {@see $letterCase} and sets any other to
     * lowercase. Sets {@see $exponentSign} to none when it was null.
     */
    public function asExponential(): self
    {
        return clone ($this, [
            'type' => NumberType::EXPONENTIAL,
            'letterCase' => $this->letterCase === LetterCase::UPPERCASE ? LetterCase::UPPERCASE : LetterCase::LOWERCASE,
            'exponentSign' => $this->exponentSign ?? NumberSign::NONE,
        ]);
    }

    /**
     * Writes a hexadecimal integer, as in `0xff`. Sets {@see $sign} to none and {@see $exponentSign} to null. Keeps an
     * uppercase {@see $letterCase} and sets any other to lowercase.
     */
    public function asHexadecimal(): self
    {
        return clone ($this, [
            'type' => NumberType::HEXADECIMAL,
            'sign' => NumberSign::NONE,
            'letterCase' => $this->letterCase === LetterCase::UPPERCASE ? LetterCase::UPPERCASE : LetterCase::LOWERCASE,
            'exponentSign' => null,
        ]);
    }

    /**
     * Writes an octal integer, as in `0o755`. Sets {@see $sign} to none, and {@see $letterCase} and
     * {@see $exponentSign} to null.
     */
    public function asOctal(): self
    {
        return clone ($this, [
            'type' => NumberType::OCTAL,
            'sign' => NumberSign::NONE,
            'letterCase' => null,
            'exponentSign' => null,
        ]);
    }

    /**
     * Writes infinity, as in `.inf`. Sets {@see $splitByUnderscore} to false and {@see $exponentSign} to null. Sets
     * {@see $letterCase} to lowercase when it was null.
     */
    public function asInfinity(): self
    {
        return clone ($this, [
            'type' => NumberType::INFINITY,
            'splitByUnderscore' => false,
            'letterCase' => $this->letterCase ?? LetterCase::LOWERCASE,
            'exponentSign' => null,
        ]);
    }

    /**
     * Writes not a number, as in `.nan`. Sets {@see $sign} to none, {@see $splitByUnderscore} to false and
     * {@see $exponentSign} to null. Sets {@see $letterCase} to lowercase when it was null.
     */
    public function asNotANumber(): self
    {
        return clone ($this, [
            'type' => NumberType::NOT_A_NUMBER,
            'sign' => NumberSign::NONE,
            'splitByUnderscore' => false,
            'letterCase' => $this->letterCase ?? LetterCase::LOWERCASE,
            'exponentSign' => null,
        ]);
    }

    /**
     * @throws \InvalidArgumentException When the type can not carry a sign. Call one of the asX() methods first to
     *                                   switch the type, if needed.
     */
    public function withSign(NumberSign $sign): self
    {
        $format = clone ($this, ['sign' => $sign]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no digits to split. Call one of the asX() methods first to
     *                                   switch the type, if needed.
     */
    public function withSplitByUnderscore(bool $splitByUnderscore): self
    {
        $format = clone ($this, ['splitByUnderscore' => $splitByUnderscore]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no letters and a value is passed, when the type needs a
     *                                   casing and null is passed, or when the type has no capitalized spelling. Call
     *                                   one of the asX() methods first to switch the type, if needed.
     */
    public function withLetterCase(?LetterCase $letterCase): self
    {
        $format = clone ($this, ['letterCase' => $letterCase]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException When the type has no exponent and a sign is passed, or when the type is
     *                                   exponential and null is passed. Call {@see asExponential()} first to switch
     *                                   the type, if needed.
     */
    public function withExponentSign(?NumberSign $exponentSign): self
    {
        $format = clone ($this, ['exponentSign' => $exponentSign]);
        $format->guard();

        return $format;
    }

    /**
     * @throws \InvalidArgumentException On an invalid combination. See the withX() methods above.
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
     * `1`, `-1` and `1_000` take any sign, but no letters and no exponent.
     */
    private function guardInteger(): void
    {
        $this->guardHasNoExponentSign();
        $this->guardHasNoLetterCase();
    }

    /**
     * `1.5`, `-.5` and `1.` take any sign, but no letters and no exponent.
     */
    private function guardFloat(): void
    {
        $this->guardHasNoExponentSign();
        $this->guardHasNoLetterCase();
    }

    /**
     * `1e3` and `-1.5e-3` take any sign, and need both an exponent sign and a casing for the `e`. A single letter has
     * no capitalized spelling.
     */
    private function guardExponential(): void
    {
        if ($this->exponentSign === null) {
            throw new \InvalidArgumentException(
                'NumberFormat $exponentSign must not be null when $type is EXPONENTIAL.',
            );
        }

        $this->guardHasLetterCase();
        $this->guardIsNotCapitalized();
    }

    /**
     * `0o14` takes no sign and no exponent. It has no casing to record either, because the `o` has to be lowercase.
     */
    private function guardOctal(): void
    {
        $this->guardSignIsNone();
        $this->guardHasNoExponentSign();
        $this->guardHasNoLetterCase();
    }

    /**
     * `0x1A` takes no sign and no exponent, and records the casing of the first hex digit that is a letter. Hex
     * digits have no capitalized spelling.
     */
    private function guardHexadecimal(): void
    {
        $this->guardSignIsNone();
        $this->guardHasNoExponentSign();
        $this->guardHasLetterCase();
        $this->guardIsNotCapitalized();
    }

    /**
     * `.inf` takes any sign and a casing. It has no digits, so no underscore can split it.
     */
    private function guardInfinity(): void
    {
        $this->guardHasNoExponentSign();
        $this->guardHasLetterCase();
        $this->guardIsNotSplitByUnderscore();
    }

    /**
     * `.nan` behaves like infinity, except that it can not carry a sign.
     */
    private function guardNotANumber(): void
    {
        $this->guardSignIsNone();
        $this->guardHasNoExponentSign();
        $this->guardHasLetterCase();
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

    private function guardHasLetterCase(): void
    {
        if ($this->letterCase === null) {
            throw new \InvalidArgumentException(\sprintf(
                'NumberFormat $letterCase must not be null when $type is %s.',
                $this->type->name,
            ));
        }
    }

    private function guardHasNoLetterCase(): void
    {
        if ($this->letterCase !== null) {
            throw new \InvalidArgumentException(\sprintf(
                'NumberFormat $letterCase must be null when $type is %s.',
                $this->type->name,
            ));
        }
    }

    private function guardIsNotCapitalized(): void
    {
        if ($this->letterCase === LetterCase::CAPITALIZED) {
            throw new \InvalidArgumentException(\sprintf(
                'NumberFormat $letterCase must not be CAPITALIZED when $type is %s.',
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
