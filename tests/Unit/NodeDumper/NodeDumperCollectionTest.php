<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\NodeDumperCollectionException;
use YamlSurgeon\Node\YamlDocumentCollection;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlDocumentCollectionDumper;

/**
 * @internal
 */
#[CoversClass(NodeDumperCollection::class)]
#[CoversClass(NodeDumperCollectionException::class)]
#[UsesClass(YamlDocumentCollectionDumper::class)]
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
