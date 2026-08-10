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
        $firstLine = trim($yaml->firstLine ?? '');

        // General:
        // The YamlNumberParser has a higher priority than this parser and checks first, so we don't need to check if
        // the value is possibly a number instead of a string.

        // A line that is nothing but one quoted scalar, escapes included. Its colons belong to the scalar.
        // Easier to read variant: /^(?:"(?:[^"\\]|\\.)*"|'(?:[^']|'')*')$/
        if (preg_match('/^(?:"(?:[^"\\\]|\\\.)*"|\'(?:[^\']|\'\')*\')$/', $firstLine) === 1) {
            return true;
        }

        // Any run of characters in which no colon is followed by whitespace or the end of the line.
        // The YamlMappingParser runs after this, so we have to explicitly exclude any possible YAML mapping keys.
        return preg_match('/^(?!-\s)(?:[^:]|:(?!\s|$))+$/', $firstLine) === 1;
    }

    public function willReturn(): string
    {
        return YamlString::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        $string = trim((string) $yaml);

        if (str_starts_with($string, '"') && str_ends_with($string, '"')) {
            $string = stripcslashes(substr($string, 1, -1));
        } elseif (str_starts_with($string, "'") && str_ends_with($string, "'")) {
            $saveKey = '_SAVE'.uniqid().'_';
            $string = substr($string, 1, -1);
            $string = str_replace('\\\\', $saveKey, $string); // Ignore double backslashes
            $string = str_replace("\\'", "'", $string);
            $string = str_replace($saveKey, '\\\\', $string);
        }

        return new YamlString($string, $parent, $yaml);
    }
}
