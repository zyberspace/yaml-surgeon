<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeParser\NodeParserCollection;
use YamlSurgeon\NodeParser\NodeParserInterface;
use YamlSurgeon\NodeParser\YamlDocumentParser;
use YamlSurgeon\NodeParser\YamlNumberParser;
use YamlSurgeon\NodeParser\YamlStringParser;

/**
 * @internal
 */
#[CoversClass(NodeParserCollection::class)]
#[UsesClass(YamlDocumentParser::class)]
#[UsesClass(YamlNumberParser::class)]
#[UsesClass(YamlStringParser::class)]
final class NodeParserCollectionTest extends TestCase
{
    public function testAddDefaultParsersAddsAtLeastOneParser(): void
    {
        $collection = new NodeParserCollection();
        $reflection = new \ReflectionClass(NodeParserCollection::class);

        $this->assertEmpty(
            $reflection->getProperty('parsers')->getValue($collection),
            'Parser list should be empty by default',
        );

        $sameInstance = $collection->addDefaultParsers();

        $this->assertSame($collection, $sameInstance, 'addDefaultParsers() should return the same instance');

        $this->assertNotEmpty(
            $reflection->getProperty('parsers')->getValue($collection),
            'Parser list should not be empty after adding default parsers',
        );

        // Check actual parser count for infection test
        $this->assertCount(3, $collection, 'Parser list should contain 3 parsers after adding default parsers');
    }

    public function testAddParser(): void
    {
        $parser = $this->createMock(NodeParserInterface::class);

        $collection = new NodeParserCollection();
        $reflection = new \ReflectionClass(NodeParserCollection::class);

        $this->assertEmpty(
            $reflection->getProperty('parsers')->getValue($collection),
            'Parser list should be empty by default',
        );

        $sameInstance = $collection->addParser($parser);
        $this->assertSame($collection, $sameInstance, 'addParser() should return the same instance');

        /** @var array<class-string<YamlNode<mixed>>, NodeParserInterface<YamlNode<mixed>>> $parsers */
        $parsers = $reflection->getProperty('parsers')->getValue($collection);
        $this->assertCount(1, $parsers, 'Parser list should contain one parser after adding a parser');

        $this->assertSame($parser, array_values($parsers)[0]);
    }

    public function testHasParser(): void
    {
        $parser = $this->createMock(NodeParserInterface::class);

        $collection = new NodeParserCollection();

        $this->assertFalse($collection->hasParser($parser->willReturn()));

        $collection->addParser($parser);

        $this->assertTrue($collection->hasParser($parser->willReturn()));

        // @phpstan-ignore argument.type
        $this->assertFalse($collection->hasParser('Not\Existing\Parser'));
    }

    public function testGetParser(): void
    {
        $parser = $this->createMock(NodeParserInterface::class);

        $collection = new NodeParserCollection();
        $collection->addParser($parser);

        $this->assertSame($parser, $collection->getParser($parser->willReturn()));
    }

    public function testGetParserThrowsError(): void
    {
        $collection = new NodeParserCollection();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No parser for Not\Existing\Parser registered');

        // @phpstan-ignore argument.type
        $collection->getParser('Not\Existing\Parser');
    }

    public function testCollectionIsIterable(): void
    {
        $parser1 = $this->createMock(NodeParserInterface::class);
        $parser1->expects($this->once())->method('willReturn')->willReturn('Parser1');
        $parser2 = $this->createMock(NodeParserInterface::class);
        $parser2->expects($this->once())->method('willReturn')->willReturn('Parser2');
        $parser3 = $this->createMock(NodeParserInterface::class);
        $parser3->expects($this->once())->method('willReturn')->willReturn('Parser3');

        $collection = new NodeParserCollection()
            ->addParser($parser1)
            ->addParser($parser2)
            ->addParser($parser3)
        ;

        // @phpstan-ignore method.alreadyNarrowedType
        $this->assertIsIterable($collection);
        $this->assertCount(3, $collection);
        $this->assertContains($parser1, $collection);
        $this->assertContains($parser2, $collection);
        $this->assertContains($parser3, $collection);
    }
}
