<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParser;
use YamlSurgeon\Node\YamlNode;

/**
 * @template-implements \IteratorAggregate<NodeParserInterface>
 */
class NodeParserCollection implements \IteratorAggregate
{
    /**
     * @var array<class-string<YamlNode<mixed>>, NodeParserInterface<YamlNode<mixed>>>
     */
    protected array $parsers = [];

    public function addDefaultParsers(): static
    {
        $this->addParser(new YamlDocumentParser(new BlockParser())->setNodeParsers($this));
        $this->addParser(new YamlNumberParser());
        $this->addParser(new YamlStringParser());

        return $this;
    }

    /**
     * @template T of YamlNode<mixed>
     *
     * @param NodeParserInterface<T> $parser
     */
    public function addParser(NodeParserInterface $parser): static
    {
        $this->parsers[$parser->willReturn()] = $parser;

        return $this;
    }

    /**
     * @template T of YamlNode<mixed>
     *
     * @param class-string<T> $shouldReturn
     */
    public function hasParser(string $shouldReturn): bool
    {
        return isset($this->parsers[$shouldReturn]);
    }

    /**
     * @template T of YamlNode<mixed>
     *
     * @param class-string<T> $shouldReturn
     *
     * @return NodeParserInterface<YamlNode<mixed>>
     */
    public function getParser(string $shouldReturn): NodeParserInterface
    {
        if (!$this->hasParser($shouldReturn)) {
            throw new \RuntimeException(\sprintf('No parser for %s registered', $shouldReturn));
        }

        return $this->parsers[$shouldReturn];
    }

    /**
     * @return \Traversable<NodeParserInterface<YamlNode<mixed>>>
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->parsers);
    }
}
