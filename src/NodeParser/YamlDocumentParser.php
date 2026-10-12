<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\DocumentFormat;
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

        // Content behind "--- " starts the body on the marker's line, as many columns in as the header holds of it
        $lastLineBreak = strrpos($documentHeader, "\n");
        $firstLineColumn = \strlen($documentHeader) - ($lastLineBreak === false ? 0 : $lastLineBreak + 1);

        // Everything between the header and the footer is the body of the document
        $body = $yaml->newFromSelf(
            start: $yaml->start + \strlen($documentHeader),
            length: $yaml->length - \strlen($documentHeader) - \strlen($documentFooter),
        );
        $childOptions = [];
        $whitespaceAfterHeader = '';

        // A comment behind a bare "---" ends the marker's line. A block collection or an empty root node takes it as
        // its trailing comment, the way it takes one behind a key. Any other root node can have a trailing comment of
        // its own, so the header keeps it.
        $markerLineStart = strrpos(rtrim($documentHeader, "\r\n"), "\n");
        $markerLineStart = $markerLineStart === false ? 0 : $markerLineStart + 1;
        if (preg_match('/^--- +#/', substr($documentHeader, $markerLineStart)) === 1) {
            $behindMarkerStart = $yaml->start + $markerLineStart + 3;
            [$behindComment, $comment] = $this->stripCommentBehindSeparator(
                $yaml->newFromSelf($behindMarkerStart, null),
                3,
            );
            $lineBreak = $behindComment->firstLine ?? '';
            $rootStart = $behindComment->start + \strlen($lineBreak);
            $root = $yaml->newFromSelf($rootStart, $body->start + $body->length - $rootStart);
            [$rootContent] = $this->stripLineComments($root);

            if (
                \in_array(
                    $this->findParserForYaml($root, false, true)->willReturn(),
                    [YamlMapping::class, YamlSequence::class],
                    true,
                )
                || trim($rootContent->firstLine ?? '') === ''
            ) {
                $documentHeader = substr($documentHeader, 0, $markerLineStart + 3);
                $body = $root;
                $firstLineColumn = 0;
                $childOptions[self::OPTION_TRAILING_COMMENT] = $comment;
                $whitespaceAfterHeader = $lineBreak;
            }
        }

        $childOptions += [
            self::OPTION_CAN_CONTAIN_TAG => true,
            // Like a key or a sequence indicator, the marker takes an anchor behind it on its own line
            self::OPTION_CAN_CONTAIN_ANCHOR => $firstLineColumn > 0,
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

        // A block collection reads the blank and comment lines behind its last entry itself. Behind any other root
        // node they belong to the document. They join no block, because no block follows them.
        $format = new DocumentFormat();
        $closingComment = null;
        if (!$isBlockCollection) {
            // The root node sits in column -1 (YAML 1.2.2 section 9.1.3), so the body of a block scalar may start in
            // column 0, as in example 9.5. A comment line in that column is then body text.
            [$content] = $this->stripLineComments($childNode->yaml ?? $body);
            $blocks = \in_array(substr(trim($content->firstLine ?? ''), 0, 1), ['|', '>'], true)
                ? $this->blockParser->parseBlocks($content, -1)
                : $this->blockParser->parseBlocks($body, $firstLineColumn);
            $contentEnd = \count($blocks) === 0 ? $body->start : $blocks->last->start + $blocks->last->length;

            $closingYaml = $body->newFromSelf($contentEnd, $body->start + $body->length - $contentEnd);
            [, $closingComment] = $this->stripLineComments($closingYaml);
            $format = new DocumentFormat()->withBlankLinesBehindRootNode($this->readBlankLinesInFront($closingYaml));

            [$childNode, $setChildNodeParent] = $this->createLazyYamlNode(
                $body->newFromSelf($body->start, $contentEnd - $body->start),
                parserOptions: $childOptions,
            );
        }

        // Read the whitespace in front of the root node, its properties or its comment lines. In front of a block
        // collection without properties, the blank lines and the comment lines belong to its first entry.
        $nodeYaml = $childNode->yaml ?? $body;
        [$nodeContent, $ownLineComment] = $this->stripLineComments($nodeYaml);
        [, , , $propertiesComment] = $this->stripNodeProperties($body, $firstLineColumn > 0, true);
        $isEmpty = trim($nodeContent->firstLine ?? '') === '';
        $isFirstEntryInFront = $isBlockCollection && $nodeYaml->start === $body->start;
        if ($isEmpty) {
            $whitespaceAfterHeader = '';
        } elseif ($firstLineColumn === 0) {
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
                    $whitespaceAfterHeader .= $blankLines.substr($line, 0, $indentation);
                }

                break;
            }
        }

        // Read the whitespace in front of a root node that starts its own line below its properties or comment lines
        $propertiesYaml = $body->newFromSelf($body->start, $nodeYaml->start - $body->start);
        $isBelowProperties = str_contains($propertiesYaml->read(), "\n");
        $isBelowComment = !$isBlockCollection && $ownLineComment !== null;
        $whitespaceBeforeRootNode = '';
        if (!$isEmpty && ($isBelowProperties || $isBelowComment)) {
            $rootLine = $nodeContent->firstLine ?? '';
            $whitespaceBeforeRootNode = substr($rootLine, 0, strspn($rootLine, ' '));
            if (!$isBlockCollection && !$isBelowComment) {
                $whitespaceBeforeRootNode = $nodeYaml->newFromSelf(
                    $nodeYaml->start,
                    $nodeContent->start - $nodeYaml->start,
                )->read().$whitespaceBeforeRootNode;
            }
        }

        $format = new DocumentFormat()
            ->withWhitespaceAfterHeader($whitespaceAfterHeader)
            ->withWhitespaceBeforeRootNode($whitespaceBeforeRootNode)
            ->withIsRootNodeCommentInFrontOfProperties($propertiesComment !== null)
            ->withIsRootNodeTrailingCommentBehindMarker(isset($childOptions[self::OPTION_TRAILING_COMMENT]))
            ->withBlankLinesBehindRootNode($format->blankLinesBehindRootNode)
        ;

        $document = new YamlDocument(
            $childNode,
            format: $format,
            documentHeader: $documentHeader,
            documentFooter: $documentFooter,
            closingComment: $closingComment,
            parent: $parent,
            yaml: $yaml,
        );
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
