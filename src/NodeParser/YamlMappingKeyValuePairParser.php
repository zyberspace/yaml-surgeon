<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-extends AbstractMappingKeyValuePairParser<YamlMappingKeyValuePair>
 */
class YamlMappingKeyValuePairParser extends AbstractMappingKeyValuePairParser
{
    public function getPriority(): int
    {
        return DefaultPriority::MAPPING_KEY_VALUE_PAIR_PARSER;
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlMappingKeyValuePair::class;
    }

    /**
     * @param YamlNode<mixed> $value
     */
    protected function createEntry(
        MappingKeyValuePairFormat $format,
        int|string|YamlAlias $key,
        YamlNode $value,
        YamlMapping $parent,
        YamlReference $yaml,
        ?LineComment $lineComment,
        ?TrailingComment $trailingComment,
        ?Tag $keyTag,
    ): YamlMappingKeyValuePair {
        return new YamlMappingKeyValuePair(
            $key,
            $value,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            keyTag: $keyTag,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
