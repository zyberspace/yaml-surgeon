<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\DocumentFormat;
use YamlSurgeon\Node\Directive;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlDocument>
 */
class YamlDocumentParser extends AbstractNodeParser implements NodeParserInterface
{
    public const string OPTION_DOCUMENT_HEADER = 'documentHeader';

    public const string OPTION_DOCUMENT_FOOTER = 'documentFooter';

    public function __construct(
        private readonly BlockParserInterface $blockParser,
    ) {
    }

    public function getPriority(): int
    {
        return DefaultPriority::DOCUMENT_PARSER;
    }

    public function supports(YamlReference $yaml): false
    {
        // The YamlDocumentParser gets called by the YamlDocumentCollectionParser. It should never be used for any
        // child elements.
        return false;
    }

    public function parsesUnclaimedTags(): bool
    {
        return false;
    }

    public function willReturn(): string
    {
        return YamlDocument::class;
    }

    /**
     * @param array<string, mixed> $options {@see self::OPTION_DOCUMENT_HEADER}, {@see self::OPTION_DOCUMENT_FOOTER}
     *
     * @throws ParserException If the parent is not a YamlDocumentCollection, an option has the wrong type, or a block
     *                         collection starts on the line of the document marker.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null, array $options = []): YamlNode
    {
        if ($yaml->length === null) {
            // YamlDocumentCollectionParser will always pass the YAML reference with a defined length
            throw new \InvalidArgumentException(
                'YamlDocumentParser requires the length of yaml reference to be set.',
            );
        }

        if (!$parent instanceof YamlDocumentCollection) {
            throw new ParserException('YamlDocument can only be parsed with a parent of type YamlDocumentCollection.');
        }

        $documentHeader = $this->readStringOption($options, self::OPTION_DOCUMENT_HEADER);
        $documentFooter = $this->readStringOption($options, self::OPTION_DOCUMENT_FOOTER);
        $headerEnd = $yaml->start + \strlen($documentHeader);
        $footerStart = $yaml->start + $yaml->length - \strlen($documentFooter);

        $directives = [];
        $blankLinesAbove = 0;
        $commentAbove = null;
        $bodyStart = $headerEnd;
        $firstLineColumn = 0;
        $startMarkerTrailingComment = null;
        $whitespaceBehindMarker = '';
        if ($documentHeader !== '') {
            // Read the directives above "---", each with the blank lines and the comment lines above it. The header
            // ends with the "---" line, which ends the loop.
            $position = $yaml->start;
            while (true) {
                $rest = $yaml->newFromSelf($position);
                $blankLinesAbove = substr_count($this->readBlankLinesInFront($rest), "\n");
                [$rest, $commentAbove] = $this->stripLineComments($rest);
                $line = $rest->firstLine ?? '';
                if (!str_starts_with($line, '%')) {
                    break;
                }

                [$directiveYaml, $trailingComment] = $this->stripTrailingComment($rest);
                $directives[] = new Directive(
                    rtrim($trailingComment === null ? $line : (string) $directiveYaml, " \r\n"),
                )
                    ->withBlankLinesBefore($blankLinesAbove)
                    ->withLineComment($commentAbove)
                    ->withTrailingComment($trailingComment)
                ;

                $position = $rest->start;
                $lineCount = $trailingComment === null ? 1 : substr_count($trailingComment->text, "\n") + 1;
                foreach ($rest->lines($lineCount) as $directiveLine) {
                    $position += \strlen($directiveLine);
                }
            }

            // What is left of the header is the "---" line. A comment behind it ends the line, so the root node starts
            // below that comment. Content behind "--- " starts the root node on the marker's line, as many columns in
            // as the header holds of that line.
            $markerStart = $rest->start;
            [$behindComment, $startMarkerTrailingComment] = $this->stripCommentBehindSeparator(
                $yaml->newFromSelf($markerStart + 3, $footerStart - $markerStart - 3),
                3,
            );
            if ($startMarkerTrailingComment !== null) {
                $bodyStart = $behindComment->start + \strlen($behindComment->firstLine ?? '');
            } elseif (!str_ends_with($documentHeader, "\n") && $footerStart > $headerEnd) {
                $firstLineColumn = $headerEnd - $markerStart;
                $whitespaceBehindMarker = str_repeat(' ', $firstLineColumn - 3);
            }
        }

        // Everything between the header and the footer is the body of the document
        $body = $yaml->newFromSelf(start: $bodyStart, length: $footerStart - $bodyStart);
        $childOptions = [
            self::OPTION_CAN_CONTAIN_TAG => true,
            self::OPTION_CAN_CONTAIN_ANCHOR => true,
            self::OPTION_FIRST_LINE_COLUMN => $firstLineColumn,
        ];
        [$childNode, $setChildNodeParent] = $this->createLazyYamlNode($body, parserOptions: $childOptions);

        $isBlockCollection = $childNode instanceof YamlMapping || $childNode instanceof YamlSequence;
        if ($firstLineColumn > 0 && $isBlockCollection) {
            [$collection] = $this->stripLineComments($childNode->yaml ?? $body);
            if ($collection->start < $body->start + \strlen($body->firstLine ?? '')) {
                throw new ParserException('A block collection can not start on the line of a document marker.');
            }
        }

        // The blank and comment lines behind the root node belong to the document. They join no block, because no
        // block follows them. The root node sits in column -1 (YAML 1.2.2 section 9.1.3), so the body of a block
        // scalar may start in column 0, as in example 9.5. A comment line in that column is then body text.
        [$content] = $this->stripLineComments($childNode->yaml ?? $body);
        if (\in_array(substr(trim($content->firstLine ?? ''), 0, 1), ['|', '>'], true)) {
            $blocks = $this->blockParser->parseBlocks($content, -1);
        } else {
            $blocks = $this->blockParser->parseBlocks($body, $firstLineColumn);
        }
        $contentEnd = \count($blocks) === 0 ? $body->start : $blocks->last->start + $blocks->last->length;

        $closingYaml = $body->newFromSelf($contentEnd, $body->start + $body->length - $contentEnd);
        [, $closingComment] = $this->stripLineComments($closingYaml);
        $blankLinesBehindRootNode = substr_count($this->readBlankLinesInFront($closingYaml), "\n");

        // A flow collection hands its possible anchors on to its entries, so a root flow collection needs every name
        // in the body
        $possibleAnchors = [];
        foreach ($blocks as $block) {
            array_push($possibleAnchors, ...$block->possibleAnchors);
        }
        $childOptions[self::OPTION_RESOLVED_POSSIBLE_ANCHORS] = $possibleAnchors;

        [$childNode, $setChildNodeParent] = $this->createLazyYamlNode(
            $body->newFromSelf($body->start, $contentEnd - $body->start),
            parserOptions: $childOptions,
        );

        // Read the whitespace in front of the root node, its properties or its comment lines. In front of a block
        // collection without properties, the blank lines and the comment lines belong to its first entry.
        $nodeYaml = $childNode->yaml ?? $body;
        [$nodeContent, $ownLineComment] = $this->stripLineComments($nodeYaml);
        [
            ,
            $anchor,
            $tag,
            $propertiesComment,
            $whitespaceBetweenProperties,
            $whitespaceBehindProperties,
        ] = $this->stripNodeProperties($body, true, true);
        $isEmpty = trim($nodeContent->firstLine ?? '') === '';
        $isFirstEntryInFront = $isBlockCollection && $nodeYaml->start === $body->start;
        $whitespaceBehindHeader = '';
        if ($firstLineColumn === 0) {
            // A comment in front of the properties holds the blank lines around it
            $isCommentSkipped = $isFirstEntryInFront || $propertiesComment !== null;
            $blankLines = '';
            foreach ($body->lines() as $line) {
                $indentation = strspn($line, ' ');
                if (trim($line) === '' || ($isCommentSkipped && $line[$indentation] === '#')) {
                    $blankLines .= $isCommentSkipped ? '' : $line;

                    continue;
                }

                if ($line[$indentation] !== '#') {
                    $whitespaceBehindHeader = $blankLines.str_repeat(' ', $indentation);
                }

                break;
            }
        }

        // Read the whitespace in front of a root node that starts its own line below its properties or comment lines
        $propertiesYaml = $body->newFromSelf($body->start, $nodeYaml->start - $body->start);
        $isBelowProperties = str_contains($propertiesYaml->read(), "\n");
        $isBelowComment = !$isBlockCollection && $ownLineComment !== null;
        $whitespaceInFrontOfRootNode = '';
        if (!$isEmpty && ($isBelowProperties || $isBelowComment)) {
            $rootLine = $nodeContent->firstLine ?? '';
            $whitespaceInFrontOfRootNode = str_repeat(' ', strspn($rootLine, ' '));
            if (!$isBlockCollection && !$isBelowComment) {
                $whitespaceInFrontOfRootNode = $nodeYaml->newFromSelf(
                    $nodeYaml->start,
                    $nodeContent->start - $nodeYaml->start,
                )->read().$whitespaceInFrontOfRootNode;
            }
        }

        // Each gap counts from the "---" line, or from the line a "---" line would stand on. Comment lines hold the
        // blank lines around them, so a gap in front of them ends at their first line, and the node below them takes
        // the indentation of its line.
        $lead = $firstLineColumn > 0 ? $whitespaceBehindMarker : "\n".$whitespaceBehindHeader;
        $hasProperties = $anchor !== null || $tag !== null;
        $propertiesGap = [0, null];
        $betweenGap = [0, null];
        if ($anchor !== null && $tag !== null) {
            $betweenGap = $this->readGap(
                whitespace: $whitespaceBetweenProperties,
                sameLineSpaces: 1,
                baseColumn: 0,
                newLineSpaces: 0,
            );
        }
        $lastWhitespace = !$hasProperties ? $lead : $whitespaceBehindProperties;
        if ($hasProperties) {
            $propertiesGap = $this->readGap(
                whitespace: $lead,
                sameLineSpaces: 1,
                baseColumn: 0,
                newLineSpaces: 0,
            );
        }
        [$lineBreaksBeforeRootNode, $spacesBeforeRootNode] = $this->readGap(
            whitespace: $lastWhitespace.$whitespaceInFrontOfRootNode,
            sameLineSpaces: 1,
            baseColumn: 0,
            newLineSpaces: 0,
        );
        if ($isBlockCollection || $isBelowComment) {
            $lineBreaksBeforeRootNode = $isBlockCollection || str_contains($lastWhitespace, "\n") ? 1 : 0;
            $rootIndentation = \strlen(
                $isBlockCollection && !$hasProperties ? $whitespaceBehindHeader : $whitespaceInFrontOfRootNode,
            );
            $spacesBeforeRootNode = $rootIndentation === 0 ? null : $rootIndentation;
        } elseif ($isEmpty) {
            $spacesBeforeRootNode = null;
        }

        // The "..." line may carry a comment. Behind the last document, the blank lines and the comment lines below it
        // belong to the document too.
        $endMarkerTrailingComment = null;
        $endMarkerClosingComment = null;
        $blankLinesBehindEndMarker = 0;
        if ($documentFooter !== '') {
            [$behindComment, $endMarkerTrailingComment] = $this->stripCommentBehindSeparator(
                $yaml->newFromSelf($footerStart + 3, \strlen($documentFooter) - 3),
                3,
            );
            $closingStart = $behindComment->start + \strlen($behindComment->firstLine ?? '');
            $closingYaml = $yaml->newFromSelf($closingStart, $yaml->start + $yaml->length - $closingStart);
            $blankLinesBehindEndMarker = substr_count($this->readBlankLinesInFront($closingYaml), "\n");
            [, $endMarkerClosingComment] = $this->stripLineComments($closingYaml);
        }

        $rootNodeCommentPlacement = LineCommentPlacement::BEHIND_PROPERTIES;
        if ($propertiesComment !== null || ($isBelowComment && $anchor === null && $tag === null)) {
            $rootNodeCommentPlacement = LineCommentPlacement::IN_FRONT_OF_PROPERTIES;
        }
        $format = new DocumentFormat()
            ->withBlankLinesBeforeStartMarker($blankLinesAbove)
            ->withLineBreaksBeforeProperties($propertiesGap[0])
            ->withSpacesBeforeProperties($propertiesGap[1])
            ->withLineBreaksBetweenProperties($betweenGap[0])
            ->withSpacesBetweenProperties($betweenGap[1])
            ->withLineBreaksBeforeRootNode($lineBreaksBeforeRootNode)
            ->withSpacesBeforeRootNode($spacesBeforeRootNode)
            ->withRootNodeCommentPlacement($rootNodeCommentPlacement)
            ->withBlankLinesBehindRootNode($blankLinesBehindRootNode)
            ->withBlankLinesBehindEndMarker($blankLinesBehindEndMarker)
        ;

        try {
            $document = new YamlDocument(
                $childNode,
                format: $format,
                directives: $directives,
                startMarkerLineComment: $commentAbove,
                hasStartMarker: $documentHeader !== '',
                startMarkerTrailingComment: $startMarkerTrailingComment,
                closingComment: $closingComment,
                hasEndMarker: $documentFooter !== '',
                endMarkerTrailingComment: $endMarkerTrailingComment,
                endMarkerClosingComment: $endMarkerClosingComment,
                parent: $parent,
                yaml: $yaml,
            );
        } catch (\InvalidArgumentException $exception) {
            throw new ParserException(
                $exception->getMessage(),
                $yaml->newFromSelf($yaml->start, \strlen($documentHeader)),
                previous: $exception,
            );
        }
        $setChildNodeParent($document);

        return $document;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws ParserException If the option is set but not a string.
     */
    private function readStringOption(array $options, string $name): string
    {
        // A document without that marker has an empty header or footer
        $value = $options[$name] ?? '';

        if (!\is_string($value)) {
            throw new ParserException(\sprintf(
                'Option "%s" of the YamlDocumentParser has to be a string, %s given.',
                $name,
                get_debug_type($value),
            ));
        }

        return $value;
    }
}
