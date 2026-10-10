<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;

/**
 * @template-implements NodeDumperInterface<YamlMappingKeyValuePair>
 */
class YamlMappingKeyValuePairDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlMappingKeyValuePair::class;
    }

    /**
     * @param YamlMappingKeyValuePair $node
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
            throw new DumperException('YamlMappingKeyValuePairDumper requires the node dumper collection to be set.');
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

        $key = $node->key;
        if (\is_string($key)) {
            // A key is quoted the way a string value is, so `true` and `a: b` stay strings
            $keyNode = new YamlString(new StringFormat(StringType::PLAIN, null, null, null, null, null), '', null);
            $keyNode->data = $key;

            // A plain "<<" is a merge key
            if ($key === '<<') {
                $keyNode->format = $keyNode->format->withType(StringType::SINGLE_QUOTED);
            }

            $key = implode('', [...$this->nodeDumpers->getDumper(YamlString::class)->dump($keyNode, true)]);
        }

        yield str_repeat(' ', $isMidLine ? 0 : $indent).$key.':';

        // A copied value from the line below a key or a "-" stays there, at the distance it had to them. A document's
        // root node has no such distance.
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];
        $startsLine = $isBlockCollection || (
            !$forceRecreate
            && !$value->wasChanged
            && $value->yaml !== null
            && (
                $value->originalParent instanceof YamlMappingKeyValuePair
                || $value->originalParent instanceof YamlSequenceItem
            )
            && $this->isAtLineStart($value->yaml)
        );

        $valueIndent = $indent;
        if ($isBlockCollection) {
            // A collection keeps the step it had under its parent, so a file indented by four spaces stays that way
            $step = 2;
            if (
                $value->yaml !== null
                && (
                    $value->originalParent instanceof YamlMappingKeyValuePair
                    || $value->originalParent instanceof YamlSequenceItem
                )
            ) {
                $step = $this->readSourceIndent($value) - $this->readSourceIndent($value->originalParent);
            }

            $valueIndent = $indent + $step;
        }

        // An empty value writes nothing, so it gets no separator either
        $separator = $startsLine ? $lineBreak->value : ' ';
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $valueIndent, !$startsLine) as $chunk) {
            if ($chunk !== '') {
                yield $separator.$chunk;

                $separator = '';
            }
        }
    }
}
