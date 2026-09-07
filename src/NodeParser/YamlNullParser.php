<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlNull>
 */
class YamlNullParser implements NodeParserInterface
{
    use CommentParserTrait;

    public function getPriority(): int
    {
        return DefaultPriority::NULL_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        if ($this->holdsContentBelowFirstLine($yaml)) {
            return false;
        }

        $value = trim($yaml->firstLine ?? '');

        // An empty region is a null value, and this is the only parser that claims one. It covers a key without a
        // value (`n:`) and an empty document (`---\n---\n`), both of which have no bytes left to detect anything
        // from and would otherwise end in "No parser found for the given YAML".
        if ($value === '') {
            return true;
        }

        // `null` is matched case-insensitively, same as symfony (see Inline::evaluateScalar()). The YAML 1.2 core
        // schema only lists `null | Null | NULL`, so reading `nUlL` as null is a deliberate divergence from the spec
        // to stay compatible with our benchmark.
        return $value === '~' || strtolower($value) === 'null';
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!null'];
    }

    public function willReturn(): string
    {
        return YamlNull::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        [$sourceYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        $source = trim((string) $sourceYaml);
        if ($source !== '' && $source !== '~' && strtolower($source) !== 'null') {
            throw new ParserException(\sprintf('Can not parse "%s" as null.', addslashes($source)), $yaml);
        }

        return new YamlNull(null, $parent, $yaml, $lineComment, $trailingComment);
    }
}
