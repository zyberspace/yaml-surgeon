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
        // Allow integers and floats with optional leading sign and trailing spaces
        return preg_match('/^[+-]?(\d+|\d*\.\d+) *$/', $yaml->firstLine ?? '') === 1;
    }

    public function willReturn(): string
    {
        return YamlNumber::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null): YamlNode
    {
        $value = (string) $yaml;

        // If float
        if (preg_match('/^[+-]?\d*\.\d+ *$/', $value)) {
            return new YamlNumber($yaml, (float) $value, $parent);
        }

        // Else the number is an integer (we don't match any other YAML number types yet)
        return new YamlNumber($yaml, (int) $value, $parent);
    }
}
