<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowSequenceItem>
 */
class YamlFlowSequenceItemDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlFlowSequenceItem::class;
    }

    /**
     * @param YamlFlowSequenceItem $node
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
            throw new DumperException('YamlFlowSequenceItemDumper requires the node dumper collection to be set.');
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

        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);

        yield $this->moveIndentation($node->format->whitespaceBefore, $shift);

        // A value copied from a block collection ends in the line break of its line, which would move the comma or the
        // closer to the next line
        $lastChunk = null;
        $valueDumper = $this->nodeDumpers->getDumper($value::class);
        foreach ($valueDumper->dump($value, $forceRecreate, $lineBreak, $indent, true) as $chunk) {
            if ($lastChunk !== null) {
                yield $lastChunk;
            }

            $lastChunk = $chunk;
        }

        yield rtrim($lastChunk ?? '', "\r\n");

        yield $this->moveIndentation($node->format->whitespaceAfter, $shift);
    }
}
