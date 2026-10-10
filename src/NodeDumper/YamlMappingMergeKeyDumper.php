<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-extends AbstractMappingKeyValuePairDumper<YamlMappingMergeKey>
 */
class YamlMappingMergeKeyDumper extends AbstractMappingKeyValuePairDumper
{
    public function willDump(): string
    {
        return YamlMappingMergeKey::class;
    }

    protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): string
    {
        return '<<';
    }
}
