<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\YamlAliasDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlAliasDumper::class)]
#[UsesClass(DumpOptions::class)]
final class YamlAliasDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlAlias::class, new YamlAliasDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedAliasFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["*base # c\n"]);

        $node = $this->createStub(YamlAlias::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  *base # c\n"],
            iterator_to_array(new YamlAliasDumper()->dump($node, new DumpOptions(), 2), false),
            'An unchanged alias should be copied from its source, moved to its indentation.',
        );
    }

    public function testDumpCopiesFromTheStartOfALineByDefault(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["  *base\n"]);

        $node = $this->createStub(YamlAlias::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($node, $yaml);
        new \ReflectionProperty(YamlNode::class, 'originalParent')->setValue($node, null);

        $this->assertSame(
            ["  *base\n"],
            iterator_to_array(new YamlAliasDumper()->dump($node, new DumpOptions()), false),
            'Without a position, an unchanged alias should be copied as it sits at the start of a line.',
        );
    }

    #[DataProvider('provideDumpRegeneratesTheAliasFromItsNameCases')]
    public function testDumpRegeneratesTheAliasFromItsName(bool $forceRecreate, bool $wasChanged): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $node = $this->createMock(YamlAlias::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, $yaml);
        $reflection->getProperty('wasChanged')->setValue($node, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($node, null);
        $reflection->getProperty('trailingComment')->setRawValue($node, null);
        $reflection->getProperty('name')->setRawValue($node, 'base');
        $node->expects($this->never())->method(PropertyHook::get('data'));

        $this->assertSame(
            ['*base'],
            iterator_to_array(
                new YamlAliasDumper()->dump($node, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A changed alias, or any alias in a forced dump, should be written from its name without a lookup.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool}>
     */
    public static function provideDumpRegeneratesTheAliasFromItsNameCases(): iterable
    {
        yield 'changed' => [
            'forceRecreate' => false,
            'wasChanged' => true,
        ];

        yield 'forced' => [
            'forceRecreate' => true,
            'wasChanged' => false,
        ];
    }

    public function testDumpLeavesTheCommentsToTheNodeAroundIt(): void
    {
        $node = $this->createStub(YamlAlias::class);
        $reflection = new \ReflectionObject($node);
        $reflection->getProperty('yaml')->setValue($node, null);
        $reflection->getProperty('lineComment')->setRawValue($node, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($node, $this->createStub(TrailingComment::class));
        $reflection->getProperty('name')->setRawValue($node, 'base');

        $this->assertSame(
            ['*base'],
            iterator_to_array(new YamlAliasDumper()->dump($node, new DumpOptions()), false),
            'An alias should be written without its comments, because the pair, the item or the document around it '
                .'writes them.',
        );
    }
}
