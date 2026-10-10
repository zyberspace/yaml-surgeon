<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;

/**
 * @template-implements NodeDumperInterface<YamlDocument>
 */
class YamlDocumentDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    public function willDump(): string
    {
        return YamlDocument::class;
    }

    /**
     * @param YamlDocument $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        bool $isMidLine = false,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $node->yaml->lines();

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlDocumentDumper requires the node dumper collection to be set.');
        }

        $child = $node->data;
        if ($child->anchor !== null || $child->tag !== null) {
            throw new DumperException('Not implemented.');
        }

        $header = $node->documentHeader;
        $isRootMidLine = $header !== '' && !str_ends_with($header, "\n");

        // A block collection can not start behind "--- ", so it moves to the next line
        $isBlockCollection = ($child instanceof YamlMapping || $child instanceof YamlSequence) && $child->data !== [];
        if ($isRootMidLine && $isBlockCollection) {
            $header = rtrim($header, ' ').$lineBreak->value;
            $isRootMidLine = false;
        }

        yield $header;

        $lastChunk = $header;

        $childDumper = $this->nodeDumpers->getDumper($child::class);
        foreach ($childDumper->dump($child, $forceRecreate, $lineBreak, 0, $isRootMidLine) as $chunk) {
            yield $chunk;

            if ($chunk !== '') {
                $lastChunk = $chunk;
            }
        }

        // A regenerated scalar ends without a line break, and so does a header with content behind "--- "
        if ($lastChunk !== '' && !str_ends_with($lastChunk, "\n")) {
            yield $lineBreak->value;
        }

        yield $node->documentFooter;
    }
}
