<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @template-extends AbstractFlowMappingKeyValuePairDumper<YamlFlowMappingKeyValuePair>
 */
class YamlFlowMappingKeyValuePairDumper extends AbstractFlowMappingKeyValuePairDumper
{
    public function willDump(): string
    {
        return YamlFlowMappingKeyValuePair::class;
    }

    /**
     * @param YamlFlowMappingKeyValuePair $node
     */
    protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers): array
    {
        $key = $node->key;
        $keyType = $node->format->keyType;
        if (\is_string($key)) {
            // Set format after construction, so the key keeps its recorded quoting and is not fitted again
            $keyNode = new YamlString($key);
            $keyNode->format = match ($keyType) {
                StringType::PLAIN => new StringFormat()->asPlain(),
                StringType::SINGLE_QUOTED => new StringFormat()->asSingleQuoted(),
                // A key is never a block scalar
                default => new StringFormat()->asDoubleQuoted(),
            };
            $keyDumper = $nodeDumpers->getDumper(YamlString::class);
            $key = implode('', [...$keyDumper->dump($keyNode, new DumpOptions(forceRecreate: true))]);
        }

        return [
            ($node->keyTag === null ? '' : $node->keyTag->name.$node->keyTag->whitespaceAfter).$key,
            $keyType === StringType::PLAIN,
        ];
    }
}
