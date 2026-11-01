<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\DumpOptions;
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
        DumpOptions $options,
        int $indent = 0,
        int $column = 0,
    ): iterable {
        // The source holds the directives, so the collection is regenerated when no directives are requested
        if (!$options->forceRecreate && !$node->wasChanged && $node->yaml !== null && $options->withDirectives) {
            yield from $node->yaml->lines();

            return;
        }

        if ($this->nodeDumpers === null) {
            throw new DumperException('YamlDocumentCollectionDumper requires the node dumper collection to be set.');
        }

        if ($node->format->hasByteOrderMark) {
            yield "\xEF\xBB\xBF";
        }

        $previousDocument = null;
        $isLineOpen = false;
        foreach ($node as $document) {
            // Start the next document on a new line, because the last line of a file may end without a line break
            if ($isLineOpen) {
                yield "\n";
                $isLineOpen = false;
            }

            // Without a marker between them, two documents would read back as one. The lines above the first
            // directive or the "---" of a document would read back as the lines behind the document above, unless a
            // "..." ends that one.
            if ($previousDocument?->hasEndMarker === false) {
                $hasLinesAbove = $document->format->blankLinesBeforeStartMarker !== 0
                    || $document->startMarkerLineComment !== null;
                $firstDirective = $document->directives[0] ?? null;
                if ($options->withDirectives && $firstDirective !== null) {
                    $hasLinesAbove = $firstDirective->blankLinesBefore !== 0 || $firstDirective->lineComment !== null;
                }

                if ($hasLinesAbove) {
                    yield '...'."\n";
                } elseif (!$document->hasStartMarker) {
                    yield '---'."\n";
                }
            }

            $isEmpty = true;
            $documentDumper = $this->nodeDumpers->getDumper($document::class);
            foreach ($documentDumper->dump($document, $options) as $chunk) {
                yield $chunk;

                if ($chunk !== '') {
                    $isEmpty = false;
                    $isLineOpen = !str_ends_with($chunk, "\n");
                }
            }

            // A document without markers and a body writes nothing, so it would vanish from the file. It gets a "---"
            // of its own, unless the check above already wrote one in front of it. A lone document needs none,
            // because an empty file reads back as one empty document.
            if ($isEmpty && $previousDocument?->hasEndMarker !== false && \count($node) > 1) {
                yield '---'."\n";
            }

            $previousDocument = $document;
        }
    }
}
