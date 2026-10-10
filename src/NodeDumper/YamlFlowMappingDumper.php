<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlFlowMapping>
 */
class YamlFlowMappingDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    use CopyFromSourceTrait;

    public function willDump(): string
    {
        return YamlFlowMapping::class;
    }

    /**
     * @param YamlFlowMapping $node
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
            throw new DumperException('YamlFlowMappingDumper requires the node dumper collection to be set.');
        }

        // The bytes of a comment behind a comma belong to the mapping, but the value in front of the comma holds it
        if (
            $node->lineComment !== null
            || $node->trailingComment !== null
            || $node->closingComment !== null
            || array_any($node->data, static fn ($entry): bool => $entry->value->trailingComment !== null)
        ) {
            throw new DumperException('Not implemented.');
        }

        $shift = $node->yaml === null ? 0 : $indent - $this->readSourceIndent($node);

        // The single pair of `[a: b]` has no braces of its own, and so no comma or padding either
        $format = $node->format;
        if ($format->hasBraces) {
            yield '{';
        }

        foreach ($node->data as $index => $entry) {
            if ($index > 0) {
                yield ',';
            }

            $entryDumper = $this->nodeDumpers->getDumper($entry::class);
            foreach ($entryDumper->dump($entry, $forceRecreate, $lineBreak, $indent, true) as $chunk) {
                yield $chunk;
            }
        }

        if ($format->hasTrailingComma) {
            yield ',';
        }

        if ($format->hasBraces) {
            yield $this->moveIndentation($format->paddingBeforeCloser, $shift).'}';
        }
    }
}
