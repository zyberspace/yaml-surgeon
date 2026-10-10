<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Exception\DumperException;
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
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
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
        $reflection->getProperty('yaml')->setValue($item, $yaml);
        $reflection->getProperty('wasChanged')->setValue($item, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $forceRecreate, LineBreak::LF, 0, true)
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
        bool $isMidLine,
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::CRLF, 2, true)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($item, false, LineBreak::CRLF, 2, $isMidLine),
                false,
            ),
            'A scalar value should be written behind its indicator, with a space in front of its first chunk.',
        );
    }

    /**
     * @return iterable<string, array{isMidLine: bool, valueChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAScalarValueBehindTheIndicatorCases(): iterable
    {
        yield 'at the start of a line' => [
            'isMidLine' => false,
            'valueChunks' => ['x'],
            'expectedChunks' => ['  -', ' x'],
        ];

        yield 'behind another indicator' => [
            'isMidLine' => true,
            'valueChunks' => ['x'],
            'expectedChunks' => ['-', ' x'],
        ];

        yield 'empty value' => [
            'isMidLine' => false,
            'valueChunks' => [''],
            'expectedChunks' => ['  -'],
        ];

        yield 'value in more than one chunk' => [
            'isMidLine' => false,
            'valueChunks' => ['', 'x', 'y'],
            'expectedChunks' => ['  -', ' x', 'y'],
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueParentClass
     * @param list<string>                  $expectedChunks
     */
    #[DataProvider('provideDumpKeepsACopiedValueOnTheLineBelowCases')]
    public function testDumpKeepsACopiedValueOnTheLineBelow(
        string $valueParentClass,
        bool $forceRecreate,
        bool $wasChanged,
        bool $expectedIsMidLine,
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $forceRecreate, LineBreak::LF, 0, $expectedIsMidLine)
            ->willReturn([$expectedIsMidLine ? 'v' : "  v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlSequenceItemDumper()->setNodeDumpers($nodeDumpers)->dump($item, $forceRecreate),
                false,
            ),
            'A copied value keeps the line it was written on, and a regenerated scalar moves behind its indicator.',
        );
    }

    /**
     * @return iterable<string, array{
     *     valueParentClass: class-string<YamlNode<mixed>>,
     *     forceRecreate: bool,
     *     wasChanged: bool,
     *     expectedIsMidLine: bool,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpKeepsACopiedValueOnTheLineBelowCases(): iterable
    {
        yield 'copied from below a key' => [
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedIsMidLine' => false,
            'expectedChunks' => ['-', "\n  v\n"],
        ];

        yield 'copied from below an indicator' => [
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedIsMidLine' => false,
            'expectedChunks' => ['-', "\n  v\n"],
        ];

        yield 'copied from the root of a document' => [
            'valueParentClass' => YamlDocument::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedIsMidLine' => true,
            'expectedChunks' => ['-', ' v'],
        ];

        yield 'changed' => [
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedIsMidLine' => true,
            'expectedChunks' => ['-', ' v'],
        ];

        yield 'forced' => [
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => true,
            'wasChanged' => false,
            'expectedIsMidLine' => true,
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, true)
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 4, true)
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, true)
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
        int $expectedIndent,
        bool $expectedIsMidLine,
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, $expectedIndent, $expectedIsMidLine)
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
            'A regenerated collection should keep the line and the step it had under its item.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     sequenceStart: int,
     *     valueStart: int,
     *     expectedIndent: int,
     *     expectedIsMidLine: bool,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpKeepsTheStepOfACollectionFromAnotherItemCases(): iterable
    {
        yield 'behind the indicator' => [
            'yaml' => "x:\n  -   a: 1\n",
            'sequenceStart' => 3,
            'valueStart' => 9,
            'expectedIndent' => 6,
            'expectedIsMidLine' => true,
            'expectedChunks' => ['  -', "   a: 1\n"],
        ];

        yield 'on the line below the indicator' => [
            'yaml' => "x:\n  -\n      a: 1\n",
            'sequenceStart' => 3,
            'valueStart' => 7,
            'expectedIndent' => 6,
            'expectedIsMidLine' => false,
            'expectedChunks' => ['  -', "\na: 1\n"],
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 2, false)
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 1, false)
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

    #[DataProvider('provideDumpThrowsForBytesTheItemHoldsInFrontOfItsValueCases')]
    public function testDumpThrowsForBytesTheItemHoldsInFrontOfItsValue(string $property, bool $onValue): void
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
        $reflection->getProperty('yaml')->setValue($item, null);
        $reflection->getProperty('lineComment')->setRawValue($item, null);
        $reflection->getProperty('trailingComment')->setRawValue($item, null);
        $item->method(PropertyHook::get('value'))->willReturn($value);

        $holder = $onValue ? $value : $item;
        new \ReflectionObject($holder)->getProperty($property)->setRawValue($holder, match ($property) {
            'anchor' => $this->createStub(Anchor::class),
            'tag' => $this->createStub(Tag::class),
            default => $this->createStub(Comment::class),
        });

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlSequenceItemDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($item, false),
            false,
        );
    }

    /**
     * @return iterable<string, array{property: string, onValue: bool}>
     */
    public static function provideDumpThrowsForBytesTheItemHoldsInFrontOfItsValueCases(): iterable
    {
        yield 'line comment of the item' => ['property' => 'lineComment', 'onValue' => false];

        yield 'trailing comment of the item' => ['property' => 'trailingComment', 'onValue' => false];

        yield 'line comment of the value' => ['property' => 'lineComment', 'onValue' => true];

        yield 'trailing comment of the value' => ['property' => 'trailingComment', 'onValue' => true];

        yield 'anchor of the value' => ['property' => 'anchor', 'onValue' => true];

        yield 'tag of the value' => ['property' => 'tag', 'onValue' => true];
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
