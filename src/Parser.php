<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\NodeParser\NodeParserCollection;

readonly class Parser
{
    private NodeParserCollection $nodeParsers;

    public function __construct(
        ?NodeParserCollection $nodeParsers = null,
    ) {
        $this->nodeParsers = $nodeParsers ?? new NodeParserCollection()->addDefaultParsers(new BlockParser());
    }

    public function parseFile(string $filename): YamlDocumentCollection
    {
        return $this->doParse(new YamlDataHolder(filepath: $filename));
    }

    public function parseString(string $yaml): YamlDocumentCollection
    {
        return $this->doParse(new YamlDataHolder(yamlString: $yaml));
    }

    protected function doParse(YamlDataHolder $yaml): YamlDocumentCollection
    {
        // Init YamlDocumentCollection as the most parent object. A YAML file can hold multiple documents, so the
        // collection is the root even when the file only contains a single one.
        $documents = $this->nodeParsers
            ->getParser(YamlDocumentCollection::class)
            ->parse(new YamlReference($yaml))
        ;

        if (!$documents instanceof YamlDocumentCollection) {
            throw new \RuntimeException('YamlDocumentCollection parser did not return a YamlDocumentCollection');
        }

        return $documents;
    }
}
