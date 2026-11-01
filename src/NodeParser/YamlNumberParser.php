<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Enum\NumberSign;
use YamlSurgeon\Enum\NumberType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\YamlReference;

/**
 * Parses numbers per the YAML 1.2 spec. It reads integers, floats, octals, hexadecimals, exponential notation such as
 * `1e3`, and `.inf` and `.nan`.
 *
 * Quirks for better compatibility with the Symfony YAML parser:
 *   1. Underscores parse as part of a number, such as 1_000 or 1_000.3, although the 1.2 spec has no such spelling.
 *   2. `0755` is the string "0755" and not an integer.
 *
 * @template-implements NodeParserInterface<YamlNumber>
 */
class YamlNumberParser implements NodeParserInterface
{
    use CommentParserTrait;

    /**
     * Matches: 0o14 | 0o1_4 | 0o_14. The prefix is lowercase only and takes no sign, so "0O14" and "+0o14" are
     * strings.
     */
    public const string OCTAL_PATTERN = '/^0o[0-7_]+$/';

    /**
     * Matches: 0x1A | 0x1_A | 0x_1A. The prefix is lowercase only and takes no sign, so "0X1A" and "-0x1A" are
     * strings.
     */
    public const string HEXADECIMAL_PATTERN = '/^0x[0-9a-fA-F_]+$/';

    /**
     * Matches: 1.5 | .5 | 1. | 1e3 | 1E+3 | 1.5e-3 | 1_0e3 | 1e1_0 | .5_.
     */
    public const string FLOAT_PATTERN = '/^[-+]?(?:\.[0-9][0-9_]*|[0-9][0-9_]*(?:\.[0-9_]*)?)(?:[eE][-+]?[0-9][0-9_]*)?$/';

    /**
     * Lists the characters an unsigned number can begin with, a digit or the dot of ".5", ".inf" and ".nan". Every
     * number the core schema spells begins with one of them. So this single character rejects most scalars
     * {@see self::supports()} is handed, before any pattern runs.
     */
    private const string START_CHARACTERS = '.0123456789';

    /**
     * Keeps '0755' a string and not an integer, as Symfony does.
     *
     * Rejects: 00 | 007 | 0755 | -0755 | 01 | 09 | 0_1
     */
    private const string LEADING_ZERO_PATTERN = '/^[-+]?0[0-9_]*[0-9][0-9_]*$/';

    /**
     * Matches: 1 | -1 | +1 | 0 | 1_000 | 1__2 | 1_ | 0_ (digit first, underscores anywhere after it).
     */
    private const string INTEGER_PATTERN = '/^[-+]?[0-9][0-9_]*$/';

    /**
     * Tells whether a number that matches {@see self::FLOAT_PATTERN} above has the type "float" or "exponential". It
     * also reads the exponent sign.
     */
    private const string EXPONENT_PATTERN = '/[eE]([-+]?)/';

    public function getPriority(): int
    {
        return DefaultPriority::NUMBER_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        if ($this->holdsContentBelowFirstLine($yaml)) {
            return false;
        }

        $number = trim($yaml->firstLine ?? '');

        // Quick check if value can be a number at all. Saves us some CPU cycles, as parseNumberType() runs quite a few
        // regex checks which we can avoid if the first letter can't be a number at all.
        $numberWithoutSign = match ($number[0] ?? '') {
            '-', '+' => substr($number, 1),
            default => $number,
        };
        if ($numberWithoutSign === '' || !str_contains(self::START_CHARACTERS, $numberWithoutSign[0])) {
            return false;
        }

        // Could be a number. Do detail inspection.
        return $this->parseNumberType($number) !== null;
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!int', '!!float'];
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlNumber::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);
        [$sourceYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        $source = trim((string) $sourceYaml);
        $type = $this->parseNumberType($source);
        if ($type === null) {
            throw new ParserException(\sprintf('Can not parse "%s" as a number.', addslashes($source)), $yaml);
        }

        // The sign is "+", "-" or none
        $sign = $this->readSign(substr($source, 0, 1));

        $format = match ($type) {
            NumberType::INTEGER => new NumberFormat()->asInteger(),
            NumberType::FLOAT => new NumberFormat()->asFloat(),
            NumberType::EXPONENTIAL => new NumberFormat()->asExponential(),
            NumberType::HEXADECIMAL => new NumberFormat()->asHexadecimal(),
            NumberType::OCTAL => new NumberFormat()->asOctal(),
            NumberType::INFINITY => new NumberFormat()->asInfinity(),
            NumberType::NOT_A_NUMBER => new NumberFormat()->asNotANumber(),
        };
        $format = $format
            ->withSign($sign)
            ->withSplitByUnderscore(str_contains($source, '_'))
            ->withLetterCase(match ($type) {
                NumberType::INTEGER, NumberType::FLOAT, NumberType::OCTAL => null,
                // The `x` has to be lowercase, so the first hex digit that is a letter sets the casing. It is
                // lowercase when there is no such digit, as in "0x123".
                NumberType::HEXADECIMAL => $this->firstLetterIsUppercase(substr($source, 2))
                    ? LetterCase::UPPERCASE
                    : LetterCase::LOWERCASE,
                NumberType::EXPONENTIAL => $this->firstLetterIsUppercase($source)
                    ? LetterCase::UPPERCASE
                    : LetterCase::LOWERCASE,
                NumberType::INFINITY, NumberType::NOT_A_NUMBER => match (ltrim($source, '+-')) {
                    '.inf', '.nan' => LetterCase::LOWERCASE,
                    '.INF', '.NAN' => LetterCase::UPPERCASE,
                    default => LetterCase::CAPITALIZED,
                },
            })
            ->withExponentSign($type === NumberType::EXPONENTIAL ? $this->readExponentSign($source) : null)
        ;

        // `!!float 3` is the float 3.0 in both benchmarks. The tag changes only the data of a plain integer, so the
        // format still writes it without a decimal point.
        $data = $this->readData($source, $type, $sign);
        $tag = $options[AbstractNodeParser::OPTION_TAG] ?? null;
        if ($type === NumberType::INTEGER && $tag instanceof Tag && $tag->resolvedName() === '!!float') {
            $data = (float) $data;
        }

        return new YamlNumber(
            $data,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }

    private function parseNumberType(string $number): ?NumberType
    {
        // .inf and .nan are the easiest types to check
        if (\in_array($number, [
            '.inf',
            '.Inf',
            '.INF',
            // .inf allows an optional "+" or "-" sign
            '+.inf',
            '+.Inf',
            '+.INF',
            '-.inf',
            '-.Inf',
            '-.INF',
        ], true)) {
            return NumberType::INFINITY;
        }

        if (\in_array($number, [
            '.nan',
            '.NaN',
            '.NAN',
        ], true)) {
            return NumberType::NOT_A_NUMBER;
        }

        // Octals and hexadecimals need a specific prefix
        if (str_starts_with($number, '0o') && preg_match(self::OCTAL_PATTERN, $number) === 1) {
            return NumberType::OCTAL;
        }

        if (str_starts_with($number, '0x') && preg_match(self::HEXADECIMAL_PATTERN, $number) === 1) {
            return NumberType::HEXADECIMAL;
        }

        // For integers and floats, we perform a full regex match.
        if (preg_match(self::INTEGER_PATTERN, $number) === 1) {
            return preg_match(self::LEADING_ZERO_PATTERN, $number) === 1 ? null : NumberType::INTEGER;
        }

        if (preg_match(self::FLOAT_PATTERN, $number) === 1) {
            return preg_match(self::EXPONENT_PATTERN, $number) === 1 ? NumberType::EXPONENTIAL : NumberType::FLOAT;
        }

        return null;
    }

    private function readSign(string $character): NumberSign
    {
        return match ($character) {
            '+' => NumberSign::POSITIVE,
            '-' => NumberSign::NEGATIVE,
            default => NumberSign::NONE,
        };
    }

    /**
     * Returns the casing of the first letter, or false when there is no letter. Mixed casing is not preserved.
     */
    private function firstLetterIsUppercase(string $text): bool
    {
        for ($i = 0, $length = \strlen($text); $i < $length; $i++) {
            if (ctype_upper($text[$i])) {
                return true;
            }

            if (ctype_lower($text[$i])) {
                return false;
            }
        }

        return false;
    }

    private function readExponentSign(string $source): NumberSign
    {
        preg_match(self::EXPONENT_PATTERN, $source, $matches);

        return $this->readSign($matches[1]);
    }

    private function readData(string $source, NumberType $type, NumberSign $sign): float|int
    {
        $number = str_replace('_', '', $source);

        return match ($type) {
            NumberType::INTEGER => $this->readInteger($number),
            NumberType::OCTAL => octdec(substr($number, 2)),
            NumberType::HEXADECIMAL => hexdec(substr($number, 2)),
            NumberType::FLOAT, NumberType::EXPONENTIAL => (float) $number,
            NumberType::INFINITY => $sign === NumberSign::NEGATIVE ? -INF : INF,
            NumberType::NOT_A_NUMBER => NAN,
        };
    }

    private function readInteger(string $number): float|int
    {
        $integer = filter_var($number, FILTER_VALIDATE_INT);

        // A base 10 integer outside PHP's integer range becomes a float, because an int would clamp it to PHP_INT_MAX
        return $integer === false ? (float) $number : $integer;
    }
}
