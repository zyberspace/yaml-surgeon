<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlFlowSequenceItem;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlFlowSequenceItemDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowSequenceItemDumper::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(FlowCollectionFormat::class)]
#[UsesClass(FlowSequenceItemFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
final class YamlFlowSequenceItemDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlFlowSequenceItem::class, new YamlFlowSequenceItemDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedItemFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["1\n", '2 ']);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  1\n", '  2 '],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2),
                false,
            ),
            'An unchanged item should be copied from its source, moved to its indentation.',
        );
    }

    #[DataProvider('provideDumpRegeneratesAChangedOrForcedItemCases')]
    public function testDumpRegeneratesAChangedOrForcedItem(bool $forceRecreate, bool $wasChanged): void
    {
        $yaml = $this->createMock(YamlReference::class);
        $yaml->expects($this->never())->method('lines');

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);
        $reflection->getProperty('wasChanged')->setValue($item, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBefore(' ')
            ->withWhitespaceAfter('  '));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(forceRecreate: $forceRecreate), 0, 1)
            ->willReturn(['x', 'y'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            [' ', 'x', 'y', '  '],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A changed item, or any item in a forced dump, should be regenerated with the whitespace around its value.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool}>
     */
    public static function provideDumpRegeneratesAChangedOrForcedItemCases(): iterable
    {
        yield 'changed' => ['forceRecreate' => false, 'wasChanged' => true];

        yield 'forced' => ['forceRecreate' => true, 'wasChanged' => false];
    }

    public function testDumpMovesItsLinesByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: [
                1
              ]

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 17));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 9, 7));
        $reflection->getProperty('originalParent')->setValue($item, $mapping);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBefore("\n    ")
            ->withWhitespaceAfter("\n  "));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 6)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ["\n      ", '1', "\n    "],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 4, 8),
                false,
            ),
            'A mapping moved from column two to column four should move the lines of the item by two columns.',
        );
    }

    public function testDumpKeepsTheLinesOfAnItemWithoutASource(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBefore("\n  ")
            ->withWhitespaceAfter("\n"));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n  ", '1', "\n"],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 4, 8),
                false,
            ),
            'An item without a source has no column to move from, so its lines should stay where its format puts them.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePropertiesOfTheValueCases')]
    public function testDumpWritesThePropertiesOfTheValue(
        string $whitespace,
        bool $wasChanged,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, $this->createStub(YamlReference::class));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t')->withWhitespaceAfter($whitespace));

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withWhitespaceBefore(' '));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? '1' : '  1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2, 3),
                false,
            ),
            'The properties should stand in front of the value, which stays on the line below them only when copied.',
        );
    }

    /**
     * @return iterable<string, array{
     *     whitespace: string,
     *     wasChanged: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfTheValueCases(): iterable
    {
        yield 'value behind the properties' => [
            'whitespace' => '  ',
            'wasChanged' => true,
            'expectedColumn' => 11,
            'expectedChunks' => [' ', '&a !t  ', '1', ''],
        ];

        yield 'regenerated value from the line below the properties' => [
            'whitespace' => "\n",
            'wasChanged' => true,
            'expectedColumn' => 10,
            'expectedChunks' => [' ', '&a !t ', '1', ''],
        ];

        yield 'copied value from the line below the properties' => [
            'whitespace' => "\n",
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => [' ', "&a !t\n", '  1', ''],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesWhatStandsBetweenThePropertiesAndTheValueCases')]
    public function testDumpWritesWhatStandsBetweenThePropertiesAndTheValue(
        ?Tag $tag,
        bool $isAtLineStart,
        int $indentation,
        bool $hasComment,
        FlowSequenceItemFormat $format,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $comment = null;
        if ($hasComment) {
            $comment = $this->createStub(LineComment::class);
            $reflection = new \ReflectionClass(LineComment::class);
            $reflection->getProperty('text')->setRawValue($comment, 'b');
            $reflection->getProperty('isAtLineStart')->setRawValue($comment, $isAtLineStart);
            $reflection->getProperty('indentation')->setRawValue($comment, $indentation);
            $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);
        }

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, $expectedColumn)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'The comment lines and the whitespace between the properties and the value should stand where the format '
                .'records them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     tag: ?Tag,
     *     isAtLineStart: bool,
     *     indentation: int,
     *     hasComment: bool,
     *     format: FlowSequenceItemFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesWhatStandsBetweenThePropertiesAndTheValueCases(): iterable
    {
        yield 'comment lines behind the tag' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withIsValueCommentBehindProperties(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t\n  # b\n   ", '1', ''],
        ];

        yield 'comment lines behind the tag without whitespace on record' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()->withIsValueCommentBehindProperties(true),
            'expectedColumn' => 2,
            'expectedChunks' => ['', "!t\n  # b\n  ", '1', ''],
        ];

        yield 'comment on the line of the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withIsValueCommentBehindProperties(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t # b\n   ", '1', ''],
        ];

        yield 'comment glued to the tag' => [
            'tag' => new Tag('!t')->withWhitespaceAfter(''),
            'isAtLineStart' => true,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withIsValueCommentBehindProperties(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t # b\n   ", '1', ''],
        ];

        yield 'comment lines of a value whose tag was removed' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 2,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withIsValueCommentBehindProperties(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 0,
            'expectedChunks' => ["  # b\n", '1', ''],
        ];

        yield 'value below its tag and a blank line' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => false,
            'format' => new FlowSequenceItemFormat()->withWhitespaceBeforeValue("\n   "),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t\n\n   ", '1', ''],
        ];

        yield 'comment lines behind a tag whose whitespace holds an indentation' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n  "),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withIsValueCommentBehindProperties(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t\n  # b\n   ", '1', ''],
        ];

        yield 'value below a tag whose whitespace holds an indentation' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n  "),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => false,
            'format' => new FlowSequenceItemFormat()->withWhitespaceBeforeValue("\n   "),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t\n\n   ", '1', ''],
        ];
    }

    public function testDumpIndentsTheValueBelowCommentLinesByTheStepOfTheSequence(): void
    {
        $comment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'b');
        $reflection->getProperty('indentation')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t')->withWhitespaceAfter("\n"));

        $sequence = $this->createStub(YamlFlowSequence::class);
        new \ReflectionObject($sequence)->getProperty('format')->setRawValue(
            $sequence,
            new FlowCollectionFormat()->withIndentation(4),
        );

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('parent')->setValue($item, $sequence);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue(
            $item,
            new FlowSequenceItemFormat()->withIsValueCommentBehindProperties(true),
        );
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['', "!t\n      # b\n      ", '1', ''],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2),
                false,
            ),
            'Without whitespace on record, the value below the comment lines should take the step of its sequence.',
        );
    }

    #[DataProvider('provideDumpWritesTheCommentLinesInFrontOfTheItemCases')]
    public function testDumpWritesTheCommentLinesInFrontOfTheItem(
        bool $onItem,
        bool $onValue,
        string $whitespaceBeforeLineComment,
        string $expectedFirstChunk,
    ): void {
        $itemComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($itemComment, 'a');
        $reflection->getProperty('indentation')->setRawValue($itemComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $valueComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'b');
        $reflection->getProperty('indentation')->setRawValue($valueComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $onValue ? $valueComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, $onItem ? $itemComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue(
            $item,
            new FlowSequenceItemFormat()
                ->withWhitespaceBeforeLineComment($whitespaceBeforeLineComment)
                ->withWhitespaceBefore('  '),
        );
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 2)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [$expectedFirstChunk, '1', ''],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 0, 1),
                false,
            ),
            'The comment lines of the item and of its value should stand in front of the item, on lines of their own.',
        );
    }

    /**
     * @return iterable<string, array{
     *     onItem: bool,
     *     onValue: bool,
     *     whitespaceBeforeLineComment: string,
     *     expectedFirstChunk: string,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesInFrontOfTheItemCases(): iterable
    {
        yield 'comment lines of the value' => [
            'onItem' => false,
            'onValue' => true,
            'whitespaceBeforeLineComment' => "\n",
            'expectedFirstChunk' => "\n  # b\n  ",
        ];

        yield 'comment lines of the item and of the value' => [
            'onItem' => true,
            'onValue' => true,
            'whitespaceBeforeLineComment' => "\n\n",
            'expectedFirstChunk' => "\n\n  # a\n  # b\n  ",
        ];

        yield 'comment lines behind the opener' => [
            'onItem' => true,
            'onValue' => false,
            'whitespaceBeforeLineComment' => '',
            'expectedFirstChunk' => "  # a\n  ",
        ];
    }

    public function testDumpMovesTheLineBehindItsCommentLinesByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: [
                # c
                1]

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 22));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $comment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('indentation')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 9, 15));
        $reflection->getProperty('originalParent')->setValue($item, $mapping);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBeforeLineComment("\n")
            ->withWhitespaceBefore('    '));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 6)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n      # c\n      ", '1', ''],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 4, 8),
                false,
            ),
            'A mapping moved from column two to column four should move the comment lines and the item by two columns.',
        );
    }

    public function testDumpLeavesTheCommentLinesToTheCopyOfAValueThatHoldsThem(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["# own\n", '1']);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withWhitespaceBefore(' '));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(["# own\n", '1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [' ', "# own\n", '1', ''],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 0, 1),
                false,
            ),
            'A copied value that holds its comment lines should write them itself.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfTheValueInFrontOfALineBreakCases')]
    public function testDumpWritesTheCommentOfTheValueInFrontOfALineBreak(
        string $whitespaceAfter,
        array $expectedChunks,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBefore(' ')
            ->withWhitespaceAfter($whitespaceAfter));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 0, 3),
                false,
            ),
            'The comment of the value should stand in front of a line break behind the item, and nowhere else.',
        );
    }

    /**
     * @return iterable<string, array{whitespaceAfter: string, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfTheValueInFrontOfALineBreakCases(): iterable
    {
        yield 'line break behind the item' => [
            'whitespaceAfter' => "\n",
            'expectedChunks' => [' ', '1', " # c\n      # d", "\n"],
        ];

        yield 'no line break behind the item' => [
            'whitespaceAfter' => ' ',
            'expectedChunks' => [' ', '1', ' '],
        ];
    }

    public function testDumpStartsANewLineBehindTheCommentOfACopiedValue(): void
    {
        $yaml = $this->createStub(YamlReference::class);
        $yaml->method('__toString')->willReturn('1 # c');

        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withWhitespaceBefore(' '));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1 # c']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [' ', '1 # c', "\n  "],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2, 3),
                false,
            ),
            'A copied value that ends in its comment should write it, and the comma or closer behind the item should '
            .'start the next line.',
        );
    }

    #[DataProvider('provideDumpStartsANewLineBehindAMappingWithoutBracesThatEndsInACommentCases')]
    public function testDumpStartsANewLineBehindAMappingWithoutBracesThatEndsInAComment(
        bool $hasBraces,
        bool $hasComment,
        string $expectedWhitespaceAfter,
    ): void {
        $pairValue = $this->createStub(YamlNull::class);
        new \ReflectionProperty(YamlNode::class, 'trailingComment')->setRawValue(
            $pairValue,
            $hasComment ? $this->createStub(TrailingComment::class) : null,
        );

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $pair->method(PropertyHook::get('value'))->willReturn($pairValue);

        $value = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('format')->setRawValue(
            $value,
            $hasBraces ? new FlowCollectionFormat() : new FlowCollectionFormat()->asBraceless(),
        );
        $reflection->getProperty('data')->setRawValue($value, [$pair]);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat());
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['a: 1 # c']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['', 'a: 1 # c', $expectedWhitespaceAfter],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2, 3),
                false,
            ),
            'The pair of a mapping without braces ends the item, so a comment behind it should end the line.',
        );
    }

    /**
     * @return iterable<string, array{hasBraces: bool, hasComment: bool, expectedWhitespaceAfter: string}>
     */
    public static function provideDumpStartsANewLineBehindAMappingWithoutBracesThatEndsInACommentCases(): iterable
    {
        yield 'without braces' => ['hasBraces' => false, 'hasComment' => true, 'expectedWhitespaceAfter' => "\n  "];

        yield 'with braces' => ['hasBraces' => true, 'hasComment' => true, 'expectedWhitespaceAfter' => ''];

        yield 'without a comment' => ['hasBraces' => false, 'hasComment' => false, 'expectedWhitespaceAfter' => ''];
    }

    /**
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpDropsTheLineBreakAtTheEndOfTheValueCases')]
    public function testDumpDropsTheLineBreakAtTheEndOfTheValue(array $valueChunks, array $expectedChunks): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withWhitespaceBefore(' '));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn($valueChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'A value copied from a block collection should lose the line break that ended its line.',
        );
    }

    /**
     * @return iterable<string, array{valueChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpDropsTheLineBreakAtTheEndOfTheValueCases(): iterable
    {
        yield 'line feed' => ['valueChunks' => ["plain\n"], 'expectedChunks' => [' ', 'plain', '']];

        yield 'carriage return and line feed' => [
            'valueChunks' => ["plain\r\n"],
            'expectedChunks' => [' ', 'plain', ''],
        ];

        yield 'value spanning lines' => [
            'valueChunks' => ["foo\n", "  bar\n"],
            'expectedChunks' => [' ', "foo\n", '  bar', ''],
        ];

        yield 'no chunk at all' => ['valueChunks' => [], 'expectedChunks' => [' ', '', '']];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $item = $this->createStub(YamlFlowSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($item, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlFlowSequenceItemDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlFlowSequenceItemDumper()->dump($item, new DumpOptions()), false);
    }

    /**
     * @param list<string> $valueChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfTheValueBehindItsLastLineCases')]
    public function testDumpWritesTheCommentOfTheValueBehindItsLastLine(
        array $valueChunks,
        string $expectedComment,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBefore(' ')
            ->withWhitespaceAfter("\n"));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn($valueChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [...[' '], ...$valueChunks, $expectedComment, "\n"],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 0, 3),
                false,
            ),
            "The comment should start behind the last line of the value and continue below its first '#' sign.",
        );
    }

    /**
     * @return iterable<string, array{valueChunks: list<string>, expectedComment: string}>
     */
    public static function provideDumpWritesTheCommentOfTheValueBehindItsLastLineCases(): iterable
    {
        yield 'value in two chunks' => [
            'valueChunks' => ['foo', ' bar'],
            'expectedComment' => " # c\n            # d",
        ];

        yield 'line break inside the first chunk' => [
            'valueChunks' => ["fo\no", ' bar'],
            'expectedComment' => " # c\n      # d",
        ];

        yield 'line break inside the last chunk' => [
            'valueChunks' => ['x', "fo\no"],
            'expectedComment' => " # c\n  # d",
        ];
    }

    public function testDumpCountsTheColumnOfTheValueBehindPropertiesSpanningLines(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue(
            $value,
            new Anchor('a')->withWhitespaceAfter("\n  "),
        );
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withWhitespaceBefore(' ')
            ->withWhitespaceAfter("\n"));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 5)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [...[' '], "&a\n  !t ", '1', "\n"],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 0, 3),
                false,
            ),
            'The value should start behind the last line of its properties.',
        );
    }
}
