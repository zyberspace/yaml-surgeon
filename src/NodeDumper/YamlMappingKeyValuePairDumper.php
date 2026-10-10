<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @template-extends AbstractMappingKeyValuePairDumper<YamlMappingKeyValuePair>
 */
class YamlMappingKeyValuePairDumper extends AbstractMappingKeyValuePairDumper
{
    public function willDump(): string
    {
        return YamlMappingKeyValuePair::class;
    }

    /**
     * @param YamlMappingKeyValuePair $node
     */
    protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): string
    {
        $key = $node->key;
        $keyType = $node->format->keyType;
        if (\is_string($key)) {
            $keyNode = new YamlString(new StringFormat($keyType, null, null, null, null, null), $key, null);
            $key = implode('', [...$nodeDumpers->getDumper(YamlString::class)->dump($keyNode, true)]);
        }

        return ($node->keyTag === null ? '' : $node->keyTag->name.$node->keyTag->whitespaceAfter).$key;
    }
}
