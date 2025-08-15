<?php

declare(strict_types=1);

namespace YamlSurgeon;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\NodeParser\NodeParserCollection;

readonly class Parser
{
    private NodeParserCollection $nodeParsers;

    public function __construct(
        ?NodeParserCollection $nodeParsers = null,
    ) {
        $this->nodeParsers = $nodeParsers ?? new NodeParserCollection()->addDefaultParsers(new BlockParser());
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
        $document = $this->nodeParsers
            ->getParser(YamlDocument::class)
            ->parse(new YamlReference($yaml))
        ;

        if (!$document instanceof YamlDocument) {
            throw new \RuntimeException('YamlDocument parser did not return a YamlDocument');
        }

        return $document;
    }
}
