<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowSequenceItemFormat;
use YamlSurgeon\Format\NullFormat;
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
#[UsesClass(NullFormat::class)]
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
        $reflection->getProperty('parent')->setValue($item, null);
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);
        $reflection->getProperty('wasChanged')->setValue($item, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withSpacesBefore(1)
            ->withSpacesBeforeComma(2));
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
            'A changed item, or any item in a forced dump, should be regenerated with the gaps around its value.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool}>
     */
    public static function provideDumpRegeneratesAChangedOrForcedItemCases(): iterable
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 9, 7));
        $reflection->getProperty('originalParent')->setValue($item, $mapping);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withLineBreaksBefore(1)
            ->withLineBreaksBeforeComma(1));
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
            'The lines of the item should keep their distance to the key when the mapping moves.',
        );
    }

    public function testDumpWritesAColumnLeftOfTheFirstColumnAsTheFirstColumn(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withLineBreaksBefore(1)
            ->withSpacesBefore(-6)
            ->withLineBreaksBeforeComma(1)
            ->withSpacesBeforeComma(-6));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n", '1', "\n"],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 4, 8),
                false,
            ),
            'A column left of the first column should be written as the first column.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePropertiesOfTheValueCases')]
    public function testDumpWritesThePropertiesOfTheValue(
        FlowSequenceItemFormat $format,
        bool $wasChanged,
        bool $isValueAtLineStart,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $byteInFront = $this->createStub(YamlReference::class);
        $byteInFront->method('read')->willReturn(' ');

        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, $isValueAtLineStart ? 0 : 5);
        $yaml->method('newFromSelf')->willReturn($byteInFront);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, $format);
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
            'The properties should stand in front of the value, which a copy keeps on the line below them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: FlowSequenceItemFormat,
     *     wasChanged: bool,
     *     isValueAtLineStart: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfTheValueCases(): iterable
    {
        yield 'value behind the properties' => [
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(1)->withSpacesBeforeValue(2),
            'wasChanged' => true,
            'isValueAtLineStart' => false,
            'expectedColumn' => 11,
            'expectedChunks' => [' ', '&a !t  ', '1', ''],
        ];

        yield 'regenerated value from the line below the properties' => [
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(1)->withLineBreaksBeforeValue(1),
            'wasChanged' => true,
            'isValueAtLineStart' => true,
            'expectedColumn' => 6,
            'expectedChunks' => [' ', "&a !t\n      ", '1', ''],
        ];

        yield 'copied value from the line below the properties' => [
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(1)->withLineBreaksBeforeValue(1),
            'wasChanged' => false,
            'isValueAtLineStart' => true,
            'expectedColumn' => 0,
            'expectedChunks' => [' ', "&a !t\n", '  1', ''],
        ];

        yield 'copied value moved from the line of the properties to the line below' => [
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(1)->withLineBreaksBeforeValue(1),
            'wasChanged' => false,
            'isValueAtLineStart' => false,
            'expectedColumn' => 6,
            'expectedChunks' => [' ', "&a !t\n      ", '1', ''],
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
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
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t\n  # b\n   ", '1', ''],
        ];

        yield 'comment lines behind the tag without spaces on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['', "!t\n  # b\n  ", '1', ''],
        ];

        yield 'comment on the line of the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t # b\n   ", '1', ''],
        ];

        yield 'comment lines of a value whose tag was removed' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 2,
            'hasComment' => true,
            'format' => new FlowSequenceItemFormat()
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ["    # b\n  ", '1', ''],
        ];

        yield 'value below its tag and a blank line' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => false,
            'format' => new FlowSequenceItemFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(3),
            'expectedColumn' => 3,
            'expectedChunks' => ['', "!t\n\n   ", '1', ''],
        ];
    }

    public function testDumpIndentsTheValueBelowCommentLinesTwoColumnsRightOfTheEntry(): void
    {
        $comment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'b');
        $reflection->getProperty('indentation')->setRawValue($comment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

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
            new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        );
        $item->method(PropertyHook::get('value'))->willReturn($value);
        new \ReflectionObject($sequence)->getProperty('data')->setRawValue($sequence, [$item]);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['', "!t\n  # b\n  ", '1'],
            iterator_to_array(
                new YamlFlowSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2),
                false,
            ),
            'Without spaces on record, the value below the comment lines should stand two columns right of the entry.',
        );
    }

    #[DataProvider('provideDumpWritesTheCommentLinesInFrontOfTheItemCases')]
    public function testDumpWritesTheCommentLinesInFrontOfTheItem(
        bool $onItem,
        bool $onValue,
        int $lineBreaksBefore,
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $onValue ? $valueComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, $onItem ? $itemComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue(
            $item,
            new FlowSequenceItemFormat()->withLineBreaksBefore($lineBreaksBefore),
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
     *     lineBreaksBefore: int,
     *     expectedFirstChunk: string,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesInFrontOfTheItemCases(): iterable
    {
        yield 'comment lines of the value' => [
            'onItem' => false,
            'onValue' => true,
            'lineBreaksBefore' => 1,
            'expectedFirstChunk' => "\n  # b\n  ",
        ];

        yield 'comment lines of the item and of the value' => [
            'onItem' => true,
            'onValue' => true,
            'lineBreaksBefore' => 2,
            'expectedFirstChunk' => "\n\n  # a\n  # b\n  ",
        ];

        yield 'comment lines behind the opener' => [
            'onItem' => true,
            'onValue' => false,
            'lineBreaksBefore' => 0,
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 9, 15));
        $reflection->getProperty('originalParent')->setValue($item, $mapping);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withLineBreaksBefore(1));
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
            'The comment lines and the item should keep their distance to the key when the mapping moves.',
        );
    }

    public function testDumpLeavesTheCommentLinesToTheCopyOfAValueThatHoldsThem(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["# own\n", '1']);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, $this->createStub(LineComment::class));
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withSpacesBefore(1));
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
        FlowSequenceItemFormat $format,
        array $expectedChunks,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, $format);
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
     * @return iterable<string, array{format: FlowSequenceItemFormat, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfTheValueInFrontOfALineBreakCases(): iterable
    {
        yield 'line break behind the item' => [
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(1)->withLineBreaksBeforeComma(1),
            'expectedChunks' => [' ', '1', " # c\n      # d", "\n"],
        ];

        yield 'no line break behind the item' => [
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(1)->withSpacesBeforeComma(1),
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withSpacesBefore(1));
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
        string $expectedGapInFrontOfComma,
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
        $reflection->getProperty('parent')->setValue($item, null);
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
            ['', 'a: 1 # c', $expectedGapInFrontOfComma],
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
     * @return iterable<string, array{hasBraces: bool, hasComment: bool, expectedGapInFrontOfComma: string}>
     */
    public static function provideDumpStartsANewLineBehindAMappingWithoutBracesThatEndsInACommentCases(): iterable
    {
        yield 'without braces' => [
            'hasBraces' => false,
            'hasComment' => true,
            'expectedGapInFrontOfComma' => "\n  ",
        ];

        yield 'with braces' => [
            'hasBraces' => true,
            'hasComment' => true,
            'expectedGapInFrontOfComma' => '',
        ];

        yield 'without a comment' => [
            'hasBraces' => false,
            'hasComment' => false,
            'expectedGapInFrontOfComma' => '',
        ];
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()->withSpacesBefore(1));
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
        yield 'line feed' => [
            'valueChunks' => ["plain\n"],
            'expectedChunks' => [' ', 'plain', ''],
        ];

        yield 'carriage return and line feed' => [
            'valueChunks' => ["plain\r\n"],
            'expectedChunks' => [' ', 'plain', ''],
        ];

        yield 'value spanning lines' => [
            'valueChunks' => ["foo\n", "  bar\n"],
            'expectedChunks' => [' ', "foo\n", '  bar', ''],
        ];

        yield 'no chunk at all' => [
            'valueChunks' => [],
            'expectedChunks' => [' ', '', ''],
        ];
    }

    /**
     * @param class-string<YamlFlowMapping|YamlFlowSequence|YamlNull> $valueClass
     * @param list<string>                                            $valueChunks
     * @param list<string>                                            $expectedChunks
     */
    #[DataProvider('provideDumpWritesEachGapOfTheItemCases')]
    public function testDumpWritesEachGapOfTheItem(
        FlowSequenceItemFormat $format,
        ?FlowCollectionFormat $sequenceFormat,
        int $position,
        int $entryCount,
        string $valueClass,
        object $valueFormat,
        bool $hasAnchor,
        bool $hasTag,
        bool $hasItemComment,
        bool $hasValueComment,
        bool $isCopiedFromLineStart,
        array $valueChunks,
        int $expectedValueColumn,
        array $expectedChunks,
    ): void {
        $itemComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($itemComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($itemComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $valueComment = $this->createStub(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'v');
        $reflection->getProperty('indentation')->setRawValue($valueComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $yaml = null;
        if ($isCopiedFromLineStart) {
            $yaml = $this->createStub(YamlReference::class);
            new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        }

        $value = $this->createStub($valueClass);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, $valueFormat);
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, $hasValueComment ? $valueComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, $hasAnchor ? new Anchor('a') : null);
        $reflection->getProperty('tag')->setRawValue($value, $hasTag ? new Tag('!t') : null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, $hasItemComment ? $itemComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $sequence = null;
        if ($sequenceFormat !== null) {
            $entries = [];
            for ($index = 0; $index < $entryCount; $index++) {
                $entries[] = $index === $position ? $item : $this->createStub(YamlFlowSequenceItem::class);
            }

            $sequence = $this->createStub(YamlFlowSequence::class);
            $reflection = new \ReflectionObject($sequence);
            $reflection->getProperty('format')->setRawValue($sequence, $sequenceFormat);
            $reflection->getProperty('data')->setRawValue($sequence, $entries);
        }
        new \ReflectionProperty(YamlFlowSequenceItem::class, 'parent')->setValue($item, $sequence);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, $expectedValueColumn)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2, 3),
                false,
            ),
            'Each gap of the item should be written from its format, with the spacing YAML needs.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: FlowSequenceItemFormat,
     *     sequenceFormat: ?FlowCollectionFormat,
     *     position: int,
     *     entryCount: int,
     *     valueClass: class-string<YamlFlowMapping|YamlFlowSequence|YamlNull>,
     *     valueFormat: object,
     *     hasAnchor: bool,
     *     hasTag: bool,
     *     hasItemComment: bool,
     *     hasValueComment: bool,
     *     isCopiedFromLineStart: bool,
     *     valueChunks: list<string>,
     *     expectedValueColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesEachGapOfTheItemCases(): iterable
    {
        $case = [
            'format' => new FlowSequenceItemFormat(),
            'sequenceFormat' => new FlowCollectionFormat(),
            'position' => 0,
            'entryCount' => 2,
            'valueClass' => YamlNull::class,
            'valueFormat' => new NullFormat(),
            'hasAnchor' => false,
            'hasTag' => false,
            'hasItemComment' => false,
            'hasValueComment' => false,
            'isCopiedFromLineStart' => false,
            'valueChunks' => ['1'],
        ];

        yield 'first entry with the usual spacing' => [
            ...$case,
            'expectedValueColumn' => 3,
            'expectedChunks' => ['', '1', ''],
        ];

        yield 'entry in the middle with the usual spacing' => [
            ...$case,
            'position' => 1,
            'entryCount' => 3,
            'expectedValueColumn' => 4,
            'expectedChunks' => [' ', '1', ''],
        ];

        yield 'last entry, whose gap behind it belongs to the sequence' => [
            ...$case,
            'position' => 1,
            'expectedValueColumn' => 4,
            'expectedChunks' => [' ', '1'],
        ];

        yield 'negative spaces in front and in front of the comma' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withSpacesBefore(-1)->withSpacesBeforeComma(-2),
            'position' => 1,
            'entryCount' => 3,
            'expectedValueColumn' => 3,
            'expectedChunks' => ['', '1', ''],
        ];

        yield 'line break in front at the indentation of the sequence' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withLineBreaksBefore(1),
            'sequenceFormat' => new FlowCollectionFormat()->withIndentation(4),
            'expectedValueColumn' => 6,
            'expectedChunks' => ["\n      ", '1', ''],
        ];

        yield 'comment line in front at the spaces on record' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withLineBreaksBefore(1)->withSpacesBefore(1),
            'sequenceFormat' => new FlowCollectionFormat()->withIndentation(4),
            'hasItemComment' => true,
            'expectedValueColumn' => 3,
            'expectedChunks' => ["\n   # c\n   ", '1', ''],
        ];

        yield 'comment line in front, left of the first column' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withLineBreaksBefore(1)->withSpacesBefore(-5),
            'hasItemComment' => true,
            'expectedValueColumn' => 0,
            'expectedChunks' => ["\n# c\n", '1', ''],
        ];

        yield 'anchor and tag with the usual spacing' => [
            ...$case,
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 9,
            'expectedChunks' => ['', '&a !t ', '1', ''],
        ];

        yield 'anchor and tag with fewer spaces than YAML needs' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withSpacesBetweenProperties(0)->withSpacesBeforeValue(0),
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 9,
            'expectedChunks' => ['', '&a !t ', '1', ''],
        ];

        yield 'flow sequence glued to its tag' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withSpacesBeforeValue(0),
            'valueClass' => YamlFlowSequence::class,
            'valueFormat' => new FlowCollectionFormat(),
            'hasTag' => true,
            'valueChunks' => ['[1]'],
            'expectedValueColumn' => 5,
            'expectedChunks' => ['', '!t', '[1]', ''],
        ];

        yield 'flow mapping glued to its tag' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withSpacesBeforeValue(0),
            'valueClass' => YamlFlowMapping::class,
            'valueFormat' => new FlowCollectionFormat(),
            'hasTag' => true,
            'valueChunks' => ['{a: 1}'],
            'expectedValueColumn' => 5,
            'expectedChunks' => ['', '!t', '{a: 1}', ''],
        ];

        yield 'flow sequence behind its tag with negative spaces' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()->withSpacesBeforeValue(-2),
            'valueClass' => YamlFlowSequence::class,
            'valueFormat' => new FlowCollectionFormat(),
            'hasTag' => true,
            'valueChunks' => ['[1]'],
            'expectedValueColumn' => 5,
            'expectedChunks' => ['', '!t', '[1]', ''],
        ];

        yield 'value below the comment line behind its tag, left of the first column' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(-10)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'hasTag' => true,
            'hasValueComment' => true,
            'expectedValueColumn' => 0,
            'expectedChunks' => ['', "!t\n# v\n", '1', ''],
        ];

        yield 'empty value behind its anchor' => [
            ...$case,
            'valueFormat' => new NullFormat()->asEmpty(),
            'hasAnchor' => true,
            'valueChunks' => [''],
            'expectedValueColumn' => 5,
            'expectedChunks' => ['', '&a', '', ''],
        ];

        yield 'comment line of an empty value behind its anchor' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'valueFormat' => new NullFormat()->asEmpty(),
            'hasAnchor' => true,
            'hasValueComment' => true,
            'valueChunks' => [''],
            'expectedValueColumn' => 0,
            'expectedChunks' => ['', "&a\n# v\n", '', '  '],
        ];

        yield 'comma below the comment line of an empty value' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withLineBreaksBeforeComma(2)
                ->withSpacesBeforeComma(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'valueFormat' => new NullFormat()->asEmpty(),
            'hasAnchor' => true,
            'hasValueComment' => true,
            'valueChunks' => [''],
            'expectedValueColumn' => 0,
            'expectedChunks' => ['', "&a\n# v\n", '', "\n   "],
        ];

        yield 'comma left of the first column below the comment line of an empty value' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withLineBreaksBeforeComma(2)
                ->withSpacesBeforeComma(-5)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'valueFormat' => new NullFormat()->asEmpty(),
            'hasAnchor' => true,
            'hasValueComment' => true,
            'valueChunks' => [''],
            'expectedValueColumn' => 0,
            'expectedChunks' => ['', "&a\n# v\n", '', "\n"],
        ];

        yield 'copied value from a line of its own without properties' => [
            ...$case,
            'format' => new FlowSequenceItemFormat()
                ->withLineBreaksBefore(1)
                ->withSpacesBefore(0)
                ->withLineBreaksBeforeValue(1),
            'isCopiedFromLineStart' => true,
            'expectedValueColumn' => 2,
            'expectedChunks' => ["\n  ", '1', ''],
        ];

        yield 'copied value from the line below its tag moved behind it' => [
            ...$case,
            'hasTag' => true,
            'isCopiedFromLineStart' => true,
            'expectedValueColumn' => 6,
            'expectedChunks' => ['', '!t ', '1', ''],
        ];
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withSpacesBefore(1)
            ->withLineBreaksBeforeComma(1));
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $item = $this->createStub(YamlFlowSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $reflection->getProperty('format')->setRawValue($item, new FlowSequenceItemFormat()
            ->withSpacesBefore(1)
            ->withLineBreaksBetweenProperties(1)
            ->withLineBreaksBeforeComma(1));
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 9)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [...[' '], "&a\n      !t ", '1', "\n"],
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
