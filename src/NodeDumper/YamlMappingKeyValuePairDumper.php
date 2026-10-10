<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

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
        $key = $node->key;
        if (\is_string($key)) {
            // A key is quoted the way a string value is, so `true` and `a: b` stay strings
            $keyNode = new YamlString(new StringFormat(StringType::PLAIN, null, null, null, null, null), '', null);
            $keyNode->data = $key;

            // A plain "<<" is a merge key
            if ($key === '<<') {
                $keyNode->format = $keyNode->format->withType(StringType::SINGLE_QUOTED);
            }

            $key = implode('', [...$nodeDumpers->getDumper(YamlString::class)->dump($keyNode, true)]);
        }

        return ($node->keyTag === null ? '' : $node->keyTag->name.$node->keyTag->whitespaceAfter).$key;
    }
}
