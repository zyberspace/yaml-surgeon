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
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlMappingDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingDumper::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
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
    public function testDumpRegeneratesTheMapping(int $column, array $firstChunks, array $expectedChunks): void
    {
        $first = $this->createStub(YamlMappingKeyValuePair::class);
        $second = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$first, $second]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->exactly(2))
            ->method('dump')
            ->willReturnMap([
                [$first, false, LineBreak::CRLF, 4, $column, $firstChunks],
                [$second, false, LineBreak::CRLF, 4, 0, ["    b: 2\r\n"]],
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
                    ->dump($mapping, false, LineBreak::CRLF, 4, $column),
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
            'firstChunks' => ["    a: 1\r\n"],
            'expectedChunks' => ["    a: 1\r\n", "    b: 2\r\n"],
        ];

        yield 'pair without a line break' => [
            'column' => 0,
            'firstChunks' => ['    a: 1'],
            'expectedChunks' => ['    a: 1', "\r\n", "    b: 2\r\n"],
        ];

        yield 'pair followed by an empty chunk' => [
            'column' => 0,
            'firstChunks' => ['    a:', ''],
            'expectedChunks' => ['    a:', '', "\r\n", "    b: 2\r\n"],
        ];

        yield 'first pair behind an indicator' => [
            'column' => 4,
            'firstChunks' => ["a: 1\r\n"],
            'expectedChunks' => ["a: 1\r\n", "    b: 2\r\n"],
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
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($mapping, false, LineBreak::LF, 2, $column),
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
        yield 'at the start of a line' => ['column' => 0, 'expectedChunks' => ['  {}']];

        yield 'behind an indicator' => ['column' => 2, 'expectedChunks' => ['{}']];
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
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, false, LineBreak::LF, 0, 0)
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
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$pair]);

        $pairDumper = $this->createMock(NodeDumperInterface::class);
        $pairDumper->expects($this->once())
            ->method('dump')
            ->with($pair, true, LineBreak::LF, 0, 0)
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

        $entry = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$entry]);

        $entryDumper = $this->createStub(NodeDumperInterface::class);
        $entryDumper->method('dump')->willReturn($entryChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($entryDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false, LineBreak::CRLF),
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
            'entryChunks' => ['a: 1', ''],
            'expectedChunks' => ['a: 1', '', "\r\n", "  # end\r\n  #\r\n"],
        ];

        yield 'entry ending in a line break' => [
            'entryChunks' => ["a: 1\r\n"],
            'expectedChunks' => ["a: 1\r\n", "  # end\r\n  #\r\n"],
        ];
    }

    /**
     * @param list<string> $entryChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheBlankLinesBehindTheLastEntryCases')]
    public function testDumpWritesTheBlankLinesBehindTheLastEntry(array $entryChunks, array $expectedChunks): void
    {
        $entry = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, null);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue(
            $format,
            "\r\n\r\n",
        );
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$entry]);

        $entryDumper = $this->createStub(NodeDumperInterface::class);
        $entryDumper->method('dump')->willReturn($entryChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($entryDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false, LineBreak::CRLF),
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
            'entryChunks' => ['a: 1', ''],
            'expectedChunks' => ['a: 1', '', "\r\n", "\r\n\r\n"],
        ];

        yield 'entry ending in a line break' => [
            'entryChunks' => ["a: 1\r\n"],
            'expectedChunks' => ["a: 1\r\n", "\r\n\r\n"],
        ];
    }

    public function testDumpWritesTheBlankLinesInFrontOfTheClosingComment(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $entry = $this->createStub(YamlMappingKeyValuePair::class);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, "\n");
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, [$entry]);

        $entryDumper = $this->createStub(NodeDumperInterface::class);
        $entryDumper->method('dump')->willReturn(['a: 1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($entryDumper);

        $this->assertSame(
            ['a: 1', "\n", "\n", "# end\n"],
            iterator_to_array(new YamlMappingDumper()->setNodeDumpers($nodeDumpers)->dump($mapping, false), false),
            'The closing comment should follow the blank lines without a line break of its own.',
        );
    }

    public function testDumpWritesTheClosingCommentBelowAnEmptyMapping(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, null);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $this->assertSame(
            ['{}', "\n", "# end\n"],
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($mapping, false),
                false,
            ),
            'The closing comment of an empty mapping should start on the line below its brackets.',
        );
    }

    public function testDumpMovesTheClosingCommentWithTheMapping(): void
    {
        $comment = $this->createStub(Comment::class);
        $reflection = new \ReflectionClass(Comment::class);
        $reflection->getProperty('comment')->setRawValue($comment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue(
            $mapping,
            new YamlReference(new YamlDataHolder("x:\n  a: 1\n"), 3, 7),
        );
        $reflection->getProperty('originalParent')->setValue($mapping, null);
        $reflection->getProperty('wasChanged')->setValue($mapping, true);
        $reflection->getProperty('closingComment')->setRawValue($mapping, $comment);
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'blankLinesBehindLastEntry')->setValue($format, '');
        $reflection->getProperty('format')->setRawValue($mapping, $format);
        $reflection->getProperty('data')->setRawValue($mapping, []);

        $this->assertSame(
            ['    {}', "\n", "    # end\n"],
            iterator_to_array(
                new YamlMappingDumper()
                    ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                    ->dump($mapping, false, LineBreak::LF, 4),
                false,
            ),
            'A mapping moved from column two to column four should move its closing comment by two columns.',
        );
    }
}
