<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlSequenceDumper;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlSequenceDumper::class)]
final class YamlSequenceDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlSequence::class, new YamlSequenceDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedSequenceFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->exactly(2))->method('lines')->willReturn(["- 1\n", "- 2\n"]);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, $yaml);
        $reflection->getProperty('originalParent')->setValue($sequence, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  - 1\n", "  - 2\n"],
            iterator_to_array(
                new YamlSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false, LineBreak::LF, 2),
                false,
            ),
            'An unchanged sequence should be copied from its source, moved to its indentation.',
        );
    }

    /**
     * @param list<string> $firstChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpRegeneratesTheSequenceCases')]
    public function testDumpRegeneratesTheSequence(bool $isMidLine, array $firstChunks, array $expectedChunks): void
    {
        $first = $this->createStub(YamlSequenceItem::class);
        $second = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('data')->setRawValue($sequence, [$first, $second]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 4, $isMidLine, $firstChunks],
                [$second, false, LineBreak::CRLF, 4, false, ["    - 2\r\n"]],
            ])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))
            ->method('getDumper')
            ->with($first::class)
            ->willReturn($itemDumper)
        ;

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, false, LineBreak::CRLF, 4, $isMidLine),
                false,
            ),
            'A sequence without a source should write its items one below the other.',
        );
    }

    /**
     * @return iterable<string, array{isMidLine: bool, firstChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpRegeneratesTheSequenceCases(): iterable
    {
        yield 'item ending in a line break' => [
            'isMidLine' => false,
            'firstChunks' => ["    - 1\r\n"],
            'expectedChunks' => ["    - 1\r\n", "    - 2\r\n"],
        ];

        yield 'item without a line break' => [
            'isMidLine' => false,
            'firstChunks' => ['    - 1'],
            'expectedChunks' => ['    - 1', "\r\n", "    - 2\r\n"],
        ];

        yield 'item followed by an empty chunk' => [
            'isMidLine' => false,
            'firstChunks' => ['    -', ''],
            'expectedChunks' => ['    -', '', "\r\n", "    - 2\r\n"],
        ];

        yield 'first item behind an indicator' => [
            'isMidLine' => true,
            'firstChunks' => ["- 1\r\n"],
            'expectedChunks' => ["- 1\r\n", "    - 2\r\n"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAnEmptySequenceInFlowStyleCases')]
    public function testDumpWritesAnEmptySequenceInFlowStyle(bool $isMidLine, array $expectedChunks): void
    {
        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, false, LineBreak::LF, 2, $isMidLine),
                false,
            ),
            'A block sequence without an item has no spelling, so it should be written as "[]".',
        );
    }

    /**
     * @return iterable<string, array{isMidLine: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAnEmptySequenceInFlowStyleCases(): iterable
    {
        yield 'at the start of a line' => ['isMidLine' => false, 'expectedChunks' => ['  []']];

        yield 'behind an indicator' => ['isMidLine' => true, 'expectedChunks' => ['[]']];
    }

    public function testDumpRegeneratesAChangedSequence(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $item = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, $yaml);
        $reflection->getProperty('wasChanged')->setValue($sequence, true);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, false, LineBreak::LF, 0, false)
            ->willReturn(["- 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($item::class)->willReturn($itemDumper);

        $this->assertSame(
            ["- 1\n"],
            iterator_to_array(new YamlSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false), false),
            'A changed sequence should be regenerated instead of copied.',
        );
    }

    public function testDumpRegeneratesAnUnchangedSequenceWhenForced(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $item = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, $yaml);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, true, LineBreak::LF, 0, false)
            ->willReturn(["- 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($item::class)->willReturn($itemDumper);

        $this->assertSame(
            ["- 1\n"],
            iterator_to_array(new YamlSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, true), false),
            'A forced dump should regenerate the sequence and pass the flag on to its items.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $sequence = $this->createStub(YamlSequence::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($sequence, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlSequenceDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlSequenceDumper()->dump($sequence, false), false);
    }

    public function testDumpThrowsForAClosingComment(): void
    {
        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $this->createStub(Comment::class));

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlSequenceDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($sequence, false),
            false,
        );
    }
}
