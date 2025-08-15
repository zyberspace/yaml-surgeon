<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockCollection;
use YamlSurgeon\BlockParser\BlockCollectionInterface;
use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\YamlReference;

/**
 * @template-implements NodeParserInterface<YamlDocument>
 */
class YamlDocumentParser extends AbstractNodeParser implements NodeParserInterface
{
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
        // The YamlDocumentParser gets called manually on the root element. It should never be used for any child
        // elements.
        return false;
    }

    public function willReturn(): string
    {
        return YamlDocument::class;
    }

    /**
     * @throws ParserException If a parent is provided. While the interface allows a parent, a YamlDocument can never
     *                         have a parent.
     */
    public function parse(YamlReference $yaml, ?YamlNode $parent = null): YamlNode
    {
        if ($parent !== null) {
            throw new ParserException('YamlDocument can not have a parent but parser was given one.');
        }

        // Find possible document header
        [$documentHeader, $blocksWithoutDocumentHeader] = $this->parseDocumentHeader($yaml);

        // Everything below the document header is a child of the YAML document node and becomes its own node
        [$childNode, $setChildNodeParent] = $this->createLazyYamlNode($yaml->newFromSelf(
            start: $blocksWithoutDocumentHeader->start,
            length: $blocksWithoutDocumentHeader->length,
        ));

        $document = new YamlDocument($yaml, $documentHeader, $childNode);
        $setChildNodeParent($document);

        return $document;
    }

    /**
     * @return array{0: string, 1: BlockCollectionInterface}
     *
     * @throws ParserException If the document header is invalid
     */
    private function parseDocumentHeader(YamlReference $yaml): array
    {
        $blocks = $this->blockParser->parseBlocks($yaml);
        foreach ($blocks as $blockIndex => $block) {
            // Document header has to start at start of the line
            if ($block->indent !== 0) {
                continue;
            }

            $documentStartMarker = $block->read(4);
            if (
                str_starts_with($documentStartMarker, '---')
                && \in_array(substr($documentStartMarker, 3, 1), [
                    "\n",
                    "\r\n",
                    "\r",
                    ' ',
                ], true)
            ) {
                // Load the whole block after the initial check
                $documentStartMarker = $block->read();

                // Make sure the rest of the line only contains whitespaces or a comment
                if (\strlen($documentStartMarker) > 4) {
                    if (!preg_match('/^\s+#/', substr($documentStartMarker, 4))) {
                        throw new ParserException('Invalid YAML document marker');
                    }
                }

                // Document header found, split it from the rest of the document
                $documentHeaderBlocks = new BlockCollection();
                for ($i = 0; $i <= $blockIndex; $i++) {
                    $documentHeaderBlocks->add($blocks[$i]);
                }

                $blocksWithoutDocumentHeader = new BlockCollection();
                foreach ($blocks as $useIndex => $useBlock) {
                    // Skip document header
                    if ($useIndex <= $blockIndex) {
                        continue;
                    }

                    // Add block to new collection
                    $blocksWithoutDocumentHeader->add($useBlock);
                }

                return [
                    $documentHeaderBlocks->read(),
                    $blocksWithoutDocumentHeader,
                ];
            }
        }

        return [
            '',
            $blocks,
        ];
    }
}
