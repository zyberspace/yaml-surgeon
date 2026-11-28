<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeParser;

use YamlSurgeon\BlockParser\BlockParserInterface;
use YamlSurgeon\Exception\NodeParserCollectionException;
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

    /**
     * @var array<string, list<NodeParserInterface<YamlNode<mixed>>>>
     */
    protected array $parsersByTag = [];

    protected bool $requiresSorting = false;

    public function addDefaultParsers(BlockParserInterface $blockParser): static
    {
        $this->addParser(new YamlDocumentCollectionParser()->setNodeParsers($this));
        $this->addParser(new YamlDocumentParser($blockParser)->setNodeParsers($this));
        $this->addParser(new YamlNullParser()->setNodeParsers($this));
        $this->addParser(new YamlBooleanParser()->setNodeParsers($this));
        $this->addParser(new YamlNumberParser()->setNodeParsers($this));
        $this->addParser(new YamlStringParser());
        $this->addParser(new YamlAliasParser()->setNodeParsers($this));
        $this->addParser(new YamlMappingKeyValuePairParser()->setNodeParsers($this));
        $this->addParser(new YamlMappingMergeKeyParser()->setNodeParsers($this));
        $this->addParser(new YamlSequenceItemParser()->setNodeParsers($this));
        $this->addParser(new YamlFlowSequenceParser()->setNodeParsers($this));
        $this->addParser(new YamlFlowSequenceItemParser()->setNodeParsers($this));
        $this->addParser(new YamlFlowMappingParser()->setNodeParsers($this));
        $this->addParser(new YamlFlowMappingKeyValuePairParser()->setNodeParsers($this));
        $this->addParser(new YamlFlowMappingMergeKeyParser()->setNodeParsers($this));

        // The block mapping and sequence parsers register after their flow counterparts, so they come first when a tag
        // picks the parser for its content
        $this->addParser(new YamlMappingParser($blockParser)->setNodeParsers($this));
        $this->addParser(new YamlSequenceParser($blockParser)->setNodeParsers($this));

        return $this;
    }

    /**
     * @template T of YamlNode<mixed>
     *
     * @param NodeParserInterface<T> $parser
     */
    public function addParser(NodeParserInterface $parser): static
    {
        $willReturn = $parser->willReturn();

        // A parser already registered for the same node class is replaced in the parser list below. It has to leave
        // the per-tag lists as well.
        $oldParser = $this->parsers[$willReturn] ?? null;
        if ($oldParser !== null) {
            foreach ($this->parsersByTag as $tag => $parsersForTag) {
                $this->parsersByTag[$tag] = array_values(array_filter(
                    $parsersForTag,
                    static fn (NodeParserInterface $registeredParser): bool => $registeredParser !== $oldParser,
                ));
            }
        }

        // The new parser goes in front of every tag list it claims
        foreach ($parser->getTags() as $tag) {
            $this->parsersByTag[$tag] ??= [];
            array_unshift($this->parsersByTag[$tag], $parser);
        }

        $this->parsers[$willReturn] = $parser;
        $this->requiresSorting = true;

        return $this;
    }

    /**
     * @return list<NodeParserInterface<YamlNode<mixed>>>
     */
    public function getParsersForTag(string $tag): array
    {
        return $this->parsersByTag[$tag] ?? [];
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
     * @return NodeParserInterface<T>
     */
    public function getParser(string $shouldReturn): NodeParserInterface
    {
        if (!$this->hasParser($shouldReturn)) {
            throw new NodeParserCollectionException(\sprintf('No parser registered for %s.', $shouldReturn));
        }

        return $this->parsers[$shouldReturn]; // @phpstan-ignore return.type (addParser() keys each parser by its class)
    }

    /**
     * @return \Traversable<NodeParserInterface<YamlNode<mixed>>>
     */
    public function getIterator(): \Traversable
    {
        $this->sort();

        return new \ArrayIterator($this->parsers);
    }

    protected function sort(): void
    {
        if (!$this->requiresSorting) {
            return;
        }

        uasort(
            $this->parsers,
            static fn (NodeParserInterface $a, NodeParserInterface $b) => $b->getPriority() <=> $a->getPriority(),
        );

        $this->requiresSorting = false;
    }
}
