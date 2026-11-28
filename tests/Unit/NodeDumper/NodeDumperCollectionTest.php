<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\NodeDumperCollectionException;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\AbstractFlowMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\AbstractMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlAliasDumper;
use YamlSurgeon\NodeDumper\YamlBooleanDumper;
use YamlSurgeon\NodeDumper\YamlDocumentCollectionDumper;
use YamlSurgeon\NodeDumper\YamlDocumentDumper;
use YamlSurgeon\NodeDumper\YamlFlowMappingDumper;
use YamlSurgeon\NodeDumper\YamlFlowMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\YamlFlowMappingMergeKeyDumper;
use YamlSurgeon\NodeDumper\YamlFlowSequenceDumper;
use YamlSurgeon\NodeDumper\YamlFlowSequenceItemDumper;
use YamlSurgeon\NodeDumper\YamlMappingDumper;
use YamlSurgeon\NodeDumper\YamlMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\YamlMappingMergeKeyDumper;
use YamlSurgeon\NodeDumper\YamlNullDumper;
use YamlSurgeon\NodeDumper\YamlNumberDumper;
use YamlSurgeon\NodeDumper\YamlSequenceDumper;
use YamlSurgeon\NodeDumper\YamlSequenceItemDumper;
use YamlSurgeon\NodeDumper\YamlStringDumper;

/**
 * @internal
 */
#[CoversClass(NodeDumperCollection::class)]
#[CoversClass(NodeDumperCollectionException::class)]
#[UsesClass(YamlAliasDumper::class)]
#[UsesClass(YamlBooleanDumper::class)]
#[UsesClass(YamlDocumentCollectionDumper::class)]
#[UsesClass(YamlDocumentDumper::class)]
#[UsesClass(YamlFlowMappingDumper::class)]
#[UsesClass(AbstractFlowMappingKeyValuePairDumper::class)]
#[UsesClass(YamlFlowMappingKeyValuePairDumper::class)]
#[UsesClass(YamlFlowMappingMergeKeyDumper::class)]
#[UsesClass(YamlFlowSequenceDumper::class)]
#[UsesClass(YamlFlowSequenceItemDumper::class)]
#[UsesClass(YamlMappingDumper::class)]
#[UsesClass(AbstractMappingKeyValuePairDumper::class)]
#[UsesClass(YamlMappingKeyValuePairDumper::class)]
#[UsesClass(YamlMappingMergeKeyDumper::class)]
#[UsesClass(YamlNullDumper::class)]
#[UsesClass(YamlNumberDumper::class)]
#[UsesClass(YamlSequenceDumper::class)]
#[UsesClass(YamlSequenceItemDumper::class)]
#[UsesClass(YamlStringDumper::class)]
final class NodeDumperCollectionTest extends TestCase
{
    public function testAddDefaultDumpers(): void
    {
        $collection = new NodeDumperCollection();

        $this->assertSame(
            $collection,
            $collection->addDefaultDumpers(),
            'addDefaultDumpers() should return the same instance.',
        );

        /** @var array<string, NodeDumperInterface<YamlNode<mixed>>> $dumpers */
        $dumpers = new \ReflectionProperty(NodeDumperCollection::class, 'dumpers')->getValue($collection);
        $this->assertCount(17, $dumpers, 'The dumper list should contain 17 dumpers after adding the default dumpers.');

        $this->assertInstanceOf(
            YamlAliasDumper::class,
            $collection->getDumper(YamlAlias::class),
            'The default dumpers should include the alias dumper.',
        );
        $this->assertInstanceOf(
            YamlBooleanDumper::class,
            $collection->getDumper(YamlBoolean::class),
            'The default dumpers should include the boolean dumper.',
        );
        $this->assertInstanceOf(
            YamlDocumentCollectionDumper::class,
            $collection->getDumper(YamlDocumentCollection::class),
            'The default dumpers should include the document collection dumper.',
        );
        $this->assertInstanceOf(
            YamlDocumentDumper::class,
            $collection->getDumper(YamlDocument::class),
            'The default dumpers should include the document dumper.',
        );
        $this->assertInstanceOf(
            YamlFlowMappingDumper::class,
            $collection->getDumper(YamlFlowMapping::class),
            'The default dumpers should include the flow mapping dumper.',
        );
        $this->assertInstanceOf(
            YamlFlowMappingKeyValuePairDumper::class,
            $collection->getDumper(YamlFlowMappingKeyValuePair::class),
            'The default dumpers should include the flow mapping key/value pair dumper.',
        );
        $this->assertInstanceOf(
            YamlFlowMappingMergeKeyDumper::class,
            $collection->getDumper(YamlFlowMappingMergeKey::class),
            'The default dumpers should include the flow mapping merge key dumper.',
        );
        $this->assertInstanceOf(
            YamlFlowSequenceDumper::class,
            $collection->getDumper(YamlFlowSequence::class),
            'The default dumpers should include the flow sequence dumper.',
        );
        $this->assertInstanceOf(
            YamlFlowSequenceItemDumper::class,
            $collection->getDumper(YamlFlowSequenceItem::class),
            'The default dumpers should include the flow sequence item dumper.',
        );
        $this->assertInstanceOf(
            YamlMappingDumper::class,
            $collection->getDumper(YamlMapping::class),
            'The default dumpers should include the mapping dumper.',
        );
        $this->assertInstanceOf(
            YamlMappingKeyValuePairDumper::class,
            $collection->getDumper(YamlMappingKeyValuePair::class),
            'The default dumpers should include the mapping key/value pair dumper.',
        );
        $this->assertInstanceOf(
            YamlMappingMergeKeyDumper::class,
            $collection->getDumper(YamlMappingMergeKey::class),
            'The default dumpers should include the merge key dumper.',
        );
        $this->assertInstanceOf(
            YamlNullDumper::class,
            $collection->getDumper(YamlNull::class),
            'The default dumpers should include the null dumper.',
        );
        $this->assertInstanceOf(
            YamlNumberDumper::class,
            $collection->getDumper(YamlNumber::class),
            'The default dumpers should include the number dumper.',
        );
        $this->assertInstanceOf(
            YamlSequenceDumper::class,
            $collection->getDumper(YamlSequence::class),
            'The default dumpers should include the sequence dumper.',
        );
        $this->assertInstanceOf(
            YamlSequenceItemDumper::class,
            $collection->getDumper(YamlSequenceItem::class),
            'The default dumpers should include the sequence item dumper.',
        );
        $this->assertInstanceOf(
            YamlStringDumper::class,
            $collection->getDumper(YamlString::class),
            'The default dumpers should include the string dumper.',
        );
    }

    public function testAddDumper(): void
    {
        $dumper = $this->createStub(NodeDumperInterface::class);
        $dumper->method('willDump')->willReturn(YamlString::class);

        $collection = new NodeDumperCollection();

        $this->assertSame($collection, $collection->addDumper($dumper), 'addDumper() should return the same instance.');
        $this->assertSame(
            $dumper,
            $collection->getDumper(YamlString::class),
            'The dumper should be registered for the node class it dumps.',
        );
    }

    public function testAddDumperReplacesAPreviouslyAddedDumperForTheSameNodeClass(): void
    {
        $dumper = $this->createStub(NodeDumperInterface::class);
        $dumper->method('willDump')->willReturn(YamlString::class);
        $replacement = $this->createStub(NodeDumperInterface::class);
        $replacement->method('willDump')->willReturn(YamlString::class);

        $collection = new NodeDumperCollection()
            ->addDumper($dumper)
            ->addDumper($replacement)
        ;

        $this->assertSame(
            $replacement,
            $collection->getDumper(YamlString::class),
            'The dumper added last should be the one kept for a node class.',
        );
    }

    public function testGetDumperThrowsError(): void
    {
        $collection = new NodeDumperCollection();

        $this->expectException(NodeDumperCollectionException::class);
        $this->expectExceptionMessageIs('No dumper registered for YamlSurgeon\Node\YamlString.');

        $collection->getDumper(YamlString::class);
    }
}
