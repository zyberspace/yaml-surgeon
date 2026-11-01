<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\DocumentCollectionFormat;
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

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlDocumentCollection::class;
    }

    /**
     * @throws ParserException If a parent is provided. The interface allows a parent, but a YamlDocumentCollection is
     *                         the root element and can never have one. Also if the YAML is not UTF-8.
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

        // YAML 1.2.2 section 5.2 tells the encoding from the first four bytes, with or without a byte order mark
        $head = $yaml->newFromSelf($yaml->start, 4)->read();
        $unsupportedEncoding = match (true) {
            str_starts_with($head, "\x00\x00\xFE\xFF"), str_starts_with($head, "\x00\x00\x00") => 'UTF-32BE',
            str_starts_with($head, "\xFF\xFE\x00\x00"), substr($head, 1) === "\x00\x00\x00" => 'UTF-32LE',
            str_starts_with($head, "\xFE\xFF"), str_starts_with($head, "\x00") => 'UTF-16BE',
            str_starts_with($head, "\xFF\xFE"), substr($head, 1, 1) === "\x00" => 'UTF-16LE',
            default => null,
        };
        if ($unsupportedEncoding !== null) {
            throw new ParserException(\sprintf(
                'The YAML is encoded in %s, but YAML Surgeon reads UTF-8 only.',
                $unsupportedEncoding,
            ));
        }

        $byteOrderMark = "\xEF\xBB\xBF";
        $hasByteOrderMark = str_starts_with($head, $byteOrderMark);

        $position = $yaml->start;
        $regionStart = $hasByteOrderMark ? $yaml->start + \strlen($byteOrderMark) : $yaml->start;
        $lineNumber = 0;
        $regionHeader = '';
        $prefixStart = null;
        $prefixText = '';
        $directiveStart = null;
        $directiveText = '';
        $endedDocument = null;
        $lineBreak = LineBreak::LF;

        foreach ($yaml->lines() as $line) {
            $lineStart = $position;
            $position += \strlen($line);
            $lineNumber++;

            // A line break never splits a UTF-8 character, so checking line by line finds every invalid byte
            if (preg_match('//u', $line) !== 1) {
                throw new ParserException(\sprintf('The YAML is not valid UTF-8 on line %d.', $lineNumber));
            }

            // The first line decides the line break of the whole file
            if ($lineStart === $yaml->start) {
                if (str_ends_with($line, "\r\n")) {
                    $lineBreak = LineBreak::CRLF;
                }

                // The byte order mark belongs to the file and not to the first document
                if ($hasByteOrderMark) {
                    $lineStart = $regionStart;
                    $line = substr($line, \strlen($byteOrderMark));
                }
            }

            // Directives, comments and blank lines are held back, because they may introduce the document that
            // follows them. Directives are scoped to that single document, and later documents never inherit them.
            $isDirective = $this->isDirective($line);
            $content = trim($line);
            if ($isDirective || $content === '' || str_starts_with($content, '#')) {
                $prefixStart ??= $lineStart;
                $prefixText .= $line;

                if ($isDirective) {
                    $directiveStart ??= $lineStart;
                }

                if ($directiveStart !== null) {
                    $directiveText .= $line;
                }

                continue;
            }

            if ($this->isDocumentMarker($line)) {
                // Comments and blank lines join the header only when nothing else stands in front of them, or they
                // would be taken from the content they follow
                [$cut, $prefix] = match (true) {
                    $prefixStart === $regionStart => [$prefixStart, $prefixText],
                    $directiveStart !== null => [$directiveStart, $directiveText],
                    default => [$lineStart, ''],
                };

                if ($endedDocument !== null) {
                    $addDocument(...$endedDocument);
                    $endedDocument = null;
                }

                $addDocument($regionStart, $cut, $regionHeader, '');

                $regionStart = $cut;
                // Content behind the marker is the first line of the document, so it stays out of the header
                $marker = preg_match('/^--- +(?=[^\s#])/', $line, $match) === 1 ? $match[0] : $line;
                $regionHeader = $prefix.$marker;
                $prefixStart = null;
                $prefixText = '';
                $directiveStart = null;
                $directiveText = '';

                continue;
            }

            if ($this->isDocumentEndMarker($line)) {
                if ($endedDocument !== null) {
                    $addDocument(...$endedDocument);
                }

                // An end marker closes the document it belongs to, so it stays part of the YAML string it ends. The
                // document is added later, because the comments after the last end marker belong to its footer.
                $endedDocument = [$regionStart, $position, $regionHeader, $line];

                $regionStart = $position;
                $regionHeader = '';
                $prefixStart = null;
                $prefixText = '';
                $directiveStart = null;
                $directiveText = '';

                continue;
            }

            // The line is ordinary content. No marker followed the lines held back above it, so they are content too.
            $prefixStart = null;
            $prefixText = '';
            $directiveStart = null;
            $directiveText = '';
        }

        if ($endedDocument !== null && $prefixStart === $regionStart && $directiveStart === null) {
            [$start, , $header, $footer] = $endedDocument;
            $addDocument($start, $position, $header, $footer.$prefixText);
        } else {
            if ($endedDocument !== null) {
                $addDocument(...$endedDocument);
            }

            $addDocument(
                $regionStart,
                $position,
                $regionHeader,
                '',
                // Force at least one empty document if we have none yet
                $documents === [],
            );
        }

        $collection = new YamlDocumentCollection(
            $documents,
            format: new DocumentCollectionFormat()->withLineBreak($lineBreak)->withHasByteOrderMark($hasByteOrderMark),
            yaml: $yaml,
        );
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
