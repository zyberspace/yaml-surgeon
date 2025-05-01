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
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class BlockTest extends TestCase
{
    /**
     * Test different combinations to make sure the constructor parameters are actually taken into account.
     *
     * @return iterable<string, array{
     *     0: int,
     *     1: int,
     *     2: int
     * }>
     */
    public static function provideConstructorData(): iterable
    {
        yield 'zero start' => [0, 10, 2];

        yield 'zero length' => [1, 0, 2];

        yield 'zero indent' => [1, 10, 0];
    }

    #[DataProvider('provideConstructorData')]
    public function testConstructor(int $start, int $length, int $indent): void
    {
        $yaml = new YamlReference(yaml: new YamlDataHolder(''), start: $start, length: $length);
        $block = new Block($yaml, indent: $indent);

        // Test private properties
        $reflection = new \ReflectionClass($block);
        $this->assertSame($yaml, $reflection->getProperty('yaml')->getValue($block));

        // Test public properties
        $this->assertSame($start, $block->start);
        $this->assertSame($length, $block->length);
        $this->assertSame($indent, $block->indent);
        $this->assertFalse($block->locked);
    }

    public function testLengthCanBeModifiedWhenNotLocked(): void
    {
        $block = new Block(new YamlReference(yaml: new YamlDataHolder(''), start: 1, length: 10), indent: 2);
        $block->length = 20;

        $this->assertSame(1, $block->start);
        $this->assertSame(20, $block->length);
        $this->assertSame(2, $block->indent);
    }

    public function testIndentCanBeModifiedWhenNotLocked(): void
    {
        $block = new Block(new YamlReference(yaml: new YamlDataHolder(''), start: 1, length: 10), indent: 2);
        $block->indent = 4;

        $this->assertSame(1, $block->start);
        $this->assertSame(10, $block->length);
        $this->assertSame(4, $block->indent);
    }

    public function testLockPreventsModifications(): void
    {
        $block = new Block(new YamlReference(yaml: new YamlDataHolder(''), start: 1, length: 10), indent: 2);
        $block->lock();

        $this->assertTrue($block->locked);
        $this->expectException(BlockLockedException::class);
        $block->length = 20;
    }

    public function testLockedBlockCannotChangeIndent(): void
    {
        $block = new Block(new YamlReference(yaml: new YamlDataHolder(''), start: 1, length: 10), indent: 2);
        $block->lock();

        $this->expectException(BlockLockedException::class);
        $block->indent = 4;
    }
}
