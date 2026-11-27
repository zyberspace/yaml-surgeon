<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\BlockParser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\BlockParser\Block;
use YamlSurgeon\BlockParser\BlockLockedException;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(Block::class)]
#[UsesClass(YamlReference::class)]
final class BlockTest extends TestCase
{
    #[DataProvider('provideConstructorCases')]
    public function testConstructor(int $start, int $length, int $indent): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $reference = new YamlReference(yaml: $yaml, start: $start, length: $length);
        $block = new Block($reference, indent: $indent);

        // Test private properties
        $reflection = new \ReflectionClass($block);
        $this->assertSame($reference, $reflection->getProperty('yaml')->getValue($block));

        // Test public properties
        $this->assertSame($start, $block->start);
        $this->assertSame($length, $block->length);
        $this->assertSame($indent, $block->indent);
        $this->assertFalse($block->locked);
    }

    /**
     * Test different combinations to make sure the constructor parameters are actually taken into account.
     *
     * @return iterable<string, array{
     *     0: int,
     *     1: int,
     *     2: int
     * }>
     */
    public static function provideConstructorCases(): iterable
    {
        yield 'zero start' => [
            0,
            10,
            2,
        ];

        yield 'zero length' => [
            1,
            0,
            2,
        ];

        yield 'zero indent' => [
            1,
            10,
            0,
        ];
    }

    public function testConstructorRequiresYamlReferenceLengthToBeSet(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $this->expectException(\InvalidArgumentException::class);
        new Block(new YamlReference(yaml: $yaml, start: 1), indent: 2);
    }

    public function testPossibleAnchorsDefaultToNone(): void
    {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionObject($yaml)->getProperty('length')->setRawValue($yaml, 8);

        $block = new Block($yaml, 0);

        $this->assertSame([], $block->possibleAnchors, 'A block carries no anchor candidates until one is found.');
    }

    public function testLengthCanBeModifiedWhenNotLocked(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $block = new Block(new YamlReference(yaml: $yaml, start: 1, length: 10), indent: 2);
        $block->length = 20;

        $this->assertSame(1, $block->start);
        $this->assertSame(20, $block->length);
        $this->assertSame(2, $block->indent);
    }

    public function testIndentCanBeModifiedWhenNotLocked(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $block = new Block(new YamlReference(yaml: $yaml, start: 1, length: 10), indent: 2);
        $block->indent = 4;

        $this->assertSame(1, $block->start);
        $this->assertSame(10, $block->length);
        $this->assertSame(4, $block->indent);
    }

    public function testLockPreventsModifications(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $block = new Block(new YamlReference(yaml: $yaml, start: 1, length: 10), indent: 2);
        $block->lock();

        $this->assertTrue($block->locked);
        $this->expectException(BlockLockedException::class);
        $block->length = 20;
    }

    public function testLockedBlockCannotChangeIndent(): void
    {
        $yaml = $this->createStub(YamlDataHolder::class);

        $block = new Block(new YamlReference(yaml: $yaml, start: 1, length: 10), indent: 2);
        $block->lock();

        $this->expectException(BlockLockedException::class);
        $block->indent = 4;
    }

    public function testReadWithSetYamlReferenceLength(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $reflection = new \ReflectionClass($yaml);
        $reflection->getProperty('start')->setValue($yaml, 5);
        $reflection->getProperty('length')->setValue($yaml, 9);
        $yaml->expects($this->once())->method('read')->with(9)->willReturn("foo: bar\n");

        $block = new Block($yaml, indent: 0);
        $this->assertSame("foo: bar\n", $block->read());
    }

    public function testReadUsesPassedLimit(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $reflection = new \ReflectionClass($yaml);
        $reflection->getProperty('start')->setValue($yaml, 5);
        $reflection->getProperty('length')->setValue($yaml, 18);
        $yaml->expects($this->once())->method('read')->with(11)->willReturn("foo: bar\nfu");

        $block = new Block($yaml, indent: 0);
        $this->assertSame("foo: bar\nfu", $block->read(11));
    }

    public function testReadDoesntReadMoreThanLength(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $reflection = new \ReflectionClass($yaml);
        $reflection->getProperty('start')->setValue($yaml, 5);
        $reflection->getProperty('length')->setValue($yaml, 9);
        $yaml->expects($this->once())->method('read')->with(9)->willReturn("foo: bar\n");

        $block = new Block($yaml, indent: 0);
        $this->assertSame("foo: bar\n", $block->read(18));
    }
}
