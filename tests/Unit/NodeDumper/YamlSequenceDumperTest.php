<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlSequenceDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlSequenceDumper::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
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
    public function testDumpRegeneratesTheSequence(int $column, array $firstChunks, array $expectedChunks): void
    {
        $first = $this->createStub(YamlSequenceItem::class);
        $second = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$first, $second]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 4, $column, $firstChunks],
                [$second, false, LineBreak::CRLF, 4, 0, ["    - 2\r\n"]],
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
                    ->dump($sequence, false, LineBreak::CRLF, 4, $column),
                false,
            ),
            'A sequence without a source should write its items one below the other.',
        );
    }

    /**
     * @return iterable<string, array{column: int, firstChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpRegeneratesTheSequenceCases(): iterable
    {
        yield 'item ending in a line break' => [
            'column' => 0,
            'firstChunks' => ["    - 1\r\n"],
            'expectedChunks' => ["    - 1\r\n", "    - 2\r\n"],
        ];

        yield 'item without a line break' => [
            'column' => 0,
            'firstChunks' => ['    - 1'],
            'expectedChunks' => ['    - 1', "\r\n", "    - 2\r\n"],
        ];

        yield 'item followed by an empty chunk' => [
            'column' => 0,
            'firstChunks' => ['    -', ''],
            'expectedChunks' => ['    -', '', "\r\n", "    - 2\r\n"],
        ];

        yield 'first item behind an indicator' => [
            'column' => 4,
            'firstChunks' => ["- 1\r\n"],
            'expectedChunks' => ["- 1\r\n", "    - 2\r\n"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAnEmptySequenceInFlowStyleCases')]
    public function testDumpWritesAnEmptySequenceInFlowStyle(int $column, array $expectedChunks): void
    {
        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($sequence, false, LineBreak::LF, 2, $column),
                false,
            ),
            'A block sequence without an item has no spelling, so it should be written as "[]".',
        );
    }

    /**
     * @return iterable<string, array{column: int, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAnEmptySequenceInFlowStyleCases(): iterable
    {
        yield 'at the start of a line' => ['column' => 0, 'expectedChunks' => ['  []']];

        yield 'behind an indicator' => ['column' => 2, 'expectedChunks' => ['[]']];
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
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, false, LineBreak::LF, 0, 0)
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
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$item]);

        $itemDumper = $this->createMock(NodeDumperInterface::class);
        $itemDumper->expects($this->once())
            ->method('dump')
            ->with($item, true, LineBreak::LF, 0, 0)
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

    /**
     * @param list<string> $entryChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheClosingCommentBehindTheLastEntryCases')]
    public function testDumpWritesTheClosingCommentBehindTheLastEntry(array $entryChunks, array $expectedChunks): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, "end\n");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $entry = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$entry]);

        $entryDumper = $this->createStub(NodeDumperInterface::class);
        $entryDumper->method('dump')->willReturn($entryChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($entryDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false, LineBreak::CRLF),
                false,
            ),
            'The closing comment should start on the line below the last entry.',
        );
    }

    /**
     * @return iterable<string, array{entryChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheClosingCommentBehindTheLastEntryCases(): iterable
    {
        yield 'entry without a line break' => [
            'entryChunks' => ['- a', ''],
            'expectedChunks' => ['- a', '', "\r\n", "  # end\r\n  #\r\n"],
        ];

        yield 'entry ending in a line break' => [
            'entryChunks' => ["- a\r\n"],
            'expectedChunks' => ["- a\r\n", "  # end\r\n  #\r\n"],
        ];
    }

    /**
     * @param list<string> $entryChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheBlankLinesBehindTheLastEntryCases')]
    public function testDumpWritesTheBlankLinesBehindTheLastEntry(array $entryChunks, array $expectedChunks): void
    {
        $entry = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, null);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue(
            $format,
            "\r\n\r\n",
        );
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$entry]);

        $entryDumper = $this->createStub(NodeDumperInterface::class);
        $entryDumper->method('dump')->willReturn($entryChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($entryDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false, LineBreak::CRLF),
                false,
            ),
            'The blank lines should start on the line below the last entry.',
        );
    }

    /**
     * @return iterable<string, array{entryChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheBlankLinesBehindTheLastEntryCases(): iterable
    {
        yield 'entry without a line break' => [
            'entryChunks' => ['- a', ''],
            'expectedChunks' => ['- a', '', "\r\n", "\r\n\r\n"],
        ];

        yield 'entry ending in a line break' => [
            'entryChunks' => ["- a\r\n"],
            'expectedChunks' => ["- a\r\n", "\r\n\r\n"],
        ];
    }

    public function testDumpWritesTheBlankLinesInFrontOfTheClosingComment(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $entry = $this->createStub(YamlSequenceItem::class);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, "\n");
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, [$entry]);

        $entryDumper = $this->createStub(NodeDumperInterface::class);
        $entryDumper->method('dump')->willReturn(['- a']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($entryDumper);

        $this->assertSame(
            ['- a', "\n", "\n", "# end\n"],
            iterator_to_array(new YamlSequenceDumper()->setNodeDumpers($nodeDumpers)->dump($sequence, false), false),
            'The closing comment should follow the blank lines without a line break of its own.',
        );
    }

    public function testDumpWritesTheClosingCommentBelowAnEmptySequence(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, null);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $this->assertSame(
            ['[]', "\n", "# end\n"],
            iterator_to_array(
                new YamlSequenceDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($sequence, false),
                false,
            ),
            'The closing comment of an empty sequence should start on the line below its brackets.',
        );
    }

    public function testDumpMovesTheClosingCommentWithTheSequence(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue(
            $sequence,
            new YamlReference(new YamlDataHolder("x:\n  - a\n"), 3, 6),
        );
        $reflection->getProperty('originalParent')->setValue($sequence, null);
        $reflection->getProperty('wasChanged')->setValue($sequence, true);
        $reflection->getProperty('closingComment')->setRawValue($sequence, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($sequence, $format);
        $reflection->getProperty('data')->setRawValue($sequence, []);

        $this->assertSame(
            ['    []', "\n", "    # end\n"],
            iterator_to_array(
                new YamlSequenceDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($sequence, false, LineBreak::LF, 4),
                false,
            ),
            'A sequence moved from column two to column four should move its closing comment by two columns.',
        );
    }
}
