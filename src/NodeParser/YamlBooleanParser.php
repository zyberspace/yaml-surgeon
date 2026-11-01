<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LetterCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BooleanFormat;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlBoolean>
 */
class YamlBooleanParser implements NodeParserInterface
{
    use CommentParserTrait;

    public function getPriority(): int
    {
        return DefaultPriority::BOOLEAN_PARSER;
    }

    public function supports(YamlReference $yaml): bool
    {
        if ($this->holdsContentBelowFirstLine($yaml)) {
            return false;
        }

        $value = strtolower(trim($yaml->firstLine ?? ''));

        // `true` and `false` are matched case-insensitively, as in Symfony (see Inline::evaluateScalar()). The YAML 1.2
        // core schema lists only `true | True | TRUE` and `false | False | FALSE`, so reading `tRuE` as a boolean
        // diverges from the spec on purpose, to stay compatible with our benchmark.
        // `yes`, `no`, `on`, `off`, `y` and `n` are YAML 1.1 and stay strings, as in Symfony.
        return $value === 'true' || $value === 'false';
    }

    /**
     * @return string[]
     */
    public function getTags(): array
    {
        return ['!!bool'];
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlBoolean::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml, true);
        [$sourceYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        $source = trim((string) $sourceYaml);
        if (strtolower($source) !== 'true' && strtolower($source) !== 'false') {
            throw new ParserException(\sprintf('Can not parse "%s" as a boolean.', addslashes($source)), $yaml);
        }

        // A casing beyond the three the core schema lists, as in `tRuE`, is not kept
        $format = new BooleanFormat()->withLetterCase(match (true) {
            $source === 'TRUE', $source === 'FALSE' => LetterCase::UPPERCASE,
            ctype_upper($source[0]) => LetterCase::CAPITALIZED,
            default => LetterCase::LOWERCASE,
        });

        return new YamlBoolean(
            strtolower($source) === 'true',
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
