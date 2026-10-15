<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements NodeDumperInterface<YamlDocumentCollection>
 */
class YamlDocumentCollectionDumper extends AbstractNodeDumper implements NodeDumperInterface
{
    public function willDump(): string
    {
        return YamlDocumentCollection::class;
    }

    /**
     * @param YamlDocumentCollection $node
     */
    public function dump(
        YamlNode $node,
        bool $forceRecreate,
        LineBreak $lineBreak = LineBreak::LF,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        if (!$forceRecreate && !$node->wasChanged && $node->yaml !== null) {
            yield from $node->yaml->lines();

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlDocumentCollectionDumper requires the node dumper collection to be set.');
        }

        $documentMarker = '---'.$lineBreak->value;

        $previousDocument = null;
        $isLineOpen = false;
        foreach ($node as $document) {
            // Start the next document on a new line, because the last line of a file may end without a line break
            if ($isLineOpen) {
                yield $lineBreak->value;
                $isLineOpen = false;
            }

            // Without a marker between them, two documents would read back as one
            if ($previousDocument?->documentFooter === '' && $document->documentHeader === '') {
                yield $documentMarker;
            }

            $isEmpty = true;
            $documentDumper = $this->nodeDumpers->getDumper($document::class);
            foreach ($documentDumper->dump($document, $forceRecreate, $lineBreak) as $chunk) {
                yield $chunk;

                if ($chunk !== '') {
                    $isEmpty = false;
                    $isLineOpen = !str_ends_with($chunk, "\n");
                }
            }

            // A document without a header, a body and a footer writes nothing, so it would vanish from the file. It
            // gets a "---" of its own, unless the check above already wrote one in front of it. A lone document needs
            // none, because an empty file reads back as one empty document.
            if ($isEmpty && $previousDocument?->documentFooter !== '' && \count($node) > 1) {
                yield $documentMarker;
            }

            $previousDocument = $document;
        }
    }
}
