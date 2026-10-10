<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\Comment;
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
                new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false, LineBreak::LF, 2),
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
    public function testDumpRegeneratesTheMapping(bool $isMidLine, array $firstChunks, array $expectedChunks): void
    {
        $first = $this->createStub(YamlMappingKeyValuePair::class);
        $second = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, [$first, $second]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 4, $isMidLine, $firstChunks],
                [$second, false, LineBreak::CRLF, 4, false, ["    b: 2\r\n"]],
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
                    ->dump($mapping, false, LineBreak::CRLF, 4, $isMidLine),
                false,
            ),
            'A mapping without a source should write its pairs one below the other.',
        );
    }

    /**
     * @return iterable<string, array{isMidLine: bool, firstChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpRegeneratesTheMappingCases(): iterable
    {
        yield 'pair ending in a line break' => [
            'isMidLine' => false,
            'firstChunks' => ["    a: 1\r\n"],
            'expectedChunks' => ["    a: 1\r\n", "    b: 2\r\n"],
        ];

        yield 'pair without a line break' => [
            'isMidLine' => false,
            'firstChunks' => ['    a: 1'],
            'expectedChunks' => ['    a: 1', "\r\n", "    b: 2\r\n"],
        ];

        yield 'pair followed by an empty chunk' => [
            'isMidLine' => false,
            'firstChunks' => ['    a:', ''],
            'expectedChunks' => ['    a:', '', "\r\n", "    b: 2\r\n"],
        ];

        yield 'first pair behind an indicator' => [
            'isMidLine' => true,
            'firstChunks' => ["a: 1\r\n"],
            'expectedChunks' => ["a: 1\r\n", "    b: 2\r\n"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAnEmptyMappingInFlowStyleCases')]
    public function testDumpWritesAnEmptyMappingInFlowStyle(bool $isMidLine, array $expectedChunks): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, false, LineBreak::LF, 2, $isMidLine),
                false,
            ),
            'A block mapping without a pair has no spelling, so it should be written as "{}".',
        );
    }

    /**
     * @return iterable<string, array{isMidLine: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAnEmptyMappingInFlowStyleCases(): iterable
    {
        yield 'at the start of a line' => ['isMidLine' => false, 'expectedChunks' => ['  {}']];

        yield 'behind an indicator' => ['isMidLine' => true, 'expectedChunks' => ['{}']];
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
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, false, LineBreak::LF, 0, false)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false), false),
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
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, true, LineBreak::LF, 0, false)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($pair::class)->willReturn($pairDumper);

        $this->assertSame(
            ["a: 1\n"],
            iterator_to_array(new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, true), false),
            'A forced dump should regenerate the mapping and pass the flag on to its pairs.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($mapping, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlMappingDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlMappingDumper()->dump($mapping, false), false);
    }

    public function testDumpThrowsForAClosingComment(): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $this->createStub(Comment::class));

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlMappingDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($mapping, false),
            false,
        );
    }
}
