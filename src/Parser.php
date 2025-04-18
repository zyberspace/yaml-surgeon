<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\BlockParser\BlockCollection;
use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Exception\ReadException;
use YamlSurgeon\Exception\SeekException;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlString;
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
        return $this->createLazyYamlStructure(YamlDocument::class, $yaml);
    }

    /**
     * @template TType of YamlStructure<mixed>
     * @template TParent of YamlStructure<mixed>
     *
     * @param class-string<TType> $nodeClass
     * @param null|TParent        $parent
     *
     * @return TType
     */
    protected function createLazyYamlStructure(
        string $nodeClass,
        YamlDataHolder $yaml,
        ?YamlStructure $parent = null,
        int $start = 0,
        ?int $length = null,
    ): YamlStructure {
        $reflection = new \ReflectionClass($nodeClass);

        /** @var TType $lazy */
        $lazy = $reflection->newLazyGhost($this->initializeYamlStructure(...));
        $reflection->getProperty('parent')->setRawValueWithoutLazyInitialization($lazy, $parent);
        $reflection->getProperty('yaml')->setRawValueWithoutLazyInitialization(
            $lazy,
            new YamlReference($yaml, $start, $length),
        );

        return $lazy;
    }

    /**
     * @param YamlStructure<mixed> $structure Any of the available YamlStructure types.
     */
    protected function initializeYamlStructure(YamlStructure $structure): void
    {
        // Get private values of YamlReference so we can parse the yaml data. The values are private because the
        // user should use the provided API to access the data instead.
        $yamlReferenceReflection = new \ReflectionClass($structure->yaml);

        /** @var YamlDataHolder $yaml */
        $yaml = $yamlReferenceReflection->getProperty('yaml')->getValue($structure->yaml);

        /** @var int $start */
        $start = $yamlReferenceReflection->getProperty('start')->getValue($structure->yaml);

        /** @var null|int $length */
        $length = $yamlReferenceReflection->getProperty('length')->getValue($structure->yaml);

        // Build blocks
        $blocks = $this->blockParser->parseBlocks($yaml, $start, $length);

        // Start parsing the yaml data
        $reflection = new \ReflectionClass($structure);

        // Special behaviour for YamlDocument. Parse possible document header and set the actual content as lazy
        // children.
        if ($structure instanceof YamlDocument) {
            $blocks = $this->setDocumentHeader($yaml, $structure, $blocks);

            // YamlDocuments have their content as children
            $nodeClass = $this->detectNodeType($blocks);
            $reflection->getProperty('data')->setRawValue($structure, $this->createLazyYamlStructure(
                nodeClass: $nodeClass,
                yaml: $yaml,
                parent: $structure,
                start: $blocks->start,
                length: $blocks->length,
            ));

            return;
        }

        $reflection->getProperty('data')->setRawValue($structure, yaml_parse((string) $structure->yaml));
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

    /**
     * @return class-string<YamlString>
     */
    protected function detectNodeType(BlockCollection $blockCollection): string
    {
        // TODO
        return YamlString::class;
    }
}
