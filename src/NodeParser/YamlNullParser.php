<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\NullFormat;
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

        // An empty YAML string is a null value, and this is the only parser that claims one. That covers a key without
        // a value (`n:`) and an empty document (`---\n---\n`). Neither has bytes left to detect anything from, so
        // without this check both would end in "No parser found for the given YAML".
        if ($value === '') {
            return true;
        }

        // `null` is matched case-insensitively, as in Symfony (see Inline::evaluateScalar()). The YAML 1.2 core schema
        // lists only `null | Null | NULL`, so reading `nUlL` as null diverges from the spec on purpose, to stay
        // compatible with our benchmark.
        return $value === '~' || strtolower($value) === 'null';
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!null'];
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlNull::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);
        [$sourceYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        $source = trim((string) $sourceYaml);
        if ($source !== '' && $source !== '~' && strtolower($source) !== 'null') {
            throw new ParserException(\sprintf('Can not parse "%s" as null.', addslashes($source)), $yaml);
        }

        // A casing beyond the three the core schema lists, as in `nUlL`, is not kept
        $format = match (true) {
            $source === '' => new NullFormat()->asEmpty(),
            $source === '~' => new NullFormat()->asTilde(),
            $source === 'NULL' => new NullFormat()->withLetterCase(LetterCase::UPPERCASE),
            ctype_upper($source[0]) => new NullFormat()->withLetterCase(LetterCase::CAPITALIZED),
            default => new NullFormat(),
        };

        return new YamlNull(
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
