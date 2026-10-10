<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;

/**
 * @template-implements NodeDumperInterface<YamlSequence>
 */
class YamlSequenceDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;
    use WriteCommentsTrait;

    public function willDump(): string
    {
        return YamlSequence::class;
    }

    /**
     * @param YamlSequence $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlSequenceDumper requires the node dumper collection to be set.');
        }

        $lastChunk = '';

        // A block sequence without an item has no spelling
        if ($node->data === []) {
            $lastChunk = str_repeat(' ', $column !== 0 ? 0 : $indent).'[]';

            yield $lastChunk;
        }

        foreach ($node->data as $index => $entry) {
            if ($index > 0 && !str_ends_with($lastChunk, "\n")) {
                yield $lineBreak->value;
            }

            // Only the first entry can start behind an indicator, as in `- - a`
            $entryColumn = $index === 0 ? $column : 0;

            $entryDumper = $this->nodeDumpers->getDumper($entry::class);
            foreach ($entryDumper->dump($entry, $forceRecreate, $lineBreak, $indent, $entryColumn) as $chunk) {
                yield $chunk;

                if ($chunk !== '') {
                    $lastChunk = $chunk;
                }
            }
        }

        if ($node->format->blankLinesBehindLastEntry !== '') {
            if (!str_ends_with($lastChunk, "\n")) {
                yield $lineBreak->value;
            }

            $lastChunk = $node->format->blankLinesBehindLastEntry;

            yield $lastChunk;
        }

        if ($node->closingComment !== null) {
            if (!str_ends_with($lastChunk, "\n")) {
                yield $lineBreak->value;
            }

            $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);

            yield $this->writeLineComment($node->closingComment, $shift, $lineBreak);
        }
    }
}
