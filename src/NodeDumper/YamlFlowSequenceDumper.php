<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowSequence>
 */
class YamlFlowSequenceDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlFlowSequence::class;
    }

    /**
     * @param YamlFlowSequence $node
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
            throw new DumperException('YamlFlowSequenceDumper requires the node dumper collection to be set.');
        }

        // The bytes of a comment behind a comma belong to the sequence, but the value in front of the comma holds it
        if (
            $node->lineComment !== null
            || $node->trailingComment !== null
            || $node->closingComment !== null
            || array_any($node->data, static fn ($item): bool => $item->value->trailingComment !== null)
        ) {
            throw new DumperException('Not implemented.');
        }

        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);

        yield '[';

        foreach ($node->data as $index => $item) {
            if ($index > 0) {
                yield ',';
            }

            $itemDumper = $this->nodeDumpers->getDumper($item::class);
            foreach ($itemDumper->dump($item, $forceRecreate, $lineBreak, $indent, true) as $chunk) {
                yield $chunk;
            }
        }

        if ($node->format->hasTrailingComma) {
            yield ',';
        }

        yield $this->moveIndentation($node->format->paddingBeforeCloser, $shift).']';
    }
}
