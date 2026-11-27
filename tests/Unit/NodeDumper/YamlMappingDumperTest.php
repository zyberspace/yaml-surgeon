<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlMappingDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingDumper::class)]
#[UsesClass(DumpOptions::class)]
final class YamlMappingDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlMapping::class, new YamlMappingDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedMappingFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->exactly(2))->method('lines')->willReturn(["a: 1\n", "b: 2\n"]);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, $yaml);
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  a: 1\n", "  b: 2\n"],
            iterator_to_array(
                new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, new DumpOptions(), 2),
                false,
            ),
            'An unchanged mapping should be copied from its source, moved to its indentation.',
        );
    }

    /**
     * @param list<string> $firstChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpRegeneratesTheMappingCases')]
    public function testDumpRegeneratesTheMapping(int $column, array $firstChunks, array $expectedChunks): void
    {
        $options = new DumpOptions();

        $first = $this->createStub(YamlMappingKeyValuePair::class);
        $second = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, [$first, $second]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, $options, 4, $column, $firstChunks],
                [$second, $options, 4, 0, ["    b: 2\n"]],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))
            ->method('getDumper')
            ->with($first::class)
            ->willReturn($pairDumper)
        ;

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, $options, 4, $column),
                false,
            ),
            'A mapping without a source should write its pairs one below the other.',
        );
    }

    /**
     * @return iterable<string, array{column: int, firstChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpRegeneratesTheMappingCases(): iterable
    {
        yield 'pair ending in a line break' => [
            'column' => 0,
            'firstChunks' => ["    a: 1\n"],
            'expectedChunks' => ["    a: 1\n", "    b: 2\n"],
        ];

        yield 'pair without a line break' => [
            'column' => 0,
            'firstChunks' => ['    a: 1'],
            'expectedChunks' => ['    a: 1', "\n", "    b: 2\n"],
        ];

        yield 'pair followed by an empty chunk' => [
            'column' => 0,
            'firstChunks' => ['    a:', ''],
            'expectedChunks' => ['    a:', '', "\n", "    b: 2\n"],
        ];

        yield 'first pair behind an indicator' => [
            'column' => 4,
            'firstChunks' => ["a: 1\n"],
            'expectedChunks' => ["a: 1\n", "    b: 2\n"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAnEmptyMappingInFlowStyleCases')]
    public function testDumpWritesAnEmptyMappingInFlowStyle(int $column, array $expectedChunks): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, new DumpOptions(), 2, $column),
                false,
            ),
            'A block mapping without a pair has no spelling, so it should be written as "{}".',
        );
    }

    /**
     * @return iterable<string, array{column: int, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAnEmptyMappingInFlowStyleCases(): iterable
    {
        yield 'at the start of a line' => [
            'column' => 0,
            'expectedChunks' => ['  {}'],
        ];

        yield 'behind an indicator' => [
            'column' => 2,
            'expectedChunks' => ['{}'],
        ];
    }

    public function testDumpRegeneratesAChangedMapping(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $pair = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, $yaml);
        $reflection->getProperty('wasChanged')->setValue($mapping, true);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, new DumpOptions(), 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, new DumpOptions()),
                false,
            ),
            'A changed mapping should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedMappingWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $pair = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, $yaml);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, new DumpOptions(forceRecreate: true), 0, 0)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, new DumpOptions(forceRecreate: true)),
                false,
            ),
            'A forced dump should regenerate the mapping and pass the flag on to its pairs.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($mapping, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlMappingDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlMappingDumper()->dump($mapping, new DumpOptions()), false);
    }
}
