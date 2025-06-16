<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlString>
 */
class YamlStringParser implements NodeParserInterface
{
    public function getPriority(): int
    {
        return DefaultPriority::STRING_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        // The YamlNumberParser has a higher priority than this parser and checks first, so we don't need to check if
        // the value is possibly a number instead of a string.
        // TODO: Quotation marks & multiline strings
        return preg_match('/^(?!-\s)([^:]*(:[^:\s])?[^:]+)+?$/', $yaml->firstLine ?? '') === 1;
    }

    public function willReturn(): string
    {
        return YamlString::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null): YamlNode
    {
        // TODO: Quotation marks & multiline strings
        return new YamlString($yaml, (string) $yaml, $parent);
    }
}
