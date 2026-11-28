<?php

declare(strict_types=1);

namespace YamlSurgeon\NodeDumper;

use YamlSurgeon\Exception\NodeDumperCollectionException;
use YamlSurgeon\Node\YamlNode;

class NodeDumperCollection
{
    /**
     * @var array<class-string<YamlNode<mixed>>, NodeDumperInterface<*>>
     */
    protected array $dumpers = [];

    public function addDefaultDumpers(): static
    {
        $this->addDumper(new YamlAliasDumper());
        $this->addDumper(new YamlBooleanDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlDocumentCollectionDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlDocumentDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlFlowMappingDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlFlowMappingMergeKeyDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlFlowSequenceDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlFlowSequenceItemDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlMappingDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlMappingKeyValuePairDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlMappingMergeKeyDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlNullDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlNumberDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlSequenceDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlSequenceItemDumper()->setNodeDumpers($this));
        $this->addDumper(new YamlStringDumper());

        return $this;
    }

    /**
     * @template T of YamlNode<mixed>
     *
     * @param NodeDumperInterface<T> $dumper
     */
    public function addDumper(NodeDumperInterface $dumper): static
    {
        $this->dumpers[$dumper->willDump()] = $dumper;

        return $this;
    }

    /**
     * @template T of YamlNode<mixed>
     *
     * @param class-string<T> $nodeClass
     *
     * @return NodeDumperInterface<T>
     */
    public function getDumper(string $nodeClass): NodeDumperInterface
    {
        if (!isset($this->dumpers[$nodeClass])) {
            throw new NodeDumperCollectionException(\sprintf('No dumper registered for %s.', $nodeClass));
        }

        return $this->dumpers[$nodeClass]; // @phpstan-ignore return.type (addDumper() keys each dumper by its class)
    }
}
