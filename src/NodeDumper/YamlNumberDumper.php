<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;

/**
 * @template-implements NodeDumperInterface<YamlNumber>
 */
class YamlNumberDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlNumber::class;
    }

    /**
     * @param YamlNumber $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        bool $isMidLine = false,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $isMidLine);

            return;
        }

        if ($node->lineComment !== null || $node->trailingComment !== null) {
            throw new DumperException('Not implemented.');
        }

        $format = $node->format;
        $number = $node->data;

        $sign = match ($format->sign) {
            NumberSign::NONE => '',
            NumberSign::POSITIVE => '+',
            NumberSign::NEGATIVE => '-',
        };

        if ($format->type === NumberType::INTEGER) {
            // An integer past PHP's range is a float, which "%.0f" writes with all its digits
            $digits = \is_int($number) ? ltrim((string) $number, '-') : \sprintf('%.0f', abs($number));

            yield $sign.$this->formatIntegerDigits($digits, 3, $format);

            return;
        }

        if ($format->type === NumberType::OCTAL) {
            $digits = \is_int($number) ? decoct($number) : $this->writeFloatInBase($number, 8);

            yield '0o'.$this->formatIntegerDigits($digits, 3, $format);

            return;
        }

        if ($format->type === NumberType::HEXADECIMAL) {
            $digits = \is_int($number) ? dechex($number) : $this->writeFloatInBase($number, 16);

            yield '0x'.$this->formatIntegerDigits($digits, 4, $format);

            return;
        }

        if ($format->type === NumberType::FLOAT) {
            yield $sign.$this->writeFloat((float) $number, $format);

            return;
        }

        if ($format->type === NumberType::EXPONENTIAL) {
            yield $sign.$this->writeExponential((float) $number, $format);

            return;
        }

        if ($format->type === NumberType::INFINITY) {
            yield $sign.match ($format->letterCase) {
                LetterCase::CAPITALIZED => '.Inf',
                LetterCase::UPPERCASE => '.INF',
                default => '.inf',
            };

            return;
        }

        yield match ($format->letterCase) {
            LetterCase::CAPITALIZED => '.NaN',
            LetterCase::UPPERCASE => '.NAN',
            default => '.nan',
        };
    }

    /**
     * Gives the digits in front of a decimal point the casing of the format, and groups them from the right when the
     * format is split by underscores, as in `1_000_000` or `0xff_ffff`. The format does not record where the
     * underscores were, so every number gets this grouping.
     *
     * @param positive-int $groupSize
     */
    private function formatIntegerDigits(string $digits, int $groupSize, NumberFormat $format): string
    {
        if ($format->letterCase === LetterCase::UPPERCASE) {
            $digits = strtoupper($digits);
        }

        return $format->splitByUnderscore ? strrev(implode('_', str_split(strrev($digits), $groupSize))) : $digits;
    }

    /**
     * Groups the digits behind a decimal point from the left when the format is split by underscores, as in `.123_45`.
     */
    private function formatFractionDigits(string $digits, NumberFormat $format): string
    {
        return $format->splitByUnderscore ? implode('_', str_split($digits, 3)) : $digits;
    }

    /**
     * Writes the digits of an integer that is too large for PHP's integer range. Dividing by a power of two is exact,
     * so no digit is lost to rounding.
     */
    private function writeFloatInBase(float $number, int $base): string
    {
        $digits = '';
        do {
            $digit = fmod($number, $base);
            $digits = '0123456789abcdef'[(int) $digit].$digits;
            $number = ($number - $digit) / $base;
        } while ($number >= 1);

        return $digits;
    }

    /**
     * Writes a float without an exponent, as in `12.3`, `0.001` or `3.0`.
     */
    private function writeFloat(float $number, NumberFormat $format): string
    {
        [$digits, $point] = $this->readDecimalDigits($number);

        $integer = $point > 0 ? str_pad(substr($digits, 0, $point), $point, '0') : '0';
        $fraction = str_repeat('0', max(0, -$point)).substr($digits, max(0, $point));

        return $this->formatIntegerDigits($integer, 3, $format).'.'
            .$this->formatFractionDigits($fraction === '' ? '0' : $fraction, $format);
    }

    /**
     * Writes a float with one digit in front of the point and an exponent, as in `1e3`, `1.5E+3` or `1.5e-3`.
     */
    private function writeExponential(float $number, NumberFormat $format): string
    {
        [$digits, $point] = $this->readDecimalDigits($number);
        $exponent = $point - 1;

        $mantissa = $digits[0];
        if (\strlen($digits) > 1) {
            $mantissa .= '.'.$this->formatFractionDigits(substr($digits, 1), $format);
        }

        $exponentSign = match (true) {
            $exponent < 0 => '-',
            $format->exponentSign === NumberSign::POSITIVE => '+',
            default => '',
        };

        return $mantissa
            .($format->letterCase === LetterCase::UPPERCASE ? 'E' : 'e')
            .$exponentSign
            .abs($exponent);
    }

    /**
     * Returns the fewest digits that read back as the same float, and how many of them stand in front of the decimal
     * point. That count is larger than the digits for a number that ends in zeros, and zero or less for a number
     * below 0.1. 1.5 is `['15', 1]`, 1500.0 is `['15', 4]` and 0.015 is `['15', -1]`.
     *
     * @return array{0: non-empty-string, 1: int}
     */
    private function readDecimalDigits(float $number): array
    {
        // var_export() writes the fewest digits that read back as the same float, as in "1.5", "1.0E+25" or "1.5E-7"
        preg_match('/(\d+)\.(\d+)(?:E([-+]\d+))?/', var_export(abs($number), true), $matches);

        $digits = $matches[1].$matches[2];
        $significantDigits = ltrim($digits, '0');
        $point = \strlen($matches[1]) + (int) ($matches[3] ?? 0) - (\strlen($digits) - \strlen($significantDigits));
        $significantDigits = rtrim($significantDigits, '0');

        return $significantDigits === '' ? ['0', 1] : [$significantDigits, $point];
    }
}
