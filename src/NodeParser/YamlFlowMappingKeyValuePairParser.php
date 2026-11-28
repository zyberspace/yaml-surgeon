<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-extends AbstractFlowMappingKeyValuePairParser<YamlFlowMappingKeyValuePair>
 */
class YamlFlowMappingKeyValuePairParser extends AbstractFlowMappingKeyValuePairParser
{
    public function getPriority(): int
    {
        return DefaultPriority::FLOW_MAPPING_KEY_VALUE_PAIR_PARSER;
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlFlowMappingKeyValuePair::class;
    }

    /**
     * @param YamlNode<mixed> $value
     */
    protected function createEntry(
        FlowMappingKeyValuePairFormat $format,
        int|string|YamlAlias $key,
        YamlNode $value,
        YamlFlowMapping $parent,
        YamlReference $yaml,
        ?LineComment $lineComment,
        ?TrailingComment $trailingComment,
        ?Anchor $keyAnchor,
        ?Tag $keyTag,
    ): YamlFlowMappingKeyValuePair {
        return new YamlFlowMappingKeyValuePair(
            $key,
            $value,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            keyAnchor: $keyAnchor,
            keyTag: $keyTag,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
