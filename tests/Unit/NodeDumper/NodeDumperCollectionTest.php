<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\NodeDumperCollectionException;
use YamlSurgeon\Node\YamlBoolean;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlBooleanDumper;
use YamlSurgeon\NodeDumper\YamlDocumentCollectionDumper;
use YamlSurgeon\NodeDumper\YamlDocumentDumper;
use YamlSurgeon\NodeDumper\YamlNullDumper;
use YamlSurgeon\NodeDumper\YamlNumberDumper;
use YamlSurgeon\NodeDumper\YamlStringDumper;

/**
 * @internal
 */
#[CoversClass(NodeDumperCollection::class)]
#[CoversClass(NodeDumperCollectionException::class)]
#[UsesClass(YamlBooleanDumper::class)]
#[UsesClass(YamlDocumentCollectionDumper::class)]
#[UsesClass(YamlDocumentDumper::class)]
#[UsesClass(YamlNullDumper::class)]
#[UsesClass(YamlNumberDumper::class)]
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
            YamlNullDumper::class,
            $collection->getDumper(YamlNull::class),
            'The default dumpers should include the null dumper.',
        );
        $this->assertInstanceOf(
            YamlBooleanDumper::class,
            $collection->getDumper(YamlBoolean::class),
            'The default dumpers should include the boolean dumper.',
        );
        $this->assertInstanceOf(
            YamlNumberDumper::class,
            $collection->getDumper(YamlNumber::class),
            'The default dumpers should include the number dumper.',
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
        $this->expectExceptionMessage('No dumper registered for YamlSurgeon\Node\YamlString.');

        $collection->getDumper(YamlString::class);
    }
}
