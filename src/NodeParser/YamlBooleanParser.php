<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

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

        // `true` and `false` are matched case-insensitively, same as symfony (see Inline::evaluateScalar()). The YAML
        // 1.2 core schema only lists `true | True | TRUE` and `false | False | FALSE`, so reading `tRuE` as a boolean
        // is a deliberate divergence from the spec to stay compatible with our benchmark.
        // `yes`, `no`, `on`, `off`, `y` and `n` are YAML 1.1 and stay strings, again same as symfony.
        return $value === 'true' || $value === 'false';
    }

    public function willReturn(): string
    {
        return YamlBoolean::class;
    }

    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        [$contentYaml, $lineComment] = $this->stripLineComments($yaml);
        [$sourceYaml, $trailingComment] = $this->stripScalarComment(
            $contentYaml,
            $this->readFirstLineColumnOption($options),
        );

        // Only the two spellings accepted by supports() ever get here, so anything that is not `true` is `false`
        return new YamlBoolean(
            strtolower(trim((string) $sourceYaml)) === 'true',
            $parent,
            $yaml,
            $lineComment,
            $trailingComment,
        );
    }
}
