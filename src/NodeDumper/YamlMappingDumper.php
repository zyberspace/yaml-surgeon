<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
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
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $this->copyFromSource($node, $indent, $column);

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlMappingDumper requires the node dumper collection to be set.');
        }

        $lastChunk = '';

        // A block mapping without a pair has no spelling
        if ($node->data === []) {
            $lastChunk = str_repeat(' ', $column !== 0 ? 0 : $indent).'{}';

            yield $lastChunk;
        }

        foreach ($node->data as $index => $entry) {
            if ($index > 0 && !str_ends_with($lastChunk, "\n")) {
                yield "\n";
            }

            // Only the first entry can start behind an indicator, as in `- k: v`
            $entryColumn = $index === 0 ? $column : 0;

            $entryDumper = $this->nodeDumpers->getDumper($entry::class);
            $entryChunks = $entryDumper->dump(
                $entry,
                $options,
                $indent,
                $entryColumn,
            );
            foreach ($entryChunks as $chunk) {
                yield $chunk;

                if ($chunk !== '') {
                    $lastChunk = $chunk;
                }
            }
        }
    }
}
