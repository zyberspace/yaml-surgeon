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
        // TODO: Add tests for trim
        return preg_match('/^[+-]?(\d+|\d*\.\d+) *$/', trim($yaml->firstLine ?? '')) === 1;
    }

    public function willReturn(): string
    {
        return YamlNumber::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null): YamlNode
    {
        // TODO: Add tests for trim
        $value = trim((string) $yaml);

        // If float
        if (preg_match('/^[+-]?\d*\.\d+ *$/', $value)) {
            return new YamlNumber((float) $value, $parent, $yaml);
        }

        // Else the number is an integer (we don't match any other YAML number types yet)
        return new YamlNumber((int) $value, $parent, $yaml);
    }
}
