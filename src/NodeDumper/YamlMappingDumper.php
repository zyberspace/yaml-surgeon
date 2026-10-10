<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlMapping>
 */
class YamlMappingDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlMapping::class;
    }

    /**
     * @param YamlMapping $node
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
            throw new DumperException('YamlMappingDumper requires the node dumper collection to be set.');
        }

        if ($node->closingComment !== null) {
            throw new DumperException('Not implemented.');
        }

        // A block mapping without a pair has no spelling
        if ($node->data === []) {
            yield str_repeat(' ', $isMidLine ? 0 : $indent).'{}';
        }

        $lastChunk = '';
        foreach ($node->data as $index => $entry) {
            if ($index > 0 && !str_ends_with($lastChunk, "\n")) {
                yield $lineBreak->value;
            }

            // Only the first entry can start behind an indicator, as in `- k: v`
            $isEntryMidLine = $isMidLine && $index === 0;

            $entryDumper = $this->nodeDumpers->getDumper($entry::class);
            foreach ($entryDumper->dump($entry, $forceRecreate, $lineBreak, $indent, $isEntryMidLine) as $chunk) {
                yield $chunk;

                if ($chunk !== '') {
                    $lastChunk = $chunk;
                }
            }
        }
    }
}
