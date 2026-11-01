<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-extends AbstractFlowMappingKeyValuePairDumper<YamlFlowMappingMergeKey>
 */
class YamlFlowMappingMergeKeyDumper extends AbstractFlowMappingKeyValuePairDumper
{
    public function willDump(): string
    {
        return YamlFlowMappingMergeKey::class;
    }

    protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers, int $column): array
    {
        return ['<<', true];
    }
}
