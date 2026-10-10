<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlFlowMappingKeyValuePair>
 */
class YamlFlowMappingKeyValuePairDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlFlowMappingKeyValuePair::class;
    }

    /**
     * @param YamlFlowMappingKeyValuePair $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        bool $isMidLine = false,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $isMidLine);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException(
                'YamlFlowMappingKeyValuePairDumper requires the node dumper collection to be set.',
            );
        }

        // Comments, anchors and tags can not be written yet. This counts for the value too, because the pair
        // writes the bytes in front of its value.
        $value = $node->value;
        if (
            $node->lineComment !== null
            || $node->trailingComment !== null
            || $node->keyTag !== null
            || $value->lineComment !== null
            || $value->trailingComment !== null
            || $value->anchor !== null
            || $value->tag !== null
        ) {
            throw new DumperException('Not implemented.');
        }

        $format = $node->format;
        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);

        $key = $node->key;
        $isKeyPlain = true;
        if (\is_string($key)) {
            // A key is quoted the way a string value in a flow collection is, so `true` and `a, b` stay strings.
            // Setting the data marks the parent as changed, so the key gets a pair of its own.
            $keyNode = new YamlString(
                new StringFormat($format->keyType, null, null, null, null, null),
                '',
                new YamlFlowMappingKeyValuePair($format, $key, $value, null),
            );
            $keyNode->data = $key;

            // A plain "<<" is a merge key
            if ($key === '<<' && $keyNode->format->type === StringType::PLAIN) {
                $keyNode->format = $keyNode->format->withType(StringType::SINGLE_QUOTED);
            }

            $isKeyPlain = $keyNode->format->type === StringType::PLAIN;
            $key = implode('', [...$this->nodeDumpers->getDumper(YamlString::class)->dump($keyNode, true)]);
        }

        yield $this->moveIndentation($format->whitespaceBefore, $shift)
            .$key
            .$this->moveIndentation($format->whitespaceBeforeColon, $shift)
            .':'
            .$this->moveIndentation($format->whitespaceAfterColon, $shift);

        // Behind a plain key, a colon only ends the key when whitespace or a bracket follows it, so `{"a":1}` keeps
        // its glued colon and `{a: 1}` needs the space
        $needsSpace = $isKeyPlain && $format->whitespaceAfterColon === '';

        // A value copied from a block collection ends in the line break of its line, which would move the comma or the
        // closer to the next line
        $lastChunk = null;
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $indent, true) as $chunk) {
            if ($needsSpace && $chunk !== '') {
                if ($chunk[0] !== '[' && $chunk[0] !== '{') {
                    $chunk = ' '.$chunk;
                }

                $needsSpace = false;
            }

            if ($lastChunk !== null) {
                yield $lastChunk;
            }

            $lastChunk = $chunk;
        }

        yield rtrim($lastChunk ?? '', "\r\n");

        yield $this->moveIndentation($format->whitespaceAfter, $shift);
    }
}
