<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlNumber>
 */
class YamlNumberParser implements NodeParserInterface
{
    public function getPriority(): int
    {
        return DefaultPriority::NUMBER_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        $number = trim($yaml->firstLine ?? '');

        // An integer must not carry a redundant leading zero: "0755" is not the decimal 755. YAML 1.1 read it as the
        // octal 493 (ext-yaml still does), YAML 1.2 spells that "0o755", so the value is ambiguous and stays a string,
        // same as symfony. Only a zero followed by a further digit is rejected, so "0" and "0_" keep their meaning and
        // floats are untouched — "00.5" is 0.5 and "0755.5" is 755.5 for symfony too.
        // Rejects: 00 | 007 | 0755 | -0755 | 01 | 09 | 0_1
        if (preg_match('/^[+-]?0[0-9_]*[0-9][0-9_]*$/', $number) === 1) {
            return false;
        }

        // Allow integers and floats with optional leading sign, trailing spaces and underscores.
        // There is some confusion if underscores are actually part of the YAML 1.2 spec, but we want to stay close to
        // the symfony YAML parser, and it still supports the underscores.
        // See discussion at https://github.com/symfony/symfony/issues/27120.
        // Matches: 1 | 1_000 | 1__2 | 1_ | 1.5 | 1._5 (digit first, underscores anywhere after it)
        //          .5 (no integer part — then a digit has to follow the dot, so "._5" stays a string, same as symfony)
        return preg_match('/^[+-]?([0-9][0-9_]*(\.[0-9_]+)?|\.[0-9][0-9_]*)$/', $number) === 1;
    }

    public function willReturn(): string
    {
        return YamlNumber::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        $value = trim(str_replace('_', '', (string) $yaml));

        // If float
        if (preg_match('/^[+-]?\d*\.\d+ *$/', $value)) {
            return new YamlNumber((float) $value, $parent, $yaml);
        }

        // Else the number is an integer (we don't match any other YAML number types yet)
        return new YamlNumber((int) $value, $parent, $yaml);
    }
}
