<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\LineBreak;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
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
use YamlSurgeon\NodeDumper\YamlMappingKeyValuePairDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingKeyValuePairDumper::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlString::class)]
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
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  a: 1 # c\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false, LineBreak::LF, 2),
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
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('wasChanged')->setValue($pair, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $forceRecreate, LineBreak::LF, 0, true)
            ->willReturn(['x'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' x'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, $forceRecreate),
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
        yield 'changed' => ['forceRecreate' => false, 'wasChanged' => true];

        yield 'forced' => ['forceRecreate' => true, 'wasChanged' => false];
    }

    /**
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesAScalarValueBehindTheKeyCases')]
    public function testDumpWritesAScalarValueBehindTheKey(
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

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, false, LineBreak::CRLF, 2, $isMidLine),
                false,
            ),
            'A scalar value should be written behind its key, with a space in front of its first chunk.',
        );
    }

    /**
     * @return iterable<string, array{isMidLine: bool, valueChunks: list<string>, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesAScalarValueBehindTheKeyCases(): iterable
    {
        yield 'at the start of a line' => [
            'isMidLine' => false,
            'valueChunks' => ['x'],
            'expectedChunks' => ['  5:', ' x'],
        ];

        yield 'behind an indicator' => [
            'isMidLine' => true,
            'valueChunks' => ['x'],
            'expectedChunks' => ['5:', ' x'],
        ];

        yield 'empty value' => [
            'isMidLine' => false,
            'valueChunks' => [''],
            'expectedChunks' => ['  5:'],
        ];

        yield 'value in more than one chunk' => [
            'isMidLine' => false,
            'valueChunks' => ['', 'x', 'y'],
            'expectedChunks' => ['  5:', ' x', 'y'],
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
        $reflection->getProperty('yaml')->setValue($value, new YamlReference(new YamlDataHolder("k:\n  v\n"), 3, 4));
        $reflection->getProperty('originalParent')->setValue($value, $this->createStub($valueParentClass));
        $reflection->getProperty('wasChanged')->setValue($value, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, $forceRecreate),
                false,
            ),
            'A copied value keeps the line it was written on, and a regenerated one moves behind its key.',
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
            'expectedChunks' => ['5:', "\n  v\n"],
        ];

        yield 'copied from below an indicator' => [
            'valueParentClass' => YamlSequenceItem::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedIsMidLine' => false,
            'expectedChunks' => ['5:', "\n  v\n"],
        ];

        yield 'copied from the root of a document' => [
            'valueParentClass' => YamlDocument::class,
            'forceRecreate' => false,
            'wasChanged' => false,
            'expectedIsMidLine' => true,
            'expectedChunks' => ['5:', ' v'],
        ];

        yield 'changed' => [
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => false,
            'wasChanged' => true,
            'expectedIsMidLine' => true,
            'expectedChunks' => ['5:', ' v'],
        ];

        yield 'forced' => [
            'valueParentClass' => YamlMappingKeyValuePair::class,
            'forceRecreate' => true,
            'wasChanged' => false,
            'expectedIsMidLine' => true,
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
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, true)
            ->willReturn(["v\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', " v\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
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
        $value = $this->createStub($valueClass);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::CRLF, 4, false)
            ->willReturn(["    a: 1\r\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  5:', "\r\n    a: 1\r\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, false, LineBreak::CRLF, 2),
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
        yield 'mapping' => ['valueClass' => YamlMapping::class];

        yield 'sequence' => ['valueClass' => YamlSequence::class];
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
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 0, true)
            ->willReturn(['{}'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', ' {}'],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
                false,
            ),
            'An empty block collection is written in flow style, which stands behind its key.',
        );
    }

    public function testDumpKeepsTheStepOfACollectionBelowAKey(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k:
                  a: 1

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 16));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference($dataHolder, 8, 11));
        $reflection->getProperty('originalParent')->setValue($value, $pair);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 6, false)
            ->willReturn(["      a: 2\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['  5:', "\n      a: 2\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false, LineBreak::LF, 2),
                false,
            ),
            'A collection four columns below its key should stay four columns below it.',
        );
    }

    public function testDumpKeepsTheStepACollectionHadBehindAnIndicator(): void
    {
        $dataHolder = new YamlDataHolder("-   a: 1\n");

        $sequence = $this->createStub(YamlSequence::class);
        $reflection = new \ReflectionObject($sequence);
        $reflection->getProperty('yaml')->setValue($sequence, new YamlReference($dataHolder, 0, 9));
        $reflection->getProperty('originalParent')->setValue($sequence, null);

        $item = $this->createStub(YamlSequenceItem::class);
        $reflection = new \ReflectionObject($item);
        $reflection->getProperty('yaml')->setValue($item, new YamlReference($dataHolder, 0, 9));
        $reflection->getProperty('originalParent')->setValue($item, $sequence);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, new YamlReference($dataHolder, 4, 5));
        $reflection->getProperty('originalParent')->setValue($value, $item);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 4, false)
            ->willReturn(["    a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', "\n    a: 1\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
                false,
            ),
            'A collection moved from behind an indicator should keep the step it had there.',
        );
    }

    public function testDumpGivesACollectionMovedFromADocumentTheDefaultStep(): void
    {
        $document = $this->createStub(YamlDocument::class);

        $value = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('yaml')->setValue($value, $this->createStub(YamlReference::class));
        $reflection->getProperty('originalParent')->setValue($value, $document);
        $reflection->getProperty('wasChanged')->setValue($value, true);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);
        $reflection->getProperty('data')->setRawValue($value, [$this->createStub(YamlNode::class)]);

        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 2, false)
            ->willReturn(["  a: 1\n"])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ['5:', "\n  a: 1\n"],
            iterator_to_array(
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
                false,
            ),
            'A root collection has no step of its own, so it should get the default of two columns.',
        );
    }

    #[DataProvider('provideDumpQuotesAStringKeyLikeAStringValueCases')]
    public function testDumpQuotesAStringKeyLikeAStringValue(string $key, StringType $expectedType): void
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
                        && $keyNode->format->type === $expectedType,
                ),
                true,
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
                new YamlMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
                false,
            ),
            'A string key should be quoted the way a string value would be.',
        );
    }

    /**
     * @return iterable<string, array{key: string, expectedType: StringType}>
     */
    public static function provideDumpQuotesAStringKeyLikeAStringValueCases(): iterable
    {
        yield 'plain key' => ['key' => 'a', 'expectedType' => StringType::PLAIN];

        yield 'key that reads as a boolean' => ['key' => 'true', 'expectedType' => StringType::SINGLE_QUOTED];

        yield 'key that reads as a merge key' => ['key' => '<<', 'expectedType' => StringType::SINGLE_QUOTED];
    }

    #[DataProvider('provideDumpThrowsForBytesThePairHoldsInFrontOfItsValueCases')]
    public function testDumpThrowsForBytesThePairHoldsInFrontOfItsValue(string $property, bool $onValue): void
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
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $holder = $onValue ? $value : $pair;
        new \ReflectionObject($holder)->getProperty($property)->setRawValue($holder, match ($property) {
            'anchor' => $this->createStub(Anchor::class),
            'tag', 'keyTag' => $this->createStub(Tag::class),
            default => $this->createStub(Comment::class),
        });

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('Not implemented.');

        iterator_to_array(
            new YamlMappingKeyValuePairDumper()
                ->setNodeDumpers($this->createStub(NodeDumperCollection::class))
                ->dump($pair, false),
            false,
        );
    }

    /**
     * @return iterable<string, array{property: string, onValue: bool}>
     */
    public static function provideDumpThrowsForBytesThePairHoldsInFrontOfItsValueCases(): iterable
    {
        yield 'line comment of the pair' => ['property' => 'lineComment', 'onValue' => false];

        yield 'trailing comment of the pair' => ['property' => 'trailingComment', 'onValue' => false];

        yield 'tag of the key' => ['property' => 'keyTag', 'onValue' => false];

        yield 'line comment of the value' => ['property' => 'lineComment', 'onValue' => true];

        yield 'trailing comment of the value' => ['property' => 'trailingComment', 'onValue' => true];

        yield 'anchor of the value' => ['property' => 'anchor', 'onValue' => true];

        yield 'tag of the value' => ['property' => 'tag', 'onValue' => true];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $pair = $this->createStub(YamlMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($pair, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage('YamlMappingKeyValuePairDumper requires the node dumper collection to be set.');

        iterator_to_array(new YamlMappingKeyValuePairDumper()->dump($pair, false), false);
    }
}
