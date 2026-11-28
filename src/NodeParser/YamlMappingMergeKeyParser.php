<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * Reads a merge key of a block mapping, as in `<<: *base`. A merge key is written like a key/value pair, so this
 * parser reads it like one and only creates a different node.
 *
 * @template-extends AbstractMappingKeyValuePairParser<YamlMappingMergeKey>
 */
class YamlMappingMergeKeyParser extends AbstractMappingKeyValuePairParser
{
    /**
     * Matches the first content line of a merge key, in a block mapping and in a flow mapping. Only a plain `<<` is
     * one. A quoted or tagged `<<` is an ordinary key, the way the spec and the PHP YAML extension read it.
     */
    public const string MERGE_KEY_PATTERN = '/^ *<< *:(?:\s|$)/';

    public function getPriority(): int
    {
        return DefaultPriority::MAPPING_MERGE_KEY_PARSER;
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlMappingMergeKey::class;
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
    ): YamlMappingMergeKey {
        return new YamlMappingMergeKey(
            $value,
            format: $format,
            lineComment: $lineComment,
            trailingComment: $trailingComment,
            parent: $parent,
            yaml: $yaml,
        );
    }
}
