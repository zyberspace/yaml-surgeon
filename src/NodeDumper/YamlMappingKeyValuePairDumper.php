<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\StringType;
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
        $keyAlias = $node->keyAlias;
        if ($keyAlias !== null) {
            return '*'.$keyAlias->name;
        }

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

        $keyTag = '';
        if ($node->keyTag !== null) {
            $keyTag = $node->keyTag->name.str_repeat(' ', $node->format->spacesBeforeKey);
        }

        return $keyTag.$key;
    }
}
