<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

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
        $isKeyPlain = true;
        if (\is_string($key)) {
            // A key is quoted the way a string value in a flow collection is, so `true` and `a, b` stay strings.
            // Setting the data marks the parent as changed, so the key gets a pair of its own.
            $keyNode = new YamlString(
                new StringFormat($node->format->keyType, null, null, null, null, null),
                '',
                new YamlFlowMappingKeyValuePair($node->format, $key, $node->value, null),
            );
            $keyNode->data = $key;

            // A plain "<<" is a merge key
            if ($key === '<<' && $keyNode->format->type === StringType::PLAIN) {
                $keyNode->format = $keyNode->format->withType(StringType::SINGLE_QUOTED);
            }

            $isKeyPlain = $keyNode->format->type === StringType::PLAIN;
            $key = implode('', [...$nodeDumpers->getDumper(YamlString::class)->dump($keyNode, true)]);
        }

        return [($node->keyTag === null ? '' : $node->keyTag->name.$node->keyTag->whitespaceAfter).$key, $isKeyPlain];
    }
}
