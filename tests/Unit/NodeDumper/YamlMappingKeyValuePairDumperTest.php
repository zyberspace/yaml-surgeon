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
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Format\NumberFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlDocument;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlNumber;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlSequenceItem;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\AbstractMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlMappingKeyValuePairDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(AbstractMappingKeyValuePairDumper::class)]
#[CoversClass(YamlMappingKeyValuePairDumper::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlString::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(NumberFormat::class)]
final class YamlMappingKeyValuePairDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlMappingKeyValuePair::class, new YamlMappingKeyValuePairDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedPairFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["a: 1 # c\n"]);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  a: 1 # c\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'An unchanged pair should be copied from its source, moved to its indentation.',
        );
    }

    #[DataProvider('provideDumpRegeneratesAChangedOrForcedPairCases')]
    public function testDumpRegeneratesAChangedOrForcedPair(bool $forceRecreate, bool $wasChanged): void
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);
        $reflection->getProperty('wasChanged')->setValue($pair, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(forceRecreate: $forceRecreate), 0, 3)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' x'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A changed pair, or any pair in a forced dump, should be regenerated instead of copied.',
        );
    }

    /**
     * @return iterable<string, array{forceRecreate: bool, wasChanged: bool}>
     */
    public static function provideDumpRegeneratesAChangedOrForcedPairCases(): iterable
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
    #[DataProvider('provideDumpWritesAScalarValueBehindTheKeyCases')]
    public function testDumpWritesAScalarValueBehindTheKey(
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 5)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2, $column),
                false,
            ),
            'A scalar value should be written behind its key, with a space in front of its first chunk.',
        );
    }

    /**
     * @return iterable<string, array{column: int, valueChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAScalarValueBehindTheKeyCases(): iterable
    {
        yield 'at the start of a line' => [
            'column' => 0,
            'valueChunks' => ['x'],
            'expectedChunks' => ['  5:', ' x'],
        ];

        yield 'behind an indicator' => [
            'column' => 2,
            'valueChunks' => ['x'],
            'expectedChunks' => ['5:', ' x'],
        ];

        yield 'empty value' => [
            'column' => 0,
            'valueChunks' => [''],
            'expectedChunks' => ['  5:'],
        ];

        yield 'value in more than one chunk' => [
            'column' => 0,
            'valueChunks' => ['', 'x', 'y'],
            'expectedChunks' => ['  5:', ' x', 'y'],
        ];
    }

    /**
     * @param class-string<YamlNode<mixed>> $valueParentClass
     * @param list<string>                  $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheValueOnTheLineItsFormatRecordsCases')]
    public function testDumpWritesTheValueOnTheLineItsFormatRecords(
        MappingKeyValuePairFormat $format,
        string $valueParentClass,
        bool $forceRecreate,
        bool $wasChanged,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("k:\n  v\n"), 3, 4));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub($valueParentClass));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, $format);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A value should start on the line the format records, unless it is a copy that can not move there.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: MappingKeyValuePairFormat,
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
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['5:', "\n  v\n"],
        ];

        yield 'copied from below an indicator' => [
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['5:', "\n  v\n"],
        ];

        yield 'copied from the root of a document to below the key' => [
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlDocument::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  v"],
        ];

        yield 'copied from below a key to behind the key' => [
            'format' => new MappingKeyValuePairFormat(),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedColumn' => 3,
            'expectedChunks' => ['5:', ' v'],
        ];

        yield 'changed below the key' => [
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  v"],
        ];

        yield 'forced below the key' => [
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(2)
                ->withSpacesBeforeValue(4),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => true,
            'wasChanged' => false,
            'expectedColumn' => 4,
            'expectedChunks' => ['5:', "\n\n    v"],
        ];

        yield 'changed behind the key' => [
            'format' => new MappingKeyValuePairFormat()->withSpacesBeforeValue(3),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 5,
            'expectedChunks' => ['5:', '   v'],
        ];

        yield 'changed behind the key without recorded whitespace' => [
            'format' => new MappingKeyValuePairFormat()->withSpacesBeforeValue(0),
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedColumn' => 3,
            'expectedChunks' => ['5:', ' v'],
        ];
    }

    public function testDumpKeepsACopiedValueFromBehindTheKeyThere(): void
    {
        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("k: v\n"), 3, 2));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlMappingKeyValuePair::class));
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 3)
            ->willReturn(["v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', " v\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'A copied value from behind its key should stay behind its key.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $valueClass
     */
    #[DataProvider('provideDumpWritesANewBlockCollectionOnTheLineBelowCases')]
    public function testDumpWritesANewBlockCollectionOnTheLineBelow(string $valueClass): void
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 0)
            ->willReturn(["    a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  5:', "\n    a: 1\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'A new block collection should start on the line below its key, two columns further in.',
        );
    }

    /**
     * @return iterable<string, array{valueClass: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideDumpWritesANewBlockCollectionOnTheLineBelowCases(): iterable
    {
        yield 'mapping' => [
            'valueClass' => YamlMapping::class,
        ];

        yield 'sequence' => [
            'valueClass' => YamlSequence::class,
        ];
    }

    public function testDumpWritesAnEmptyBlockCollectionBehindTheKey(): void
    {
        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, []);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 3)
            ->willReturn(['{}'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' {}'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'An empty block collection is written in flow style, which stands behind its key.',
        );
    }

    public function testDumpKeepsTheStepOfACollectionBelowAKey(): void
    {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 4);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 6, 0)
            ->willReturn(["      a: 2\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  5:', "\n      a: 2\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'A collection four columns below its key should stay four columns below it.',
        );
    }

    #[DataProvider('provideDumpWritesAStringKeyInTheQuotingItsFormatRecordsCases')]
    public function testDumpWritesAStringKeyInTheQuotingItsFormatRecords(string $key, StringType $keyType): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, new MappingKeyValuePairFormat()->withKeyType($keyType));
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn($key);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $keyDumper = $this->createMock(NodeDumperInterface::class);
        $keyDumper->expects($this->once())
            ->method('dump')
            ->with(
                $this->callback(
                    static fn (YamlString $keyNode): bool => $keyNode->data === $key
                        && $keyNode->format->type === $keyType,
                ),
                new DumpOptions(forceRecreate: true),
            )
            ->willReturnCallback(static function (): \Generator {
                yield '<';

                yield 'key>';
            })
        ;

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->exactly(2))
            ->method('getDumper')
            ->willReturnMap([
                [YamlString::class, $keyDumper],
                [$value::class, $valueDumper],
            ])
        ;

        $this->assertSame(
            ['<key>:'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'A string key should be written in the quoting its format records.',
        );
    }

    /**
     * @return iterable<string, array{key: string, keyType: StringType}>
     */
    public static function provideDumpWritesAStringKeyInTheQuotingItsFormatRecordsCases(): iterable
    {
        yield 'plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
        ];

        yield 'single-quoted key' => [
            'key' => 'a',
            'keyType' => StringType::SINGLE_QUOTED,
        ];

        yield 'double-quoted key' => [
            'key' => 'a',
            'keyType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'plain key behind a string tag that would read as a number without it' => [
            'key' => '12',
            'keyType' => StringType::PLAIN,
        ];
    }

    public function testDumpWritesTheTagOfTheKey(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, new MappingKeyValuePairFormat()->withSpacesBeforeKey(2));
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, new Tag('!!str'));
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['  !!str  5:', ' x'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'The tag of the key should stand in front of the key, with the whitespace that followed it.',
        );
    }

    public function testDumpWritesAnAliasAsKey(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $keyAlias = $this->createStub(YamlAlias::class);
        new \ReflectionObject($keyAlias)->getProperty('name')->setRawValue($keyAlias, 'base');

        $pair = $this->createMock(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withSpacesBeforeColon(1),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->expects($this->never())->method(PropertyHook::get('key'));
        $pair->method(PropertyHook::get('keyAlias'))->willReturn($keyAlias);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['*base :', ' x'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'An alias as key should be written as its name, without reading the key it references.',
        );
    }

    /**
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePropertiesOfAScalarValueBehindTheKeyCases')]
    public function testDumpWritesThePropertiesOfAScalarValueBehindTheKey(
        ?Anchor $anchor,
        ?Tag $tag,
        MappingKeyValuePairFormat $format,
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, $format);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The properties of a scalar should stand between the key and the scalar, in the order they were written.',
        );
    }

    /**
     * @return iterable<string, array{
     *     anchor: ?Anchor,
     *     tag: ?Tag,
     *     format: MappingKeyValuePairFormat,
     *     valueChunks: list<string>,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfAScalarValueBehindTheKeyCases(): iterable
    {
        yield 'anchor' => [
            'anchor' => new Anchor('a'),
            'tag' => null,
            'format' => new MappingKeyValuePairFormat(),
            'valueChunks' => ['x'],
            'expectedColumn' => 6,
            'expectedChunks' => ['5:', ' &a', ' x'],
        ];

        yield 'tag' => [
            'anchor' => null,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withSpacesBeforeValue(2),
            'valueChunks' => ['x'],
            'expectedColumn' => 7,
            'expectedChunks' => ['5:', ' !t', '  x'],
        ];

        yield 'anchor written in front of the tag' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat(),
            'valueChunks' => ['x'],
            'expectedColumn' => 9,
            'expectedChunks' => ['5:', ' &a !t', ' x'],
        ];

        yield 'tag written in front of the anchor' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t')->withIsInFrontOfAnchor(true),
            'format' => new MappingKeyValuePairFormat(),
            'valueChunks' => ['x'],
            'expectedColumn' => 9,
            'expectedChunks' => ['5:', ' !t &a', ' x'],
        ];

        yield 'tag on the line below the anchor, which stays where it is without a source' => [
            'anchor' => new Anchor('a'),
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBetweenProperties(1),
            'valueChunks' => ['x'],
            'expectedColumn' => 5,
            'expectedChunks' => ['5:', " &a\n  !t", ' x'],
        ];

        yield 'line break behind the properties in front of a regenerated scalar' => [
            'anchor' => new Anchor('a'),
            'tag' => null,
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
            'valueChunks' => ['x'],
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' &a', "\n  x"],
        ];

        yield 'empty value' => [
            'anchor' => new Anchor('a'),
            'tag' => null,
            'format' => new MappingKeyValuePairFormat(),
            'valueChunks' => [''],
            'expectedColumn' => 6,
            'expectedChunks' => ['5:', ' &a'],
        ];
    }

    public function testDumpMovesATagOnTheLineBelowTheAnchorWithTheMapping(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: &a
                !t v

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 18));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withLineBreaksBetweenProperties(1),
        );
        $reflection->getProperty('yaml')->setValue($pair, new YamlReference($dataHolder, 3, 18));
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);
        $reflection->getProperty('wasChanged')->setValue($pair, true);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['    5:', " &a\n      !t", ' x'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 4),
                false,
            ),
            'The tag below the anchor should keep its distance to the key when the mapping moves.',
        );
    }

    public function testDumpKeepsACopiedValueOnTheLineBelowItsProperties(): void
    {
        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("k: &a\n  v\n"), 6, 4));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlMappingKeyValuePair::class));
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 0)
            ->willReturn(["  v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' &a', "\n  v\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'A copied value on the line below its properties should stay there.',
        );
    }

    #[DataProvider('provideDumpWritesABlockCollectionOnTheLineBelowItsPropertiesCases')]
    public function testDumpWritesABlockCollectionOnTheLineBelowItsProperties(
        MappingKeyValuePairFormat $pairFormat,
    ): void {
        $format = $this->createStub(BlockCollectionFormat::class);
        new \ReflectionProperty(BlockCollectionFormat::class, 'indentation')->setValue($format, 2);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!!map'));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, $pairFormat);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, 0)
            ->willReturn(["  a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' !!map', "\n  a: 1\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions()),
                false,
            ),
            'A block collection should start on the line below its properties.',
        );
    }

    /**
     * @return iterable<string, array{pairFormat: MappingKeyValuePairFormat}>
     */
    public static function provideDumpWritesABlockCollectionOnTheLineBelowItsPropertiesCases(): iterable
    {
        yield 'no line break on record, as the parser records it' => [
            'pairFormat' => new MappingKeyValuePairFormat(),
        ];

        yield 'line break on record' => [
            'pairFormat' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        ];

        yield 'spaces on record for the line of the properties' => [
            'pairFormat' => new MappingKeyValuePairFormat()->withSpacesBeforeValue(4),
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentLinesInFrontOfTheKeyCases')]
    public function testDumpWritesTheCommentLinesInFrontOfTheKey(bool $hasPairComment, array $expectedChunks): void
    {
        $pairComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($pairComment, 'pair');
        $reflection->getProperty('indentation')->setRawValue($pairComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($pairComment, 1);

        $valueComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, "value\n  more");
        $reflection->getProperty('indentation')->setRawValue($valueComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, $hasPairComment ? $pairComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'The comment lines of the pair and of its value should stand in front of the key.',
        );
    }

    /**
     * @return iterable<string, array{hasPairComment: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentLinesInFrontOfTheKeyCases(): iterable
    {
        yield 'comment lines of the pair and of the value' => [
            'hasPairComment' => true,
            'expectedChunks' => ["  # pair\n", "  # value\n  #   more\n", '  5:', ' x'],
        ];

        yield 'comment lines of the value alone' => [
            'hasPairComment' => false,
            'expectedChunks' => ["  # value\n  #   more\n", '  5:', ' x'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpLeavesTheCommentLinesToTheCopyOfAValueThatHoldsThemCases')]
    public function testDumpLeavesTheCommentLinesToTheCopyOfAValueThatHoldsThem(
        bool $wasChanged,
        array $expectedChunks,
    ): void {
        $valueComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'own');
        $reflection->getProperty('indentation')->setRawValue($valueComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder("k:\n  # own\n  v\n"), 3, 14),
        );
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlMappingKeyValuePair::class));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn([$wasChanged ? 'v' : "  # own\n  v\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'A copied value that holds its comment lines should write them itself, and the pair should write the '
                .'others.',
        );
    }

    /**
     * @return iterable<string, array{wasChanged: bool, expectedChunks: list<string>}>
     */
    public static function provideDumpLeavesTheCommentLinesToTheCopyOfAValueThatHoldsThemCases(): iterable
    {
        yield 'copied value' => [
            'wasChanged' => false,
            'expectedChunks' => ['5:', "\n  # own\n  v\n"],
        ];

        yield 'regenerated value' => [
            'wasChanged' => true,
            'expectedChunks' => ["  # own\n", '5:', "\n  v"],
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
            new YamlReference(new YamlDataHolder("k:\n  # c\n  !t\n  # d\n  a: 1\n"), 14, 13),
        );
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlMappingKeyValuePair::class));
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, $lineComment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $collectionFormat);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(["  # d\n  a: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['5:', "\n  # c\n  !t", "\n  # d\n  a: 1\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The comment above the tag is not in the source of the copied value, so the pair should write it.',
        );
    }

    public function testDumpReadsNoSourceOfACopiedValueWithoutCommentLines(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 1);
        $yaml->expects($this->never())->method('lines');

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlMappingKeyValuePair::class));
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['v']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' v'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The pair should write no comment lines for a value that has none.',
        );
    }

    public function testDumpWritesTheBlankLinesInFrontAndTheWhitespaceInFrontOfTheColon(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withBlankLinesBefore(2)->withSpacesBeforeColon(2),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n\n", '  5  :'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'The blank lines in front of the pair and the whitespace in front of the colon should be written back.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheWhitespaceInFrontOfThePropertiesCases')]
    public function testDumpWritesTheWhitespaceInFrontOfTheProperties(
        MappingKeyValuePairFormat $format,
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            $format,
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The properties should stand where the whitespace behind the colon puts them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: MappingKeyValuePairFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheWhitespaceInFrontOfThePropertiesCases(): iterable
    {
        yield 'spaces behind the colon' => [
            'format' => new MappingKeyValuePairFormat()->withSpacesBeforeProperties(3),
            'expectedColumn' => 8,
            'expectedChunks' => ['5:', '   !t', ' x'],
        ];

        yield 'line below the key' => [
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeProperties(1),
            'expectedColumn' => 5,
            'expectedChunks' => ['5:', "\n  !t", ' x'],
        ];

        yield 'no space on record' => [
            'format' => new MappingKeyValuePairFormat()->withSpacesBeforeProperties(0),
            'expectedColumn' => 6,
            'expectedChunks' => ['5:', ' !t', ' x'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpMovesThePairBelowAnIndicatorForItsBlankLinesAndCommentLinesCases')]
    public function testDumpMovesThePairBelowAnIndicatorForItsBlankLinesAndCommentLines(
        int $blankLinesBefore,
        bool $hasPairComment,
        bool $hasValueComment,
        array $expectedChunks,
    ): void {
        $pairComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($pairComment, 'pair');
        $reflection->getProperty('indentation')->setRawValue($pairComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($pairComment, 1);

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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withBlankLinesBefore($blankLinesBefore),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, $hasPairComment ? $pairComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2, 2),
                false,
            ),
            'Behind an indicator, the blank lines and the comment lines should start the pair on the next line.',
        );
    }

    /**
     * @return iterable<string, array{
     *     blankLinesBefore: int,
     *     hasPairComment: bool,
     *     hasValueComment: bool,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpMovesThePairBelowAnIndicatorForItsBlankLinesAndCommentLinesCases(): iterable
    {
        yield 'blank lines' => [
            'blankLinesBefore' => 1,
            'hasPairComment' => false,
            'hasValueComment' => false,
            'expectedChunks' => ["\n", "\n", '  5:'],
        ];

        yield 'comment lines of the pair' => [
            'blankLinesBefore' => 0,
            'hasPairComment' => true,
            'hasValueComment' => false,
            'expectedChunks' => ["\n", "  # pair\n", '  5:'],
        ];

        yield 'comment lines of the value' => [
            'blankLinesBefore' => 0,
            'hasPairComment' => false,
            'hasValueComment' => true,
            'expectedChunks' => ["\n", "  # value\n", '  5:'],
        ];
    }

    /**
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheTrailingCommentBehindTheValueCases')]
    public function testDumpWritesTheTrailingCommentBehindTheValue(
        string $text,
        NullType $nullType,
        array $valueChunks,
        array $expectedChunks,
    ): void {
        $valueComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, $text);
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 2);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, 1);

        $nullFormat = $this->createStub(NullFormat::class);
        new \ReflectionProperty(NullFormat::class, 'type')->setValue($nullFormat, $nullType);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('format')->setRawValue($value, $nullFormat);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn($valueChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'The trailing comment should follow the value, and each further line should start with its \'#\' sign '
                .'below the first one.',
        );
    }

    /**
     * @return iterable<string, array{
     *     text: string,
     *     nullType: NullType,
     *     valueChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheTrailingCommentBehindTheValueCases(): iterable
    {
        yield 'comment on one line' => [
            'text' => 'c',
            'nullType' => NullType::TILDE,
            'valueChunks' => ['x'],
            'expectedChunks' => ['  5:', ' x', '  # c'],
        ];

        yield 'comment spanning lines' => [
            'text' => "c\nd",
            'nullType' => NullType::TILDE,
            'valueChunks' => ['x'],
            'expectedChunks' => ['  5:', ' x', "  # c\n        # d"],
        ];

        yield 'value spanning lines' => [
            'text' => "c\nd",
            'nullType' => NullType::TILDE,
            'valueChunks' => ["x\n\n    yz"],
            'expectedChunks' => ['  5:', " x\n\n    yz", "  # c\n        # d"],
        ];

        yield 'empty value' => [
            'text' => "c\nd",
            'nullType' => NullType::EMPTY,
            'valueChunks' => [''],
            'expectedChunks' => ['  5:', "  # c\n      # d"],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfAnEmptyValueWhereItsFormatRecordsItCases')]
    public function testDumpWritesTheCommentOfAnEmptyValueWhereItsFormatRecordsIt(
        ?Tag $tag,
        MappingKeyValuePairFormat $format,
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, $format);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The comment of an empty value should stand behind the key or behind the tag, as the format records.',
        );
    }

    /**
     * @return iterable<string, array{tag: ?Tag, format: MappingKeyValuePairFormat, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfAnEmptyValueWhereItsFormatRecordsItCases(): iterable
    {
        yield 'without properties' => [
            'tag' => null,
            'format' => new MappingKeyValuePairFormat()->withIsValueTrailingCommentBehindKey(true),
            'expectedChunks' => ['5:', ' # c'],
        ];

        yield 'behind the tag on the line of the key' => [
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withIsValueTrailingCommentBehindKey(true),
            'expectedChunks' => ['5:', ' !t', ' # c'],
        ];

        yield 'behind the key above the tag' => [
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindKey(true),
            'expectedChunks' => ['5:', ' # c', "\n  !t"],
        ];

        yield 'behind the tag below the key' => [
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeProperties(1),
            'expectedChunks' => ['5:', "\n  !t", ' # c'],
        ];
    }

    #[DataProvider('provideDumpWritesTheTrailingCommentOfACopiedValueOnlyWhenItsSourceLacksItCases')]
    public function testDumpWritesTheTrailingCommentOfACopiedValueOnlyWhenItsSourceLacksIt(
        string $yaml,
        string $text,
        int $leadingSpaces,
        bool $forceRecreate,
        bool $wasChanged,
        bool $expectedComment,
    ): void {
        $valueComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, $text);
        $reflection->getProperty('spacesBefore')->setRawValue($valueComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($valueComment, $leadingSpaces);

        $nullFormat = $this->createStub(NullFormat::class);
        new \ReflectionProperty(NullFormat::class, 'type')->setValue($nullFormat, NullType::TILDE);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder($yaml), 0, \strlen($yaml)),
        );
        $reflection->getProperty('originalParent')->setValue($value, null);
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $valueComment);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('format')->setRawValue($value, $nullFormat);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['v']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedComment ? ['5:', ' v', ' #'.str_repeat(' ', $leadingSpaces).$text] : ['5:', ' v'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A copied value that holds its trailing comment should write it itself.',
        );
    }

    /**
     * @return iterable<string, array{
     *     yaml: string,
     *     text: string,
     *     leadingSpaces: int,
     *     forceRecreate: bool,
     *     wasChanged: bool,
     *     expectedComment: bool,
     * }>
     */
    public static function provideDumpWritesTheTrailingCommentOfACopiedValueOnlyWhenItsSourceLacksItCases(): iterable
    {
        yield 'held by the source' => [
            'yaml' => "v # c\n",
            'text' => 'c',
            'leadingSpaces' => 1,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedComment' => false,
        ];

        yield 'held over two lines' => [
            'yaml' => "v # c\n  # d\n",
            'text' => "c\nd",
            'leadingSpaces' => 1,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedComment' => false,
        ];

        yield 'empty comment held by the source' => [
            'yaml' => "v #\n",
            'text' => '',
            'leadingSpaces' => 0,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedComment' => false,
        ];

        yield 'source without the comment' => [
            'yaml' => 'v',
            'text' => 'c',
            'leadingSpaces' => 1,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedComment' => true,
        ];

        yield '\'#\' sign glued to the source' => [
            'yaml' => 'v#c',
            'text' => 'c',
            'leadingSpaces' => 0,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedComment' => true,
        ];

        yield 'changed value' => [
            'yaml' => "v # c\n",
            'text' => 'c',
            'leadingSpaces' => 1,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedComment' => true,
        ];

        yield 'forced dump' => [
            'yaml' => "v # c\n",
            'text' => 'c',
            'leadingSpaces' => 1,
            'forceRecreate' => true,
            'wasChanged' => false,
            'expectedComment' => true,
        ];
    }

    public function testDumpWritesTheTrailingCommentOfAStringThatIsNoBlockScalar(): void
    {
        $valueComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($valueComment, 'c');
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
            new StringFormat(),
        );

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' x', ' # c'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'A string that is no block scalar should get its trailing comment from the pair.',
        );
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['>', "\n  x"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' >', "\n  x"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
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
            'format' => new StringFormat()->asFolded()->withChomping(ChompingIndicator::CLIP)->withBodyIndentation(2),
        ];

        yield 'number below its tag' => [
            'nodeClass' => YamlNumber::class,
            'format' => new NumberFormat()->asFloat()->withBlockScalar(new StringFormat()->asFolded()),
        ];
    }

    public function testDumpWritesTheTrailingCommentOfABlockCollectionBehindTheKey(): void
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
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);
        $reflection->getProperty('format')->setRawValue($value, $format);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat()->withLineBreaksBetweenProperties(1),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(["  a: 1\n"]);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['5:', " &a\n  !t", " # c\n     # d", "\n  a: 1\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'A block collection holds the comment behind the key, so the pair should write it behind the properties.',
        );
    }

    #[DataProvider('provideDumpStartsTheValueBelowTheTrailingCommentOfThePairCases')]
    public function testDumpStartsTheValueBelowTheTrailingCommentOfThePair(
        bool $wasChanged,
        int $expectedColumn,
        string $expectedSeparator,
    ): void {
        $pairComment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($pairComment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($pairComment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($pairComment, 1);

        $value = $this->createStub(YamlString::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue(
            $value,
            new YamlReference(new YamlDataHolder("k: # c\n    v\n"), 7, 6),
        );
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub(YamlMappingKeyValuePair::class));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, new Anchor('a'));
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new MappingKeyValuePairFormat(),
        );
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, $pairComment);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 2, $expectedColumn)
            ->willReturn(['v'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ['  5:', ' &a', " # c\n        # d", $expectedSeparator.'v'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'A comment behind the key ends the line, so the value should start on the next one.',
        );
    }

    /**
     * @return iterable<string, array{
     *     wasChanged: bool,
     *     expectedColumn: int,
     *     expectedSeparator: string,
     * }>
     */
    public static function provideDumpStartsTheValueBelowTheTrailingCommentOfThePairCases(): iterable
    {
        yield 'copied value' => [
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedSeparator' => "\n",
        ];

        yield 'regenerated value' => [
            'wasChanged' => true,
            'expectedColumn' => 4,
            'expectedSeparator' => "\n    ",
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentLinesOfTheValueBehindTheKeyCases')]
    public function testDumpWritesTheCommentLinesOfTheValueBehindTheKey(
        ?Tag $tag,
        bool $isAtLineStart,
        int $indentation,
        MappingKeyValuePairFormat $format,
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

        $entry = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue($entry, $format);
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, null);
        $reflection->getProperty('keyTag')->setRawValue($entry, null);
        $entry->method(PropertyHook::get('key'))->willReturn(5);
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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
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
     *     format: MappingKeyValuePairFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesOfTheValueBehindTheKeyCases(): iterable
    {
        yield 'below the key' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  # c\n", '  v'],
        ];

        yield 'below the key with an indentation on record' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  # c\n", '  v'],
        ];

        yield 'behind the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' !t', " # c\n", '  v'],
        ];

        yield 'behind a tag without whitespace on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' !t', " # c\n", '  v'],
        ];

        yield 'below the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => -2,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 4,
            'expectedChunks' => ['5:', ' !t', "\n  # c\n", '    v'],
        ];

        yield 'below the key without a line break or an indentation on record' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  # c\n", '  v'],
        ];

        yield 'above the tag below the key' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  # c\n  !t", "\n  v"],
        ];

        yield 'above the tag without a line break on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  # c\n  !t", "\n  v"],
        ];

        yield 'above a tag that was removed' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', "\n  # c\n", '  v'],
        ];

        yield 'in front of the key' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'format' => new MappingKeyValuePairFormat(),
            'expectedColumn' => 3,
            'expectedChunks' => ["# c\n", '5:', ' v'],
        ];
    }

    public function testDumpWritesTheCommentLinesOfABlockCollectionInFrontOfTheKey(): void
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

        $entry = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue(
            $entry,
            new MappingKeyValuePairFormat()->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        );
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, null);
        $reflection->getProperty('keyTag')->setRawValue($entry, null);
        $entry->method(PropertyHook::get('key'))->willReturn(5);
        $entry->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())->method('dump')->willReturn(['  a: 1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["# c\n", '5:', "\n  a: 1"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'The comment lines of a block collection should stand in front of the key.',
        );
    }

    /**
     * @param class-string<YamlMapping|YamlString> $valueClass
     * @param list<string>                         $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentBehindTheKeyWhereItsFormatRecordsItCases')]
    public function testDumpWritesTheCommentBehindTheKeyWhereItsFormatRecordsIt(
        string $valueClass,
        Tag $tag,
        MappingKeyValuePairFormat $format,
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

        $entry = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue($entry, $format);
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, $isBlockCollection ? null : $comment);
        $reflection->getProperty('keyTag')->setRawValue($entry, null);
        $entry->method(PropertyHook::get('key'))->willReturn(5);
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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'The comment should stand in front of properties on a line below, and behind properties on its line.',
        );
    }

    /**
     * @return iterable<string, array{
     *     valueClass: class-string<YamlMapping|YamlString>,
     *     tag: Tag,
     *     format: MappingKeyValuePairFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentBehindTheKeyWhereItsFormatRecordsItCases(): iterable
    {
        yield 'in front of the tag of a block collection below' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withIsValueTrailingCommentBehindKey(true),
            'expectedColumn' => 0,
            'expectedChunks' => ['5:', ' # c', "\n  !t", "\n  a: 1"],
        ];

        yield 'behind the tag of a block collection below' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeProperties(1),
            'expectedColumn' => 0,
            'expectedChunks' => ['5:', "\n  !t", ' # c', "\n  a: 1"],
        ];

        yield 'behind the tag of a block collection' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat(),
            'expectedColumn' => 0,
            'expectedChunks' => ['5:', ' !t', ' # c', "\n  a: 1"],
        ];

        yield 'behind the tag of a block collection on the key\'s line, with the comment on record behind the key' => [
            'valueClass' => YamlMapping::class,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withIsValueTrailingCommentBehindKey(true),
            'expectedColumn' => 0,
            'expectedChunks' => ['5:', ' !t', ' # c', "\n  a: 1"],
        ];

        yield 'behind the tag of a scalar' => [
            'valueClass' => YamlString::class,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat(),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' !t', ' # c', "\n  v"],
        ];

        yield 'in front of the tag of a scalar below' => [
            'valueClass' => YamlString::class,
            'tag' => new Tag('!t'),
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeProperties(1),
            'expectedColumn' => 5,
            'expectedChunks' => ['5:', ' # c', "\n  !t", ' v'],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAScalarBelowItsPropertiesOrItsCommentCases')]
    public function testDumpWritesAScalarBelowItsPropertiesOrItsComment(
        ?Tag $tag,
        bool $hasComment,
        MappingKeyValuePairFormat $format,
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

        $entry = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($entry);
        $reflection->getProperty('format')->setRawValue($entry, $format);
        $reflection->getProperty('yaml')->setValue($entry, null);
        $reflection->getProperty('parent')->setValue($entry, null);
        $reflection->getProperty('lineComment')->setRawValue($entry, null);
        $reflection->getProperty('trailingComment')->setRawValue($entry, $comment);
        $reflection->getProperty('keyTag')->setRawValue($entry, null);
        $entry->method(PropertyHook::get('key'))->willReturn(5);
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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($entry, new DumpOptions()),
                false,
            ),
            'A scalar should start at the line and the indentation its format records.',
        );
    }

    /**
     * @return iterable<string, array{
     *     tag: ?Tag,
     *     hasComment: bool,
     *     format: MappingKeyValuePairFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesAScalarBelowItsPropertiesOrItsCommentCases(): iterable
    {
        yield 'below its tag and a blank line' => [
            'tag' => new Tag('!t'),
            'hasComment' => false,
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(2),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' !t', "\n\n  v"],
        ];

        yield 'below the comment behind the key without a line break on record' => [
            'tag' => null,
            'hasComment' => true,
            'format' => new MappingKeyValuePairFormat(),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' # c', "\n  v"],
        ];

        yield 'below its tag at the usual column' => [
            'tag' => new Tag('!t'),
            'hasComment' => false,
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1),
            'expectedColumn' => 2,
            'expectedChunks' => ['5:', ' !t', "\n  v"],
        ];

        yield 'below the comment behind the key' => [
            'tag' => null,
            'hasComment' => true,
            'format' => new MappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(2)
                ->withSpacesBeforeValue(5),
            'expectedColumn' => 5,
            'expectedChunks' => ['5:', ' # c', "\n\n     v"],
        ];
    }

    /**
     * @param null|list<string> $sourceLines
     * @param list<string>      $valueChunks
     * @param list<string>      $expectedChunks
     */
    #[DataProvider('provideDumpWritesEachGapOfThePairCases')]
    public function testDumpWritesEachGapOfThePair(
        MappingKeyValuePairFormat $format,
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('format')->setRawValue($pair, $format);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions(), 2),
                false,
            ),
            'Each gap of the pair should be written from its format, with the spacing YAML needs.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: MappingKeyValuePairFormat,
     *     hasAnchor: bool,
     *     hasTag: bool,
     *     hasValueComment: bool,
     *     sourceLines: null|list<string>,
     *     valueChunks: list<string>,
     *     expectedValueColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesEachGapOfThePairCases(): iterable
    {
        $case = [
            'format' => new MappingKeyValuePairFormat(),
            'hasAnchor' => false,
            'hasTag' => false,
            'hasValueComment' => false,
            'sourceLines' => null,
            'valueChunks' => ['1'],
        ];
        $commentBelowTheKey = [
            ...$case,
            'format' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'hasValueComment' => true,
            'expectedValueColumn' => 4,
            'expectedChunks' => ['  5:', "\n    # v\n", '    1'],
        ];

        yield 'anchor and tag with the usual spacing' => [
            ...$case,
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 11,
            'expectedChunks' => ['  5:', ' &a !t', ' 1'],
        ];

        yield 'anchor and tag with fewer spaces than YAML needs' => [
            ...$case,
            'format' => new MappingKeyValuePairFormat()->withSpacesBetweenProperties(0)->withSpacesBeforeValue(0),
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 11,
            'expectedChunks' => ['  5:', ' &a !t', ' 1'],
        ];

        yield 'value below its key at the spaces on record' => [
            ...$case,
            'format' => new MappingKeyValuePairFormat()->withLineBreaksBeforeValue(1)->withSpacesBeforeValue(4),
            'expectedValueColumn' => 6,
            'expectedChunks' => ['  5:', "\n      1"],
        ];

        yield 'comment line behind the tag on its line' => [
            ...$case,
            'format' => new MappingKeyValuePairFormat()
                ->withSpacesBeforeValue(4)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'hasTag' => true,
            'hasValueComment' => true,
            'expectedValueColumn' => 6,
            'expectedChunks' => ['  5:', ' !t', "       # v\n", '      1'],
        ];

        yield 'comment line below the key in front of the properties' => $commentBelowTheKey;

        yield 'comment line below the key behind the properties' => [
            ...$commentBelowTheKey,
            'format' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
        ];

        yield 'comment line in front of the key' => [
            ...$commentBelowTheKey,
            'format' => new MappingKeyValuePairFormat(),
            'expectedValueColumn' => 5,
            'expectedChunks' => ["  # v\n", '  5:', ' 1'],
        ];

        yield 'no comment line with a placement behind the properties' => [
            ...$case,
            'format' => new MappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedValueColumn' => 5,
            'expectedChunks' => ['  5:', ' 1'],
        ];

        yield 'tag with fewer spaces in front of the value than YAML needs' => [
            ...$case,
            'format' => new MappingKeyValuePairFormat()->withSpacesBeforeValue(0),
            'hasTag' => true,
            'expectedValueColumn' => 8,
            'expectedChunks' => ['  5:', ' !t', ' 1'],
        ];

        yield 'comment line below the key, left of the first column' => [
            ...$commentBelowTheKey,
            'format' => new MappingKeyValuePairFormat()
                ->withSpacesBeforeValue(-10)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedValueColumn' => 0,
            'expectedChunks' => ['  5:', "\n# v\n", '1'],
        ];

        yield 'copied value that holds its comment line, from outside an entry' => [
            ...$commentBelowTheKey,
            'sourceLines' => ["# v\n", '    1'],
            'valueChunks' => ["# v\n    1"],
            'expectedChunks' => ['  5:', "\n    # v\n    1"],
        ];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($pair, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlMappingKeyValuePairDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlMappingKeyValuePairDumper()->dump($pair, new DumpOptions()), false);
    }
}
