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
    protected function writeKey(YamlNode $node, NodeDumperCollection $nodeDumpers, int $column): array
    {
        // A colon glued to an alias would read as part of its name
        $keyAlias = $node->keyAlias;
        if ($keyAlias !== null) {
            return ['*'.$keyAlias->name, true];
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

        $format = $node->format;
        $properties = $this->writeNodeProperties($node->keyAnchor, $node->keyTag, $this->writeGap(
            lineBreaks: $format->lineBreaksBetweenKeyProperties,
            spaces: $format->spacesBetweenKeyProperties,
            sameLineSpaces: 1,
            minimumSpaces: 1,
            baseColumn: $column,
            newLineSpaces: 2,
        ));
        if ($properties !== '') {
            $properties .= $this->writeGap(
                lineBreaks: $format->lineBreaksBeforeKey,
                spaces: $format->spacesBeforeKey,
                sameLineSpaces: 1,
                minimumSpaces: 1,
                baseColumn: $column,
                newLineSpaces: 2,
            );
        }

        return [$properties.$key, $keyType === StringType::PLAIN];
    }
}
