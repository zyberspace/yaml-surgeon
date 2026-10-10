<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\ChompingIndicator;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\SequenceItemFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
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
#[UsesClass(StringFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(SequenceItemFormat::class)]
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  - 1 # c\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('originalParent')->setValue($item, null);
        $reflection->getProperty('wasChanged')->setValue($item, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $forceRecreate, LineBreak::LF, 0, 2)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' x'],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, $forceRecreate),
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
        yield 'changed' => ['forceRecreate' => false, 'wasChanged' => true];

        yield 'forced' => ['forceRecreate' => true, 'wasChanged' => false];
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::CRLF, 2, 4)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, false, LineBreak::CRLF, 2, $column),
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
        string $whitespaceAfterIndicator,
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', $whitespaceAfterIndicator));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $forceRecreate, LineBreak::LF, 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'v' : "  v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, $forceRecreate),
                false,
            ),
            'A value should start on the line the format records, unless it is a copy that can not move there.',
        );
    }

    /**
     * @return iterable<string, array{
     *     whitespaceAfterIndicator: string,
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
            'whitespaceAfterIndicator' => "\n  ",
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['-', "\n  v\n"],
        ];

        yield 'copied from below an indicator' => [
            'whitespaceAfterIndicator' => "\n  ",
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['-', "\n  v\n"],
        ];

        yield 'copied from the root of a document' => [
            'whitespaceAfterIndicator' => "\n  ",
            'valueParentClass' => YamlDocument::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' v'],
        ];

        yield 'copied from below an indicator to behind the indicator' => [
            'whitespaceAfterIndicator' => ' ',
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', ' v'],
        ];

        yield 'changed below the indicator' => [
            'whitespaceAfterIndicator' => "\n  ",
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 2,
            'expectedChunks' => ['-', "\n  v"],
        ];

        yield 'forced below the indicator' => [
            'whitespaceAfterIndicator' => "\n\n    ",
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => true,
            'wasChanged' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['-', "\n\n    v"],
        ];

        yield 'changed behind the indicator' => [
            'whitespaceAfterIndicator' => '   ',
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 4,
            'expectedChunks' => ['-', '   v'],
        ];

        yield 'changed behind the indicator without recorded whitespace' => [
            'whitespaceAfterIndicator' => '',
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, 2)
            ->willReturn(["v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', " v\n"],
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'A copied value from behind its indicator should stay behind its indicator.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $valueClass
     */
    #[DataProvider('provideDumpWritesANewBlockCollectionBehindTheIndicatorCases')]
    public function testDumpWritesANewBlockCollectionBehindTheIndicator(string $valueClass): void
    {
        $value = $this->createStub($valueClass);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 4, 4)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  -', " a: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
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
        yield 'mapping' => ['valueClass' => YamlMapping::class];

        yield 'sequence' => ['valueClass' => YamlSequence::class];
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, 2)
            ->willReturn(['[]'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' []'],
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'An empty block collection is written in flow style, which stands behind its indicator.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpKeepsTheStepOfACollectionFromAnotherItemCases')]
    public function testDumpKeepsTheStepOfACollectionFromAnotherItem(
        string $yaml,
        int $sequenceStart,
        int $valueStart,
        string $valueChunk,
        int $expectedIndent,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $dataHolder = new YamlDataHolder($yaml);

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue(
            $sequence,
            new YamlReference($dataHolder, $sequenceStart, \strlen($yaml) - $sequenceStart),
        );
        $reflection->getProperty('originalParent')->setValue($sequence, null);

        $otherItem = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($otherItem);
        $reflection->getProperty('format')->setRawValue($otherItem, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue(
            $otherItem,
            new YamlReference($dataHolder, $sequenceStart, \strlen($yaml) - $sequenceStart),
        );
        $reflection->getProperty('originalParent')->setValue($otherItem, $sequence);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference($dataHolder, $valueStart, \strlen($yaml) - $valueStart),
        );
        $reflection->getProperty('originalParent')->setValue($value, $otherItem);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, $expectedIndent, $expectedColumn)
            ->willReturn([$valueChunk])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
                false,
            ),
            'A regenerated collection should keep the line and the step it had under its item.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     sequenceStart: int,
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
            'sequenceStart' => 3,
            'valueStart' => 9,
            'valueChunk' => "a: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 6,
            'expectedChunks' => ['  -', "   a: 1\n"],
        ];

        yield 'moved from behind the indicator to the line below' => [
            'yaml' => "x:\n  -   a: 1\n",
            'sequenceStart' => 3,
            'valueStart' => 9,
            'valueChunk' => "\n      # c\n      a: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 6,
            'expectedChunks' => ['  -', "\n      # c\n      a: 1\n"],
        ];

        yield 'on the line below the indicator' => [
            'yaml' => "x:\n  -\n      a: 1\n",
            'sequenceStart' => 3,
            'valueStart' => 7,
            'valueChunk' => "a: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 0,
            'expectedChunks' => ['  -', "\na: 1\n"],
        ];

        yield 'blank line on the line below the indicator' => [
            'yaml' => "x:\n  -\n      a: 1\n",
            'sequenceStart' => 3,
            'valueStart' => 7,
            'valueChunk' => "\na: 1\n",
            'expectedIndent' => 6,
            'expectedColumn' => 0,
            'expectedChunks' => ['  -', "\n\na: 1\n"],
        ];
    }

    public function testDumpGivesACollectionMovedFromADocumentTheDefaultStep(): void
    {
        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("a: 1\n"), 0, 5));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlDocument::class));
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 2, 0)
            ->willReturn(["  a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', "\n  a: 1\n"],
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'A root collection has no step of its own, so it should get the default of two columns.',
        );
    }

    public function testDumpMovesASequenceFromTheColumnOfItsKeyOneColumnBelowTheIndicator(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            k:
            - a

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 0, 7));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, new YamlReference($dataHolder, 0, 7));
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);

        $value = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference($dataHolder, 3, 4));
        $reflection->getProperty('originalParent')->setValue($value, $pair);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 1, 0)
            ->willReturn([" - a\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', "\n - a\n"],
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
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
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t', ' ', 9));

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, $expectedColumn)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'The properties of a scalar should stand between the indicator and the scalar.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: Anchor,
     *     valueChunks: list<string>,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfAScalarValueBehindTheIndicatorCases(): iterable
    {
        yield 'properties in front of the scalar' => [
            'anchor' => new Anchor('a', '  ', 2),
            'valueChunks' => ['x'],
            'expectedColumn' => 9,
            'expectedChunks' => ['-', ' &a  !t', ' x'],
        ];

        yield 'tag in front of the anchor, with a line break behind it' => [
            'anchor' => new Anchor('a', "\n", 12),
            'valueChunks' => ['x'],
            'expectedColumn' => 8,
            'expectedChunks' => ['-', ' !t &a', ' x'],
        ];

        yield 'tag on the line below the anchor, which stays where it is without a source' => [
            'anchor' => new Anchor('a', "\n  ", 2),
            'valueChunks' => ['x'],
            'expectedColumn' => 5,
            'expectedChunks' => ['-', " &a\n  !t", ' x'],
        ];

        yield 'empty value' => [
            'anchor' => new Anchor('a', '', 12),
            'valueChunks' => [''],
            'expectedColumn' => 7,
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
        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag($tagName, "\n"));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, $expectedIndent, $expectedIndent)
            ->willReturn(["a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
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
        yield 'short tag' => ['tagName' => '!', 'expectedIndent' => 6, 'expectedChunks' => ['  -', ' !', " a: 1\n"]];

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
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a', "\n    ", 7));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t', ' ', 14));

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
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
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 4),
                false,
            ),
            'A sequence moved from column two to column four should move the tag below the anchor by two columns.',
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 0, 13));
        $reflection->getProperty('originalParent')->setValue($item, $sequence);
        $reflection->getProperty('wasChanged')->setValue($item, true);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference($dataHolder, 8, 5));
        $reflection->getProperty('originalParent')->setValue($value, $item);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a', '  '));
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 10, 10)
            ->willReturn(["b: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  -', ' &a', "    b: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
                false,
            ),
            'A collection behind its properties should keep the column it had behind its indicator.',
        );
    }

    public function testDumpWritesABlockCollectionOnTheLineBelowItsProperties(): void
    {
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
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a', "  \n"));
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 2, 0)
            ->willReturn(["  b: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['-', ' &a', "  \n  b: 1\n"],
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'A collection on the line below its properties should stay there.',
        );
    }

    public function testDumpWritesTheCommentLinesInFrontOfTheIndicator(): void
    {
        $itemComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($itemComment);
        $reflection->getProperty('comment')->setRawValue($itemComment, 'item');
        $reflection->getProperty('spacesBefore')->setRawValue($itemComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $valueComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($valueComment);
        $reflection->getProperty('comment')->setRawValue($valueComment, 'value');
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 2);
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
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
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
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
        $lineComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($lineComment);
        $reflection->getProperty('comment')->setRawValue($lineComment, 'own');
        $reflection->getProperty('spacesBefore')->setRawValue($lineComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($lineComment, 1);

        $trailingComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($trailingComment);
        $reflection->getProperty('comment')->setRawValue($trailingComment, 'end');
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
            new StringFormat(StringType::PLAIN, null, null, null, null, null),
        );

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', "\n  "));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, $expectedColumn)
            ->willReturn([$expectedColumn > 0 ? 'v' : "  # own\n  v # end\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat("\n\n", ' '));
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
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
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
        string $whitespaceAfterIndicator,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t', ' '));

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', $whitespaceAfterIndicator));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, $expectedColumn)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'The properties should stand where the whitespace behind the indicator puts them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     whitespaceAfterIndicator: string,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheWhitespaceInFrontOfThePropertiesCases(): iterable
    {
        yield 'spaces behind the indicator' => [
            'whitespaceAfterIndicator' => '   ',
            'expectedColumn' => 7,
            'expectedChunks' => ['-', '   !t', ' x'],
        ];

        yield 'line below the indicator' => [
            'whitespaceAfterIndicator' => "\n  ",
            'expectedColumn' => 5,
            'expectedChunks' => ['-', "\n  !t", ' x'],
        ];

        yield 'no recorded whitespace' => [
            'whitespaceAfterIndicator' => '',
            'expectedColumn' => 5,
            'expectedChunks' => ['-', ' !t', ' x'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpMovesTheItemBelowAnotherIndicatorForItsBlankLinesAndCommentLinesCases')]
    public function testDumpMovesTheItemBelowAnotherIndicatorForItsBlankLinesAndCommentLines(
        string $blankLinesBefore,
        bool $hasItemComment,
        bool $hasValueComment,
        array $expectedChunks,
    ): void {
        $itemComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($itemComment);
        $reflection->getProperty('comment')->setRawValue($itemComment, 'item');
        $reflection->getProperty('spacesBefore')->setRawValue($itemComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($itemComment, 1);

        $valueComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($valueComment);
        $reflection->getProperty('comment')->setRawValue($valueComment, 'value');
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 2);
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat($blankLinesBefore, ' '));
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
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::CRLF, 2, 2),
                false,
            ),
            'Behind another indicator, the blank lines and the comment lines should start the item on the next line.',
        );
    }

    /**
     * @return iterable<string, array{
     *     blankLinesBefore: string,
     *     hasItemComment: bool,
     *     hasValueComment: bool,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpMovesTheItemBelowAnotherIndicatorForItsBlankLinesAndCommentLinesCases(): iterable
    {
        yield 'blank lines' => [
            'blankLinesBefore' => "\r\n",
            'hasItemComment' => false,
            'hasValueComment' => false,
            'expectedChunks' => ["\r\n", "\r\n", '  -'],
        ];

        yield 'comment lines of the item' => [
            'blankLinesBefore' => '',
            'hasItemComment' => true,
            'hasValueComment' => false,
            'expectedChunks' => ["\r\n", "  # item\r\n", '  -'],
        ];

        yield 'comment lines of the value' => [
            'blankLinesBefore' => '',
            'hasItemComment' => false,
            'hasValueComment' => true,
            'expectedChunks' => ["\r\n", "  # value\r\n", '  -'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentBehindTheValueCases')]
    public function testDumpWritesTheTrailingCommentBehindTheValue(
        ?Anchor $anchor,
        string $valueChunk,
        array $expectedChunks,
    ): void {
        $valueComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($valueComment);
        $reflection->getProperty('comment')->setRawValue($valueComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, $anchor);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t', ' ', 9));

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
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
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
                false,
            ),
            'The trailing comment should follow the value, and each further line should start with its \'#\' sign '
                .'below the first one.',
        );
    }

    /**
     * @return iterable<string, array{anchor: ?Anchor, valueChunk: string, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheTrailingCommentBehindTheValueCases(): iterable
    {
        yield 'tag on the line below the anchor' => [
            'anchor' => new Anchor('a', "\n    ", 2),
            'valueChunk' => 'x',
            'expectedChunks' => ['  -', " &a\n    !t", ' x', "  # c\n          # d"],
        ];

        yield 'value spanning lines' => [
            'anchor' => null,
            'valueChunk' => "x\n    yz",
            'expectedChunks' => ['  -', ' !t', " x\n    yz", "  # c\n        # d"],
        ];
    }

    public function testDumpLeavesTheTrailingCommentOfABlockScalarToIt(): void
    {
        $valueComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($valueComment);
        $reflection->getProperty('comment')->setRawValue($valueComment, 'c');
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('format')->setRawValue(
            $value,
            new StringFormat(StringType::LITERAL, ChompingIndicator::CLIP, null, null, 2, null),
        );

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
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
            iterator_to_array(new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false), false),
            'The comment behind the header of a block scalar should be left to the scalar.',
        );
    }

    public function testDumpStartsANewBlockCollectionBelowItsTrailingComment(): void
    {
        $valueComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($valueComment);
        $reflection->getProperty('comment')->setRawValue($valueComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t', "  \n"));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 4, 0)
            ->willReturn(["    a: 1\n"])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['  -', ' !t', " # c\n       # d", "\n    a: 1\n"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
                false,
            ),
            'A comment behind the indicator ends the line, so a block collection should start on the next one.',
        );
    }

    public function testDumpStartsARegeneratedScalarBelowTheTrailingCommentOfTheItem(): void
    {
        $itemComment = $this->createStub(Comment::class);
        $reflection = new \ReflectionObject($itemComment);
        $reflection->getProperty('comment')->setRawValue($itemComment, 'c');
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
        $reflection->getProperty('format')->setRawValue($item, new SequenceItemFormat('', ' '));
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, $itemComment);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 2, 4)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['  -', '   # c', "\n    x"],
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, false, LineBreak::LF, 2),
                false,
            ),
            'A comment behind the indicator ends the line, so the scalar should start on the next one.',
        );
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $item = $this->createStub(YamlSequenceItem::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($item, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlSequenceItemDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlSequenceItemDumper()->dump($item, false), false);
    }
}
