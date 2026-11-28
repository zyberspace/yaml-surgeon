<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineCommentPlacement;
use YamlSurgeon\Enum\NullType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlSequenceItemDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlSequenceItemDumper::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(SequenceItemFormat::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(NumberFormat::class)]
final class YamlSequenceItemDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlSequenceItem::class, new YamlSequenceItemDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedItemFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["- 1 # c\n"]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  - 1 # c\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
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
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);
        $reflection->getProperty('wasChanged')->setValue($item, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(forceRecreate: $forceRecreate), 0, 2)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' x'],
            iterator_to_array(
                new YamlSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A changed item, or any item in a forced dump, should be regenerated instead of copied.',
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

    /**
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAScalarValueBehindTheIndicatorCases')]
    public function testDumpWritesAScalarValueBehindTheIndicator(
        int $column,
        array $valueChunks,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 4)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2, $column),
                false,
            ),
            'A scalar value should be written behind its indicator, with a space in front of its first chunk.',
        );
    }

    /**
     * @return iterable<string, array{column: int, valueChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAScalarValueBehindTheIndicatorCases(): iterable
    {
        yield 'at the start of a line' => [
            'column' => 0,
            'valueChunks' => ['x'],
            'expectedChunks' => ['  -', ' x'],
        ];

        yield 'behind another indicator' => [
            'column' => 2,
            'valueChunks' => ['x'],
            'expectedChunks' => ['-', ' x'],
        ];

        yield 'empty value' => [
            'column' => 0,
            'valueChunks' => [''],
            'expectedChunks' => ['  -'],
        ];

        yield 'value in more than one chunk' => [
            'column' => 0,
            'valueChunks' => ['', 'x', 'y'],
            'expectedChunks' => ['  -', ' x', 'y'],
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueParentClass
     * @param list<string>                  $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheValueOnTheLineItsFormatRecordsCases')]
    public function testDumpWritesTheValueOnTheLineItsFormatRecords(
        SequenceItemFormat $format,
        string $valueParentClass,
        bool $forceRecreate,
        bool $wasChanged,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("-\n  v\n"), 2, 4));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub($valueParentClass));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(forceRecreate: $forceRecreate), 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'v' : "  v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A value should start on the line the format records, unless it is a copy that can not move there.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: SequenceItemFormat,
     *     valueParentClass: class-string<YamlNode<mixed>>,
     *     forceRecreate: bool,
     *     wasChanged: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheValueOnTheLineItsFormatRecordsCases(): iterable
    {
        yield 'copied from below a key' => [
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['-', "\n  v\n"],
        ];

        yield 'copied from below an indicator' => [
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['-', "\n  v\n"],
        ];

        yield 'copied from the root of a document to below the indicator' => [
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlDocument::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  v"],
        ];

        yield 'copied from below an indicator to behind the indicator' => [
            'format' => new SequenceItemFormat(),
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' v'],
        ];

        yield 'changed below the indicator' => [
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  v"],
        ];

        yield 'forced below the indicator' => [
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(2)
                ->withSpacesBeforeValue(4),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => true,
            'wasChanged' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['-', "\n\n    v"],
        ];

        yield 'changed behind the indicator' => [
            'format' => new SequenceItemFormat()->withSpacesBeforeValue(3),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 4,
            'expectedChunks' => ['-', '   v'],
        ];

        yield 'changed behind the indicator without a space on record' => [
            'format' => new SequenceItemFormat()->withSpacesBeforeValue(0),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' v'],
        ];
    }

    public function testDumpKeepsACopiedValueFromBehindTheIndicatorThere(): void
    {
        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("- v\n"), 2, 2));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlSequenceItem::class));
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 2)
            ->willReturn(["v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', " v\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'A copied value from behind its indicator should stay behind its indicator.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $valueClass
     */
    #[DataProvider('provideDumpWritesANewBlockCollectionBehindTheIndicatorCases')]
    public function testDumpWritesANewBlockCollectionBehindTheIndicator(string $valueClass): void
    {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 2);

        $value = $this->createStub($valueClass);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 4)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  -', " a: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'A new block collection should start behind its indicator, two columns further in.',
        );
    }

    /**
     * @return iterable<string, array{valueClass: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideDumpWritesANewBlockCollectionBehindTheIndicatorCases(): iterable
    {
        yield 'mapping' => [
            'valueClass' => YamlMapping::class,
        ];

        yield 'sequence' => [
            'valueClass' => YamlSequence::class,
        ];
    }

    public function testDumpWritesAnEmptyBlockCollectionBehindTheIndicator(): void
    {
        $value = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("-\n  - a\n"), 2, 6));
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, []);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 2)
            ->willReturn(['[]'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' []'],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'An empty block collection is written in flow style, which stands behind its indicator.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpKeepsTheStepOfACollectionFromAnotherItemCases')]
    public function testDumpKeepsTheStepOfACollectionFromAnotherItem(
        string $yaml,
        int $valueStart,
        string $valueChunk,
        int $expectedIndent,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 4);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder($yaml), $valueStart, \strlen($yaml) - $valueStart),
        );
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), $expectedIndent, $expectedColumn)
            ->willReturn([$valueChunk])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'A regenerated collection should keep the line and the step it had under its item.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     valueStart: int,
     *     valueChunk: string,
     *     expectedIndent: int,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpKeepsTheStepOfACollectionFromAnotherItemCases(): iterable
    {
        yield 'behind the indicator' => [
            'yaml' => "x:\n  -   a: 1\n",
            'valueStart' => 9,
            'valueChunk' => "a: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 6,
            'expectedChunks' => ['  -', "   a: 1\n"],
        ];

        yield 'moved from behind the indicator to the line below' => [
            'yaml' => "x:\n  -   a: 1\n",
            'valueStart' => 9,
            'valueChunk' => "\n      # c\n      a: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 6,
            'expectedChunks' => ['  -', "\n      # c\n      a: 1\n"],
        ];

        yield 'on the line below the indicator' => [
            'yaml' => "x:\n  -\n      a: 1\n",
            'valueStart' => 7,
            'valueChunk' => "a: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 0,
            'expectedChunks' => ['  -', "\na: 1\n"],
        ];

        yield 'blank line on the line below the indicator' => [
            'yaml' => "x:\n  -\n      a: 1\n",
            'valueStart' => 7,
            'valueChunk' => "\na: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 0,
            'expectedChunks' => ['  -', "\n\na: 1\n"],
        ];
    }

    public function testDumpMovesASequenceFromTheColumnOfItsKeyOneColumnBelowTheIndicator(): void
    {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 0);

        $value = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder(<<<'YAML'
                k:
                - a

                YAML), 3, 4),
        );
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 1, 0)
            ->willReturn([" - a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', "\n - a\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'A sequence at the column of its key has no step, so below an indicator it should move one column in.',
        );
    }

    /**
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePropertiesOfAScalarValueBehindTheIndicatorCases')]
    public function testDumpWritesThePropertiesOfAScalarValueBehindTheIndicator(
        Anchor $anchor,
        Tag $tag,
        SequenceItemFormat $format,
        array $valueChunks,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, $anchor);
        $reflection->getProperty('tag')->setRawValue($value, $tag);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, $expectedColumn)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'The properties of a scalar should stand between the indicator and the scalar.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: Anchor,
     *     tag: Tag,
     *     format: SequenceItemFormat,
     *     valueChunks: list<string>,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfAScalarValueBehindTheIndicatorCases(): iterable
    {
        yield 'properties in front of the scalar' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withSpacesBetweenProperties(2),
            'valueChunks' => ['x'],
            'expectedColumn' => 9,
            'expectedChunks' => ['-', ' &a  !t', ' x'],
        ];

        yield 'tag in front of the anchor, with a line break behind it' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t')->withIsInFrontOfAnchor(true),
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
            'valueChunks' => ['x'],
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t &a', "\n  x"],
        ];

        yield 'tag on the line below the anchor, which stays where it is without a source' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withLineBreaksBetweenProperties(1),
            'valueChunks' => ['x'],
            'expectedColumn' => 5,
            'expectedChunks' => ['-', " &a\n  !t", ' x'],
        ];

        yield 'empty value' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t')->withIsInFrontOfAnchor(true),
            'format' => new SequenceItemFormat(),
            'valueChunks' => [''],
            'expectedColumn' => 8,
            'expectedChunks' => ['-', ' !t &a'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesABlockCollectionBehindItsPropertiesCases')]
    public function testDumpWritesABlockCollectionBehindItsProperties(
        string $tagName,
        int $expectedIndent,
        array $expectedChunks,
    ): void {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag($tagName));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), $expectedIndent, $expectedIndent)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'A new block collection should start one space behind its properties, and its further lines in that '
                .'column.',
        );
    }

    /**
     * @return iterable<string, array{tagName: string, expectedIndent: int, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesABlockCollectionBehindItsPropertiesCases(): iterable
    {
        yield 'short tag' => [
            'tagName' => '!',
            'expectedIndent' => 6,
            'expectedChunks' => ['  -', ' !', " a: 1\n"],
        ];

        yield 'long tag' => [
            'tagName' => '!!map',
            'expectedIndent' => 10,
            'expectedChunks' => ['  -', ' !!map', " a: 1\n"],
        ];
    }

    public function testDumpMovesATagOnTheLineBelowTheAnchorWithTheSequence(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              - &a
                !t v

            YAML);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, new YamlReference($dataHolder, 3, 17));
        $reflection->getProperty('originalParent')->setValue($sequence, null);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue(
            $item,
            new SequenceItemFormat()->withLineBreaksBetweenProperties(1),
        );
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 3, 17));
        $reflection->getProperty('originalParent')->setValue($item, $sequence);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['    -', " &a\n      !t", ' x'],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 4),
                false,
            ),
            'The tag below the anchor should keep its distance to the "-" when the sequence moves.',
        );
    }

    public function testDumpKeepsTheStepOfACollectionBehindItsProperties(): void
    {
        $dataHolder = new YamlDataHolder("-   &a  b: 1\n");

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, new YamlReference($dataHolder, 0, 13));
        $reflection->getProperty('originalParent')->setValue($sequence, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 0, 13));
        $reflection->getProperty('originalParent')->setValue($item, $sequence);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);

        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 8);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference($dataHolder, 8, 5));
        $reflection->getProperty('originalParent')->setValue($value, $item);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 10, 10)
            ->willReturn(["b: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  -', ' &a', "    b: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'A collection behind its properties should keep the column it had behind its indicator.',
        );
    }

    public function testDumpWritesABlockCollectionOnTheLineBelowItsProperties(): void
    {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder("- &a\n  b: 1\n"), 5, 7),
        );
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 0)
            ->willReturn(["  b: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' &a', "\n  b: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'A collection on the line below its properties should stay there.',
        );
    }

    public function testDumpWritesTheCommentLinesInFrontOfTheIndicator(): void
    {
        $itemComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($itemComment, 'item');
        $reflection->getProperty('indentation')->setRawValue($itemComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $valueComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'value');
        $reflection->getProperty('indentation')->setRawValue($valueComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, $itemComment);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["  # item\n", "  # value\n", '  -', ' x'],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'The comment lines of the item and of its value should stand in front of the indicator.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpLeavesTheCommentsToTheCopyOfAValueThatHoldsThemCases')]
    public function testDumpLeavesTheCommentsToTheCopyOfAValueThatHoldsThem(
        bool $wasChanged,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'own');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($trailingComment, 'end');
        $reflection->getProperty('spacesBefore')->setRawValue($trailingComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($trailingComment, 1);

        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder("-\n  # own\n  v # end\n"), 2, 20),
        );
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlSequenceItem::class));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, $trailingComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('format')->setRawValue(
            $value,
            new StringFormat(),
        );

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue(
            $item,
            new SequenceItemFormat()->withLineBreaksBeforeValue(1),
        );
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'v' : "  # own\n  v # end\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'A copied value that holds its comments should write them itself, and the item should write the others.',
        );
    }

    /**
     * @return iterable<string, array{wasChanged: bool, expectedColumn: int, expectedChunks: list<string>}>
     */
    public static function provideDumpLeavesTheCommentsToTheCopyOfAValueThatHoldsThemCases(): iterable
    {
        yield 'copied value' => [
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['-', "\n  # own\n  v # end\n"],
        ];

        yield 'regenerated value' => [
            'wasChanged' => true,
            'expectedColumn' => 2,
            'expectedChunks' => ["  # own\n", '-', "\n  v", ' # end'],
        ];
    }

    public function testDumpWritesTheBlankLinesInFrontOfTheItem(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat()->withBlankLinesBefore(2));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n\n", '  -'],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'The blank lines in front of the item should be written back.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheWhitespaceInFrontOfThePropertiesCases')]
    public function testDumpWritesTheWhitespaceInFrontOfTheProperties(
        SequenceItemFormat $format,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, $expectedColumn)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'The properties should stand where the whitespace behind the indicator puts them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: SequenceItemFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheWhitespaceInFrontOfThePropertiesCases(): iterable
    {
        yield 'spaces behind the indicator' => [
            'format' => new SequenceItemFormat()->withSpacesBeforeProperties(3),
            'expectedColumn' => 7,
            'expectedChunks' => ['-', '   !t', ' x'],
        ];

        yield 'line below the indicator' => [
            'format' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
            'expectedColumn' => 5,
            'expectedChunks' => ['-', "\n  !t", ' x'],
        ];

        yield 'no space on record' => [
            'format' => new SequenceItemFormat()->withSpacesBeforeProperties(0),
            'expectedColumn' => 5,
            'expectedChunks' => ['-', ' !t', ' x'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpMovesTheItemBelowAnotherIndicatorForItsBlankLinesAndCommentLinesCases')]
    public function testDumpMovesTheItemBelowAnotherIndicatorForItsBlankLinesAndCommentLines(
        int $blankLinesBefore,
        bool $hasItemComment,
        bool $hasValueComment,
        array $expectedChunks,
    ): void {
        $itemComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($itemComment, 'item');
        $reflection->getProperty('indentation')->setRawValue($itemComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $valueComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'value');
        $reflection->getProperty('indentation')->setRawValue($valueComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $hasValueComment ? $valueComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat()
            ->withBlankLinesBefore($blankLinesBefore));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, $hasItemComment ? $itemComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, new DumpOptions(), 2, 2),
                false,
            ),
            'Behind another indicator, the blank lines and the comment lines should start the item on the next line.',
        );
    }

    /**
     * @return iterable<string, array{
     *     blankLinesBefore: int,
     *     hasItemComment: bool,
     *     hasValueComment: bool,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpMovesTheItemBelowAnotherIndicatorForItsBlankLinesAndCommentLinesCases(): iterable
    {
        yield 'blank lines' => [
            'blankLinesBefore' => 1,
            'hasItemComment' => false,
            'hasValueComment' => false,
            'expectedChunks' => ["\n", "\n", '  -'],
        ];

        yield 'comment lines of the item' => [
            'blankLinesBefore' => 0,
            'hasItemComment' => true,
            'hasValueComment' => false,
            'expectedChunks' => ["\n", "  # item\n", '  -'],
        ];

        yield 'comment lines of the value' => [
            'blankLinesBefore' => 0,
            'hasItemComment' => false,
            'hasValueComment' => true,
            'expectedChunks' => ["\n", "  # value\n", '  -'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentBehindTheValueCases')]
    public function testDumpWritesTheTrailingCommentBehindTheValue(
        ?Anchor $anchor,
        SequenceItemFormat $format,
        string $valueChunk,
        array $expectedChunks,
    ): void {
        $valueComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $nullFormat = $this->createStub(NullFormat::class);
        new \ReflectionProperty(NullFormat::class, 'type')->setValue($nullFormat, NullType::TILDE);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, $anchor);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));
        $reflection->getProperty('format')->setRawValue($value, $nullFormat);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn([$valueChunk]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'The trailing comment should follow the value, and each further line should start with its \'#\' sign '
                .'below the first one.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: ?Anchor,
     *     format: SequenceItemFormat,
     *     valueChunk: string,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheTrailingCommentBehindTheValueCases(): iterable
    {
        yield 'tag on the line below the anchor' => [
            'anchor' => new Anchor('a'),
            'format' => new SequenceItemFormat()->withLineBreaksBetweenProperties(1),
            'valueChunk' => 'x',
            'expectedChunks' => ['  -', " &a\n    !t", ' x', "  # c\n          # d"],
        ];

        yield 'value spanning lines' => [
            'anchor' => null,
            'format' => new SequenceItemFormat(),
            'valueChunk' => "x\n    yz",
            'expectedChunks' => ['  -', ' !t', " x\n    yz", "  # c\n        # d"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfAnEmptyValueWhereItsFormatRecordsItCases')]
    public function testDumpWritesTheCommentOfAnEmptyValueWhereItsFormatRecordsIt(
        ?Tag $tag,
        SequenceItemFormat $format,
        array $expectedChunks,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $nullFormat = $this->createStub(NullFormat::class);
        new \ReflectionProperty(NullFormat::class, 'type')->setValue($nullFormat, NullType::EMPTY);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);
        $reflection->getProperty('format')->setRawValue($value, $nullFormat);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'The comment of an empty value should stand behind the "-" or behind the tag, as the format records.',
        );
    }

    /**
     * @return iterable<string, array{tag: ?Tag, format: SequenceItemFormat, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfAnEmptyValueWhereItsFormatRecordsItCases(): iterable
    {
        yield 'without properties' => [
            'tag' => null,
            'format' => new SequenceItemFormat()->withIsValueTrailingCommentBehindIndicator(true),
            'expectedChunks' => ['-', ' # c'],
        ];

        yield 'behind the tag on the line of the indicator' => [
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withIsValueTrailingCommentBehindIndicator(true),
            'expectedChunks' => ['-', ' !t', ' # c'],
        ];

        yield 'behind the indicator above the tag' => [
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindIndicator(true),
            'expectedChunks' => ['-', ' # c', "\n  !t"],
        ];

        yield 'behind the tag below the indicator' => [
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
            'expectedChunks' => ['-', "\n  !t", ' # c'],
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $nodeClass
     */
    #[DataProvider('provideDumpLeavesTheTrailingCommentOfABlockScalarToItCases')]
    public function testDumpLeavesTheTrailingCommentOfABlockScalarToIt(string $nodeClass, object $format): void
    {
        $valueComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub($nodeClass);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['|', "\n  x"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' |', "\n  x"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'The comment behind the header of a block scalar should be left to the scalar.',
        );
    }

    /**
     * @return iterable<string, array{nodeClass: class-string<YamlNode<mixed>>, format: object}>
     */
    public static function provideDumpLeavesTheTrailingCommentOfABlockScalarToItCases(): iterable
    {
        yield 'string' => [
            'nodeClass' => YamlString::class,
            'format' => new StringFormat()->asLiteral()->withChomping(ChompingIndicator::CLIP)->withBodyIndentation(2),
        ];

        yield 'number below its tag' => [
            'nodeClass' => YamlNumber::class,
            'format' => new NumberFormat()->asFloat()->withBlockScalar(new StringFormat()->asLiteral()),
        ];
    }

    public function testDumpStartsANewBlockCollectionBelowItsTrailingComment(): void
    {
        $valueComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 0)
            ->willReturn(["    a: 1\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['  -', ' !t', " # c\n       # d", "\n    a: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'A comment behind the indicator ends the line, so a block collection should start on the next one.',
        );
    }

    public function testDumpStartsARegeneratedScalarBelowTheTrailingCommentOfTheItem(): void
    {
        $itemComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($itemComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($itemComment, 3);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, $itemComment);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 4)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['  -', '   # c', "\n    x"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'A comment behind the indicator ends the line, so the scalar should start on the next one.',
        );
    }

    /**
     * @param null|list<string> $sourceLines
     * @param list<string>      $valueChunks
     * @param list<string>      $expectedChunks
     */
    #[DataProvider('provideDumpWritesEachGapOfTheItemCases')]
    public function testDumpWritesEachGapOfTheItem(
        SequenceItemFormat $format,
        bool $hasAnchor,
        bool $hasTag,
        bool $hasValueComment,
        ?array $sourceLines,
        array $valueChunks,
        int $expectedValueColumn,
        array $expectedChunks,
    ): void {
        $valueComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'v');
        $reflection->getProperty('indentation')->setRawValue($valueComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $yaml = null;
        if ($sourceLines !== null) {
            $yaml = $this->createStub(YamlReference::class);
            new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
            $yaml->method('lines')->willReturn($sourceLines);
        }

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, $hasValueComment ? $valueComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, $hasAnchor ? new Anchor('a') : null);
        $reflection->getProperty('tag')->setRawValue($value, $hasTag ? new Tag('!t') : null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, $format);
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions(), 2),
                false,
            ),
            'Each gap of the item should be written from its format, with the spacing YAML needs.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: SequenceItemFormat,
     *     hasAnchor: bool,
     *     hasTag: bool,
     *     hasValueComment: bool,
     *     sourceLines: null|list<string>,
     *     valueChunks: list<string>,
     *     expectedValueColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesEachGapOfTheItemCases(): iterable
    {
        $case = [
            'format' => new SequenceItemFormat(),
            'hasAnchor' => false,
            'hasTag' => false,
            'hasValueComment' => false,
            'sourceLines' => null,
            'valueChunks' => ['1'],
        ];
        $commentBelowTheIndicator = [
            ...$case,
            'format' => new SequenceItemFormat()
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'hasValueComment' => true,
            'expectedValueColumn' => 4,
            'expectedChunks' => ['  -', "\n    # v\n", '    1'],
        ];

        yield 'anchor and tag with the usual spacing' => [
            ...$case,
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 10,
            'expectedChunks' => ['  -', ' &a !t', ' 1'],
        ];

        yield 'anchor and tag with fewer spaces than YAML needs' => [
            ...$case,
            'format' => new SequenceItemFormat()->withSpacesBetweenProperties(0)->withSpacesBeforeValue(0),
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 10,
            'expectedChunks' => ['  -', ' &a !t', ' 1'],
        ];

        yield 'value below the indicator at the spaces on record' => [
            ...$case,
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1)->withSpacesBeforeValue(4),
            'expectedValueColumn' => 6,
            'expectedChunks' => ['  -', "\n      1"],
        ];

        yield 'comment line behind the tag on its line' => [
            ...$case,
            'format' => new SequenceItemFormat()
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'hasTag' => true,
            'hasValueComment' => true,
            'expectedValueColumn' => 6,
            'expectedChunks' => ['  -', ' !t', "       # v\n", '      1'],
        ];

        yield 'comment line below the indicator in front of the properties' => $commentBelowTheIndicator;

        yield 'comment line below the indicator behind the properties' => [
            ...$commentBelowTheIndicator,
            'format' => new SequenceItemFormat()->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'comment line in front of the indicator' => [
            ...$commentBelowTheIndicator,
            'format' => new SequenceItemFormat(),
            'expectedValueColumn' => 4,
            'expectedChunks' => ["  # v\n", '  -', ' 1'],
        ];

        yield 'no comment line with a placement behind the properties' => [
            ...$case,
            'format' => new SequenceItemFormat()->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedValueColumn' => 4,
            'expectedChunks' => ['  -', ' 1'],
        ];

        yield 'tag with fewer spaces in front of the value than YAML needs' => [
            ...$case,
            'format' => new SequenceItemFormat()->withSpacesBeforeValue(0),
            'hasTag' => true,
            'expectedValueColumn' => 7,
            'expectedChunks' => ['  -', ' !t', ' 1'],
        ];

        yield 'tag with spaces in front of the value' => [
            ...$case,
            'format' => new SequenceItemFormat()->withSpacesBeforeValue(3),
            'hasTag' => true,
            'expectedValueColumn' => 9,
            'expectedChunks' => ['  -', ' !t', '   1'],
        ];

        yield 'comment line below the indicator, left of the first column' => [
            ...$commentBelowTheIndicator,
            'format' => new SequenceItemFormat()
                ->withSpacesBeforeValue(-10)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedValueColumn' => 0,
            'expectedChunks' => ['  -', "\n# v\n", '1'],
        ];

        yield 'copied value that holds its comment line, from outside an entry' => [
            ...$commentBelowTheIndicator,
            'sourceLines' => ["# v\n", '    1'],
            'valueChunks' => ["# v\n    1"],
            'expectedChunks' => ['  -', "\n    # v\n    1"],
        ];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $item = $this->createStub(YamlSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($item, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlSequenceItemDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlSequenceItemDumper()->dump($item, new DumpOptions()), false);
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentLinesOfTheValueBehindTheIndicatorCases')]
    public function testDumpWritesTheCommentLinesOfTheValueBehindTheIndicator(
        ?Tag $tag,
        bool $isAtLineStart,
        int $indentation,
        SequenceItemFormat $format,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('isAtLineStart')->setRawValue($lineComment, $isAtLineStart);
        $reflection->getProperty('indentation')->setRawValue($lineComment, $indentation);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);

        $entry = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue($entry, $format);
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, null);
        $entry->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, $expectedColumn)
            ->willReturn(['v'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'The comment lines of the value should stand where its format records them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     tag: ?Tag,
     *     isAtLineStart: bool,
     *     indentation: int,
     *     format: SequenceItemFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesOfTheValueBehindTheIndicatorCases(): iterable
    {
        yield 'below the indicator' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  # c\n", '  v'],
        ];

        yield 'below the indicator with an indentation on record' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  # c\n", '  v'],
        ];

        yield 'behind the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t', " # c\n", '  v'],
        ];

        yield 'behind a tag without whitespace on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t', " # c\n", '  v'],
        ];

        yield 'below the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => -2,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 4,
            'expectedChunks' => ['-', ' !t', "\n  # c\n", '    v'],
        ];

        yield 'below the indicator without a line break or an indentation on record' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  # c\n", '  v'],
        ];

        yield 'above the tag below the indicator' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  # c\n", '  !t', "\n  v"],
        ];

        yield 'above the tag without a line break on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  # c\n", '  !t', "\n  v"],
        ];

        yield 'above a tag that was removed' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  # c\n", '  v'],
        ];

        yield 'in front of the indicator' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new SequenceItemFormat(),
            'expectedColumn' => 2,
            'expectedChunks' => ["# c\n", '-', ' v'],
        ];
    }

    public function testDumpWritesTheCommentAboveTheTagOfACopiedCollectionThatOpensWithAComment(): void
    {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $collectionFormat = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($collectionFormat, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder("-\n  # c\n  !t\n  # d\n  a: 1\n"), 13, 13),
        );
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlSequenceItem::class));
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $collectionFormat);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat()
            ->withLineBreaksBeforeProperties(1)
            ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(["  # d\n  a: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['-', "\n  # c\n", '  !t', "\n  # d\n  a: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'The comment above the tag is not in the source of the copied value, so the item should write it.',
        );
    }

    public function testDumpWritesTheCommentLinesOfABlockCollectionInFrontOfTheIndicator(): void
    {
        $lineComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($lineComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($lineComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $collectionFormat = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($collectionFormat, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $collectionFormat);

        $entry = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue(
            $entry,
            new SequenceItemFormat()->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        );
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, null);
        $entry->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())->method('dump')->willReturn(['a: 1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["# c\n", '-', ' a: 1'],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'The comment lines of a block collection should stand in front of the "-".',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlString> $valueClass
     * @param list<string>                         $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentBehindTheIndicatorWhereItsFormatRecordsItCases')]
    public function testDumpWritesTheCommentBehindTheIndicatorWhereItsFormatRecordsIt(
        string $valueClass,
        Tag $tag,
        SequenceItemFormat $format,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $isBlockCollection = $valueClass === YamlMapping::class;

        $value = $this->createStub($valueClass);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $isBlockCollection ? $comment : null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);
        if ($isBlockCollection) {
            $collectionFormat = $this->createStub(BlockCollectionFormat::class);
            new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($collectionFormat, 2);
            $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
            $reflection->getProperty('format')->setRawValue($value, $collectionFormat);
        }

        $entry = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue($entry, $format);
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, $isBlockCollection ? null : $comment);
        $entry->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), $isBlockCollection ? 2 : 0, $expectedColumn)
            ->willReturn([$isBlockCollection ? '  a: 1' : 'v'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'The comment should stand in front of properties on a line below, and behind properties on its line.',
        );
    }

    /**
     * @return iterable<string, array{
     *     valueClass: class-string<YamlMapping|YamlString>,
     *     tag: Tag,
     *     format: SequenceItemFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentBehindTheIndicatorWhereItsFormatRecordsItCases(): iterable
    {
        yield 'in front of the tag of a block collection below' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindIndicator(true),
            'expectedColumn' => 0,
            'expectedChunks' => ['-', ' # c', "\n  !t", "\n  a: 1"],
        ];

        yield 'behind the tag of a block collection below' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
            'expectedColumn' => 0,
            'expectedChunks' => ['-', "\n  !t", ' # c', "\n  a: 1"],
        ];

        yield 'behind the tag of a block collection' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat(),
            'expectedColumn' => 0,
            'expectedChunks' => ['-', ' !t', ' # c', "\n  a: 1"],
        ];

        yield 'behind the tag of a block collection on the "-" line, with the comment on record behind the "-"' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withIsValueTrailingCommentBehindIndicator(true),
            'expectedColumn' => 0,
            'expectedChunks' => ['-', ' !t', ' # c', "\n  a: 1"],
        ];

        yield 'behind the tag of a scalar' => [
            'valueClass' => YamlString::class,
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat(),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t', ' # c', "\n  v"],
        ];

        yield 'in front of the tag of a scalar below' => [
            'valueClass' => YamlString::class,
            'tag' => new Tag('!t'),
            'format' => new SequenceItemFormat()->withLineBreaksBeforeProperties(1),
            'expectedColumn' => 5,
            'expectedChunks' => ['-', ' # c', "\n  !t", ' v'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAScalarBelowItsPropertiesOrItsCommentCases')]
    public function testDumpWritesAScalarBelowItsPropertiesOrItsComment(
        ?Tag $tag,
        bool $hasComment,
        SequenceItemFormat $format,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $comment = null;
        if ($hasComment) {
            $comment = $this->createStub(TrailingComment::class);
            $reflection = new \ReflectionClass(TrailingComment::class);
            $reflection->getProperty('text')->setRawValue($comment, 'c');
            $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
            $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);
        }

        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);

        $entry = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue($entry, $format);
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, $comment);
        $entry->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, $expectedColumn)
            ->willReturn(['v'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'A scalar should start at the line and the indentation its format records.',
        );
    }

    /**
     * @return iterable<string, array{
     *     tag: ?Tag,
     *     hasComment: bool,
     *     format: SequenceItemFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesAScalarBelowItsPropertiesOrItsCommentCases(): iterable
    {
        yield 'below its tag and a blank line' => [
            'tag' => new Tag('!t'),
            'hasComment' => false,
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(2),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t', "\n\n  v"],
        ];

        yield 'below its tag with spaces behind its line break' => [
            'tag' => new Tag('!t'),
            'hasComment' => false,
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(2),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t', "\n\n  v"],
        ];

        yield 'below the comment behind the indicator without a line break on record' => [
            'tag' => null,
            'hasComment' => true,
            'format' => new SequenceItemFormat(),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' # c', "\n  v"],
        ];

        yield 'below its tag at the usual column' => [
            'tag' => new Tag('!t'),
            'hasComment' => false,
            'format' => new SequenceItemFormat()->withLineBreaksBeforeValue(1),
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' !t', "\n  v"],
        ];

        yield 'below the comment behind the indicator' => [
            'tag' => null,
            'hasComment' => true,
            'format' => new SequenceItemFormat()
                ->withLineBreaksBeforeValue(2)
                ->withSpacesBeforeValue(5),
            'expectedColumn' => 5,
            'expectedChunks' => ['-', ' # c', "\n\n     v"],
        ];
    }

    public function testDumpKeepsABlockCollectionFromALineBelowThereBehindTheCommentOfItsTag(): void
    {
        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $collectionFormat = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($collectionFormat, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder("- !t # c\n  a: 1\n"), 9, 7),
        );
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $collectionFormat);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat());
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('parent')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 0)
            ->willReturn(['  a: 1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' !t', ' # c', "\n  a: 1"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, new DumpOptions()),
                false,
            ),
            'A block collection from a line below its tag should stay on that line, below the comment of the tag.',
        );
    }
}
