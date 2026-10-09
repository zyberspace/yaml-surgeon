<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;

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
    public function dump(YamlNode $node, bool $forceRecreate): iterable
    {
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

        yield $node->documentHeader;

        $lastChunk = $node->documentHeader;

        foreach ($this->nodeDumpers->getDumper($child::class)->dump($child, $forceRecreate) as $chunk) {
            yield $chunk;

            if ($chunk !== '') {
                $lastChunk = $chunk;
            }
        }

        // A regenerated scalar ends without a line break, and so does a header with content behind "--- "
        if ($lastChunk !== '' && !str_ends_with($lastChunk, "\n")) {
            /** @var YamlDocumentCollection $collection The constructor of a document requires one */
            $collection = $node->parent;

            yield $collection->format->lineBreak->value;
        }

        yield $node->documentFooter;
    }
}
