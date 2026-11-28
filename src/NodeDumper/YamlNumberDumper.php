<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;

/**
 * @template-implements NodeDumperInterface<YamlNumber>
 */
class YamlNumberDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteBlockScalarTrait;

    public function willDump(): string
    {
        return YamlNumber::class;
    }

    /**
     * @param YamlNumber $node
     */
    public function dump(
        YamlNode $node,
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        $text = $this->writeNumber($node);

        $blockScalar = $node->format->blockScalar;
        if ($blockScalar !== null) {
            yield from $this->writeBlockScalar($text, $blockScalar, $node->trailingComment, $options, $indent, $column);

            return;
        }

        yield $text;
    }

    private function writeNumber(YamlNumber $node): string
    {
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

            return $sign.$this->formatIntegerDigits($digits, 3, $format);
        }

        if ($format->type === NumberType::OCTAL) {
            $digits = \is_int($number) ? decoct($number) : $this->writeFloatInBase($number, 8);

            return '0o'.$this->formatIntegerDigits($digits, 3, $format);
        }

        if ($format->type === NumberType::HEXADECIMAL) {
            $digits = \is_int($number) ? dechex($number) : $this->writeFloatInBase($number, 16);

            return '0x'.$this->formatIntegerDigits($digits, 4, $format);
        }

        if ($format->type === NumberType::FLOAT) {
            return $sign.$this->writeFloat((float) $number, $format);
        }

        if ($format->type === NumberType::EXPONENTIAL) {
            return $sign.$this->writeExponential((float) $number, $format);
        }

        if ($format->type === NumberType::INFINITY) {
            return $sign.match ($format->letterCase) {
                LetterCase::CAPITALIZED => '.Inf',
                LetterCase::UPPERCASE => '.INF',
                default => '.inf',
            };
        }

        return match ($format->letterCase) {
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

        if ($format->splitByUnderscore) {
            $digits = strrev(implode('_', str_split(strrev($digits), $groupSize)));
        }

        return $digits;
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
        $export = var_export(abs($number), true);
        [$mantissa] = explode('E', $export);
        [$whole, $fraction] = explode('.', $mantissa);
        $exponent = (int) substr($export, \strlen($mantissa) + 1);

        $digits = $whole.$fraction;
        $significantDigits = ltrim($digits, '0');
        $point = \strlen($whole) + $exponent - (\strlen($digits) - \strlen($significantDigits));
        $significantDigits = rtrim($significantDigits, '0');

        return $significantDigits === '' ? ['0', 1] : [$significantDigits, $point];
    }
}
