<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;

/**
 * @template-implements NodeDumperInterface<YamlSequenceItem>
 */
class YamlSequenceItemDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlSequenceItem::class;
    }

    /**
     * @param YamlSequenceItem $node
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
            throw new DumperException('YamlSequenceItemDumper requires the node dumper collection to be set.');
        }

        // Comments, anchors and tags can not be written yet. This counts for the value too, because the item
        // writes the bytes in front of its value.
        $value = $node->value;
        if (
            $node->lineComment !== null
            || $node->trailingComment !== null
            || $value->lineComment !== null
            || $value->trailingComment !== null
            || $value->anchor !== null
            || $value->tag !== null
        ) {
            throw new DumperException('Not implemented.');
        }

        yield str_repeat(' ', $isMidLine ? 0 : $indent).'-';

        // A collection from the line below stays there, and so does a copied value from the line below a key or a
        // "-", at the distance it had to them. A document's root node has no such distance. A regenerated scalar
        // moves behind the indicator.
        $isBlockCollection = ($value instanceof YamlMapping || $value instanceof YamlSequence) && $value->data !== [];
        $startsLine = $value->yaml !== null
            && $this->isAtLineStart($value->yaml)
            && ($isBlockCollection || (
                !$forceRecreate
                && !$value->wasChanged
                && (
                    $value->originalParent instanceof YamlMappingKeyValuePair
                    || $value->originalParent instanceof YamlSequenceItem
                )
            ));

        $valueIndent = $indent;
        $separator = $startsLine ? $lineBreak->value : ' ';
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

            // A sequence below a key may sit at the key's own column, which is no step below a "-"
            $valueIndent = $indent + ($startsLine ? max(1, $step) : $step);
            if (!$startsLine) {
                $separator = str_repeat(' ', $valueIndent - $indent - 1);
            }
        }

        // An empty value writes nothing, so it gets no separator either
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $valueIndent, !$startsLine) as $chunk) {
            if ($chunk !== '') {
                yield $separator.$chunk;

                $separator = '';
            }
        }
    }
}
