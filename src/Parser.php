<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\BlockParser\BlockCollection;
use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Exception\ReadException;
use YamlSurgeon\Exception\SeekException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlStructure;

readonly class Parser
{
    public function __construct(
        private BlockParser $blockParser = new BlockParser(),
    ) {
    }

    public function parseFile(string $filename): YamlDocument
    {
        return $this->doParse(new YamlDataHolder(filepath: $filename));
    }

    public function parse(string $yaml): YamlDocument
    {
        return $this->doParse(new YamlDataHolder(yamlString: $yaml));
    }

    protected function doParse(YamlDataHolder $yaml): YamlDocument
    {
        // Init YamlDocument as the most parent object
        $reflection = new \ReflectionClass(YamlDocument::class);

        /** @var YamlDocument $lazy */
        $lazy = $reflection->newLazyGhost($this->createYamlStructureInitializer($yaml));
        $reflection->getProperty('parent')->setRawValueWithoutLazyInitialization($lazy, null);
        $reflection->getProperty('yaml')->setRawValueWithoutLazyInitialization($lazy, new YamlReference($yaml));

        return $lazy;
    }

    /**
     * @return callable(YamlStructure<mixed>): void
     */
    protected function createYamlStructureInitializer(YamlDataHolder $yaml): callable
    {
        return function (YamlStructure $structure) use ($yaml): void {
            $blocks = $this->blockParser->parseBlocks($yaml);

            // If YamlDocument, skip document header
            if ($structure instanceof YamlDocument) {
                $blocks = $this->setDocumentHeader($yaml, $structure, $blocks);
            }

            $reflection = new \ReflectionClass($structure);
            $reflection->getProperty('data')->setRawValue($structure, yaml_parse((string) $structure->yaml));
        };
    }

    /**
     * @throws ParserException             If the document header is invalid
     * @throws ReadException|SeekException See {@see YamlDataHolder::seekAndRead()}
     */
    protected function setDocumentHeader(
        YamlDataHolder $yaml,
        YamlDocument $document,
        BlockCollection $blocks,
    ): BlockCollection {
        $reflection = new \ReflectionClass($document);

        $documentHeaderBlocks = null;
        foreach ($blocks as $blockIndex => $block) {
            // Document header has to start at start of the line
            if ($block->indention !== 0) {
                continue;
            }

            $documentStartMarker = $yaml->seekAndRead($block->start, $block->length);
            if (
                str_starts_with($documentStartMarker, '---')
                && \in_array(substr($documentStartMarker, 3, 1), [
                    "\n",
                    "\r\n",
                    "\r",
                    ' ',
                ], true)
            ) {
                // Make sure the rest of the line only contains whitespaces or a comment
                if (\strlen($documentStartMarker) > 4) {
                    if (!preg_match('/^\s+#/', substr($documentStartMarker, 4))) {
                        throw new ParserException('Invalid YAML document marker');
                    }
                }

                $documentHeaderBlocks = new BlockCollection();
                for ($i = 0; $i <= $blockIndex; $i++) {
                    $documentHeaderBlocks->add($blocks[$i]);
                }

                $newBlocks = new BlockCollection();
                foreach ($blocks as $useIndex => $useBlock) {
                    // Skip document header
                    if ($useIndex <= $blockIndex) {
                        continue;
                    }

                    // Add block to new collection
                    $newBlocks->add($useBlock);
                }

                $blocks = $newBlocks;

                break;
            }
        }

        if ($documentHeaderBlocks !== null) {
            $reflection->getProperty('documentHeader')->setRawValue($document, $yaml->seekAndRead(
                $documentHeaderBlocks->start,
                $documentHeaderBlocks->length
            ));
        }

        return $blocks;
    }
}
