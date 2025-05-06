<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\BlockParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\Block;
use YamlSurgeon\BlockParser\BlockCollection;
use YamlSurgeon\BlockParser\BlockCollectionException;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(BlockCollection::class)]
#[UsesClass(Block::class)]
#[UsesClass(YamlReference::class)]
final class BlockCollectionTest extends TestCase
{
    public function testAddAndRetrieveBlocks(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $this->assertSame(0, \count($collection));

        $collection->add($block1);
        $this->assertSame($block1, $collection[0]);
        $this->assertSame(1, \count($collection));

        $collection->add($block2);
        $this->assertSame($block1, $collection[0]);
        $this->assertSame($block2, $collection[1]);
        $this->assertSame(2, \count($collection));
    }

    public function testComputedProperties(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 5, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 15, length: 5), indent: 0);

        $collection->add($block1);
        $collection->add($block2);

        $this->assertSame($block2, $collection->last);
        $this->assertSame(5, $collection->start);
        $this->assertSame(15, $collection->length);
    }

    public function testEmptyCollectionThrowsExceptionOnLastProperty(): void
    {
        $collection = new BlockCollection();

        $this->expectException(BlockCollectionException::class);
        $this->expectExceptionMessage('No blocks in collection');
        $last = $collection->last;
    }

    public function testEmptyCollectionThrowsExceptionOnStartProperty(): void
    {
        $collection = new BlockCollection();

        $this->expectException(BlockCollectionException::class);
        $this->expectExceptionMessage('No blocks in collection');
        $start = $collection->start;
    }

    public function testEmptyCollectionThrowsExceptionOnLengthProperty(): void
    {
        $collection = new BlockCollection();

        $this->expectException(BlockCollectionException::class);
        $this->expectExceptionMessage('No blocks in collection');
        $length = $collection->length;
    }

    public function testAddIncreasesLastIndex(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $reflection = new \ReflectionClass($collection);
        $lastIndexProperty = $reflection->getProperty('lastIndex');

        $collection->add($block1);
        $this->assertSame(0, $lastIndexProperty->getValue($collection));

        $collection->add($block2);
        $this->assertSame(1, $lastIndexProperty->getValue($collection));
    }

    public function testReadReturnsContentOfAllBlocks(): void
    {
        // Mock some blocks (we could do this via a loop, but this way is more explicit)
        $block1 = $this->createMock(Block::class);
        $block1->expects($this->once())->method('read')->with(null)->willReturn("foo: bar\n");
        $block2 = $this->createMock(Block::class);
        $block2->expects($this->once())->method('read')->with(null)->willReturn("fuz: baz\n");
        $block3 = $this->createMock(Block::class);
        $block3->expects($this->once())->method('read')->with(null)->willReturn("deep:\n  dup: 1\n");
        $block4 = $this->createMock(Block::class);
        $block4->expects($this->once())->method('read')->with(null)->willReturn("nothing: 2\n");

        // Create collection
        $collection = new BlockCollection();
        $collection->add($block1);
        $collection->add($block2);
        $collection->add($block3);
        $collection->add($block4);

        // Assert :)
        $this->assertSame(
            <<<'YAML'
                foo: bar
                fuz: baz
                deep:
                  dup: 1
                nothing: 2

                YAML,
            $collection->read(),
        );
    }

    public function testReadReturnsContentUpToLimit(): void
    {
        // Mock some blocks (we could do this via a loop, but this way is more explicit)
        $block1 = $this->createMock(Block::class);
        $block1->expects($this->once())->method('read')->with(20)->willReturn("foo: bar\n");
        $block2 = $this->createMock(Block::class);
        $block2->expects($this->once())->method('read')->with(11)->willReturn("fuz: baz\n");
        $block3 = $this->createMock(Block::class);
        $block3->expects($this->once())->method('read')->with(2)->willReturn('de');
        $block4 = $this->createMock(Block::class);
        $block4->expects($this->never())->method('read');

        // Create collection
        $collection = new BlockCollection();
        $collection->add($block1);
        $collection->add($block2);
        $collection->add($block3);
        $collection->add($block4);

        // Assert with 20 as limit
        $content = $collection->read(20);
        $this->assertSame(20, \strlen($content), 'Read should return same number of bytes as the passed limit.');
        $this->assertSame(
            <<<'YAML'
                foo: bar
                fuz: baz
                de
                YAML,
            $content
        );
    }

    public function testOffsetExists(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $this->assertFalse(isset($collection[0]));

        $collection->add($block1);
        $collection->add($block2);

        $this->assertTrue(isset($collection[0]));
        $this->assertTrue(isset($collection[1]));
        $this->assertFalse(isset($collection[2]));
    }

    public function testArrayAccess(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $collection->add($block1);
        $collection->add($block2);

        $this->assertSame($block1, $collection[0]);
        $this->assertSame($block2, $collection[1]);
    }

    public function testInvalidOffsetThrowsException(): void
    {
        $collection = new BlockCollection();

        $this->expectException(BlockCollectionException::class);
        $this->expectExceptionMessage('Invalid offset');
        $block = $collection[0];
    }

    public function testSetIsNotSupported(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('offsetSet is not supported. Use add() instead.');
        $collection[0] = $block;
    }

    public function testUnsetIsNotSupported(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $collection->add(new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('offsetUnset is not supported. Added blocks cannot be removed.');
        unset($collection[0]);
    }

    public function testSeek(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $collection->add($block1);
        $collection->add($block2);

        $collection->seek(1);
        $this->assertSame($block2, $collection->current());

        $collection->seek(0);
        $this->assertSame($block1, $collection->current());

        $this->expectException(BlockCollectionException::class);
        $this->expectExceptionMessage('Invalid offset');
        $collection->seek(2);
    }

    public function testCurrentThrowsErrorOnInvalidPosition(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $collection->add($block1);
        $collection->add($block2);

        $collection->seek(0);
        $this->assertSame($collection->current(), $block1);

        $collection->next();
        $this->assertSame($collection->current(), $block2);

        $this->expectException(BlockCollectionException::class);
        $this->expectExceptionMessage('Invalid position');
        $collection->next();
        $collection->current();
    }

    public function testRewindSetsCurrentPositionToZero(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $block1 = new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0);
        $block2 = new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0);

        $collection->add($block1);
        $collection->add($block2);

        $collection->next();
        $this->assertSame($block2, $collection->current());

        $collection->rewind();
        $this->assertSame($block1, $collection->current());
    }

    public function testIteratingOverItems(): void
    {
        $yaml = $this->createMock(YamlDataHolder::class);

        $collection = new BlockCollection();
        $blocks = [
            new Block(new YamlReference(yaml: $yaml, start: 0, length: 10), indent: 0),
            new Block(new YamlReference(yaml: $yaml, start: 10, length: 5), indent: 0),
        ];

        foreach ($blocks as $block) {
            $collection->add($block);
        }

        // Add must not increase the internal pointer
        $this->assertSame($collection->current(), $blocks[0]);

        // Test iteration
        $index = 0;
        foreach ($collection as $key => $block) {
            $this->assertSame($index, $key);
            $this->assertSame($blocks[$index], $block);
            $index++;
        }
    }
}
