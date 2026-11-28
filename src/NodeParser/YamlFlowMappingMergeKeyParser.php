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
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * Reads a merge key of a flow mapping, as in `{<<: *base}`. A merge key is written like a key/value pair, so this
 * parser reads it like one and only creates a different node. {@see YamlMappingMergeKeyParser::MERGE_KEY_PATTERN}
 * decides which entries are merge keys.
 *
 * @template-extends AbstractFlowMappingKeyValuePairParser<YamlFlowMappingMergeKey>
 */
class YamlFlowMappingMergeKeyParser extends AbstractFlowMappingKeyValuePairParser
{
    public function getPriority(): int
    {
        return DefaultPriority::FLOW_MAPPING_MERGE_KEY_PARSER;
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlFlowMappingMergeKey::class;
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
    ): YamlFlowMappingMergeKey {
        return new YamlFlowMappingMergeKey(
            $value,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
