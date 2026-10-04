<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlDocumentCollection>
 */
class YamlDocumentCollectionParser extends AbstractNodeParser implements NodeParserInterface
{
    public function getPriority(): int
    {
        return DefaultPriority::DOCUMENT_COLLECTION_PARSER;
    }

    public function supports(YamlReference $yaml): false
    {
        // The YamlDocumentCollectionParser gets called manually on the root element. It should never be used for any
        // child elements.
        return false;
    }

    public function willReturn(): string
    {
        return YamlDocumentCollection::class;
    }

    /**
     * @throws ParserException If a parent is provided. The interface allows a parent, but a YamlDocumentCollection is
     *                         the root element and can never have one.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($parent !== null) {
            throw new ParserException('YamlDocumentCollection can not have a parent but parser was given one.');
        }

        if ($this->nodeParsers === null) {
            throw new ParserException('YamlDocumentCollectionParser requires the node parser collection to be set.');
        }

        $documentParser = $this->nodeParsers->getParser(YamlDocument::class);

        /** @var YamlDocument[] $documents */
        $documents = [];

        /** @var callable[] $setParentCallbacks */
        $setParentCallbacks = [];

        $addDocument = function (
            int $start,
            int $end,
            string $header,
            string $footer,
            bool $forceCreationEvenWhenEmpty = false,
        ) use (
            $yaml,
            $documentParser,
            &$documents,
            &$setParentCallbacks,
        ): void {
            // A YAML string without any bytes is no document. That happens in front of a leading marker and behind a
            // trailing end marker. A YAML string that holds only a "---" line is a document, though. An empty document
            // is a valid null document, and its bytes have to survive for dumping.
            if ($end <= $start && !$forceCreationEvenWhenEmpty) {
                return;
            }

            /** @var YamlDocument $document */
            [$document, $setParent] = $this->createLazyYamlNode(
                $yaml->newFromSelf(start: $start, length: $end - $start),
                $documentParser,
                [
                    YamlDocumentParser::OPTION_DOCUMENT_HEADER => $header,
                    YamlDocumentParser::OPTION_DOCUMENT_FOOTER => $footer,
                ],
            );

            $documents[] = $document;
            $setParentCallbacks[] = $setParent;
        };

        $position = $yaml->start;
        $regionStart = $yaml->start;
        $regionHeader = '';
        $directiveRunStart = null;
        $directiveRunText = '';

        foreach ($yaml->lines() as $line) {
            $lineStart = $position;
            $position += \strlen($line);

            // Directives introduce the document that follows them, so they are held back until that document starts.
            // Their scope is that single document, and later documents never inherit them.
            if ($this->isDirective($line)) {
                $directiveRunStart ??= $lineStart;
                $directiveRunText .= $line;

                continue;
            }

            if ($this->isDocumentMarker($line)) {
                $cut = $directiveRunStart ?? $lineStart;

                $addDocument($regionStart, $cut, $regionHeader, '');

                $regionStart = $cut;
                // Content behind the marker is the first line of the document, so it stays out of the header
                $marker = preg_match('/^--- +(?=[^\s#])/', $line, $match) === 1 ? $match[0] : $line;
                $regionHeader = $directiveRunText.$marker;
                $directiveRunStart = null;
                $directiveRunText = '';

                continue;
            }

            if ($this->isDocumentEndMarker($line)) {
                // An end marker closes the document it belongs to, so it stays part of the YAML string it ends
                $addDocument($regionStart, $position, $regionHeader, $line);

                $regionStart = $position;
                $regionHeader = '';
                $directiveRunStart = null;
                $directiveRunText = '';

                continue;
            }

            // The line is ordinary content. No marker followed the directive lines above it, so they are content too.
            $directiveRunStart = null;
            $directiveRunText = '';
        }

        $addDocument(
            $regionStart,
            $position,
            $regionHeader,
            '',
            // Force at least one empty document if we have none yet
            $documents === [],
        );

        $collection = new YamlDocumentCollection($documents, $yaml);
        foreach ($setParentCallbacks as $setParent) {
            $setParent($collection);
        }

        return $collection;
    }

    private function isDirective(string $line): bool
    {
        return str_starts_with($line, '%');
    }

    private function isDocumentMarker(string $line): bool
    {
        return $this->matchesMarker($line, '---', canCarryContent: true);
    }

    /**
     * @throws ParserException If the line starts a marker but the rest of it is neither whitespace nor a comment.
     */
    private function isDocumentEndMarker(string $line): bool
    {
        return $this->matchesMarker($line, '...', canCarryContent: false);
    }

    /**
     * @throws ParserException If the marker can not carry content but the rest of the line is neither whitespace nor
     *                         a comment.
     */
    private function matchesMarker(string $line, string $marker, bool $canCarryContent): bool
    {
        $line = rtrim($line, "\r\n");

        if (!str_starts_with($line, $marker)) {
            return false;
        }

        // YAML requires whitespace or the line end behind a marker, so "---foo" and "---# comment" are plain scalars
        // and no markers at all
        $rest = substr($line, \strlen($marker));
        if ($rest === '') {
            return true;
        }

        if (!str_starts_with($rest, ' ')) {
            return false;
        }

        if ($canCarryContent) {
            return true;
        }

        // Only a comment may share the line with an end marker
        $rest = trim($rest);
        if ($rest === '' || str_starts_with($rest, '#')) {
            return true;
        }

        throw new ParserException(\sprintf('Invalid YAML document marker "%s".', $line));
    }
}
