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
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\NullFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\AbstractFlowMappingKeyValuePairDumper;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlFlowMappingKeyValuePairDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(AbstractFlowMappingKeyValuePairDumper::class)]
#[CoversClass(YamlFlowMappingKeyValuePairDumper::class)]
#[UsesClass(Anchor::class)]
#[UsesClass(DumpOptions::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(NullFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(Tag::class)]
#[UsesClass(YamlDataHolder::class)]
#[UsesClass(YamlFlowMappingKeyValuePair::class)]
#[UsesClass(YamlReference::class)]
#[UsesClass(YamlString::class)]
final class YamlFlowMappingKeyValuePairDumperTest extends TestCase
{
    public function testWillDump(): void
    {
        $this->assertSame(YamlFlowMappingKeyValuePair::class, new YamlFlowMappingKeyValuePairDumper()->willDump());
    }

    public function testDumpCopiesAnUnchangedPairFromItsSource(): void
    {
        $yaml = $this->createMock(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'start')->setValue($yaml, 0);
        $yaml->expects($this->once())->method('lines')->willReturn(["a:\n", '1 ']);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  a:\n", '  1 '],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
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
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);
        $reflection->getProperty('wasChanged')->setValue($pair, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withSpacesBefore(1)
                ->withSpacesBeforeColon(2)
                ->withSpacesBeforeValue(3)
                ->withSpacesBeforeComma(4),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(forceRecreate: $forceRecreate), 0, 8)
            ->willReturn(['x', 'y'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            [' 5  :   ', 'x', 'y', '    '],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(forceRecreate: $forceRecreate)),
                false,
            ),
            'A changed pair, or any pair in a forced dump, should be regenerated with the gaps between its parts.',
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

    #[DataProvider('provideDumpWritesAStringKeyInTheQuotingItsFormatRecordsCases')]
    public function testDumpWritesAStringKeyInTheQuotingItsFormatRecords(string $key, StringType $keyType): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withKeyType($keyType),
        );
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
            ['<key>: ', '', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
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

    /**
     * @param list<string>                  $keyChunks
     * @param class-string<YamlNode<mixed>> $valueClass
     * @param list<string>                  $valueChunks
     * @param list<string>                  $expectedChunks
     */
    #[DataProvider('provideDumpWritesASpaceBehindTheColonOfAPlainKeyCases')]
    public function testDumpWritesASpaceBehindTheColonOfAPlainKey(
        int|string $key,
        StringType $keyType,
        int $spacesBeforeValue,
        array $keyChunks,
        string $valueClass,
        array $valueChunks,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $options = new DumpOptions();

        $value = $this->createStub($valueClass);
        $reflection = new \ReflectionObject($value);
        if ($value instanceof YamlNull) {
            $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        }
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withKeyType($keyType)->withSpacesBeforeValue($spacesBeforeValue),
        );
        $pair->method(PropertyHook::get('key'))->willReturn($key);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $keyDumper = $this->createStub(NodeDumperInterface::class);
        $keyDumper->method('dump')->willReturn($keyChunks);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $options, 0, $expectedColumn)
            ->willReturn($valueChunks)
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturnMap([
            [YamlString::class, $keyDumper],
            [$value::class, $valueDumper],
        ]);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, $options),
                false,
            ),
            'Behind a plain key, the colon should be followed by whitespace or a bracket.',
        );
    }

    /**
     * @return iterable<string, array{
     *     key: int|string,
     *     keyType: StringType,
     *     spacesBeforeValue: int,
     *     keyChunks: list<string>,
     *     valueClass: class-string<YamlNode<mixed>>,
     *     valueChunks: list<string>,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesASpaceBehindTheColonOfAPlainKeyCases(): iterable
    {
        yield 'scalar behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 0,
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 3,
            'expectedChunks' => ['a:', ' 1', ''],
        ];

        yield 'scalar behind an integer key' => [
            'key' => 5,
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 0,
            'keyChunks' => [],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 3,
            'expectedChunks' => ['5:', ' 1', ''],
        ];

        yield 'scalar in more than one chunk' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 0,
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['', '1', '2'],
            'expectedColumn' => 3,
            'expectedChunks' => ['a:', '', ' 1', '2', ''],
        ];

        yield 'sequence behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 0,
            'keyChunks' => ['a'],
            'valueClass' => YamlFlowSequence::class,
            'valueChunks' => ['[', '1', ']'],
            'expectedColumn' => 2,
            'expectedChunks' => ['a:', '[', '1', ']', ''],
        ];

        yield 'mapping behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 0,
            'keyChunks' => ['a'],
            'valueClass' => YamlFlowMapping::class,
            'valueChunks' => ['{', 'b: 1', '}'],
            'expectedColumn' => 2,
            'expectedChunks' => ['a:', '{', 'b: 1', '}', ''],
        ];

        yield 'empty value behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 0,
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => [''],
            'expectedColumn' => 3,
            'expectedChunks' => ['a:', '', ''],
        ];

        yield 'scalar behind a space' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'spacesBeforeValue' => 1,
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 3,
            'expectedChunks' => ['a: ', '1', ''],
        ];

        yield 'scalar behind a quoted key' => [
            'key' => 'a',
            'keyType' => StringType::DOUBLE_QUOTED,
            'spacesBeforeValue' => 0,
            'keyChunks' => ['"a"'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 4,
            'expectedChunks' => ['"a":', '1', ''],
        ];
    }

    public function testDumpMovesItsLinesByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: {
                a
                :
                1
              }

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 29));
        $reflection->getProperty('originalParent')->setValue($mapping, null);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, new YamlReference($dataHolder, 9, 21));
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);
        $reflection->getProperty('wasChanged')->setValue($pair, true);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withLineBreaksBeforeColon(1)
                ->withSpacesBeforeColon(0)
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(0)
                ->withLineBreaksBeforeComma(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 6)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ["\n      5\n      :\n      ", '1', "\n    "],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 4, 8),
                false,
            ),
            'The lines of the pair should keep their distance to the key when the mapping moves.',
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore(1)
                ->withSpacesBefore(-6)
                ->withLineBreaksBeforeComma(1)
                ->withSpacesBeforeComma(-6),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n5: ", '1', "\n"],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 4, 8),
                false,
            ),
            'A column left of the first column should be written as the first column.',
        );
    }

    public function testDumpWritesTheTagOfTheKey(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, new Tag('!!str'));
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withSpacesBefore(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [' !!str 5: ', 'x', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The tag of the key should stand in front of the key, one space apart.',
        );
    }

    #[DataProvider('provideDumpWritesTheAnchorAndTheTagOfTheKeyCases')]
    public function testDumpWritesTheAnchorAndTheTagOfTheKey(
        ?Tag $keyTag,
        FlowMappingKeyValuePairFormat $format,
        string $expectedChunk,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, new Anchor('a'));
        $reflection->getProperty('keyTag')->setRawValue($pair, $keyTag);
        $reflection->getProperty('format')->setRawValue($pair, $format->withSpacesBefore(1));
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [$expectedChunk, 'x', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The anchor and the tag of the key should stand in front of it in their order, with the gaps on record.',
        );
    }

    /**
     * @return iterable<string, array{keyTag: ?Tag, format: FlowMappingKeyValuePairFormat, expectedChunk: string}>
     */
    public static function provideDumpWritesTheAnchorAndTheTagOfTheKeyCases(): iterable
    {
        yield 'anchor' => [
            'keyTag' => null,
            'format' => new FlowMappingKeyValuePairFormat(),
            'expectedChunk' => ' &a 5: ',
        ];

        yield 'key two spaces behind the anchor' => [
            'keyTag' => null,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeKey(2),
            'expectedChunk' => ' &a  5: ',
        ];

        yield 'anchor in front of the tag' => [
            'keyTag' => new Tag('!!str'),
            'format' => new FlowMappingKeyValuePairFormat(),
            'expectedChunk' => ' &a !!str 5: ',
        ];

        yield 'tag in front of the anchor' => [
            'keyTag' => new Tag('!!str')->withIsInFrontOfAnchor(true),
            'format' => new FlowMappingKeyValuePairFormat(),
            'expectedChunk' => ' !!str &a 5: ',
        ];

        yield 'tag glued to the anchor on record, which needs a space' => [
            'keyTag' => new Tag('!!str'),
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBetweenKeyProperties(0),
            'expectedChunk' => ' &a !!str 5: ',
        ];

        yield 'tag two spaces behind the anchor' => [
            'keyTag' => new Tag('!!str'),
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBetweenKeyProperties(2),
            'expectedChunk' => ' &a  !!str 5: ',
        ];

        yield 'tag below the anchor' => [
            'keyTag' => new Tag('!!str'),
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBetweenKeyProperties(1),
            'expectedChunk' => " &a\n   !!str 5: ",
        ];
    }

    #[DataProvider('provideDumpWritesAnAliasAsKeyCases')]
    public function testDumpWritesAnAliasAsKey(?int $spacesBeforeColon, string $expectedChunk): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('format')->setRawValue($value, new NullFormat());
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $keyAlias = $this->createStub(YamlAlias::class);
        new \ReflectionObject($keyAlias)->getProperty('name')->setRawValue($keyAlias, 'base');

        $pair = $this->createMock(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withSpacesBeforeColon($spacesBeforeColon)->withSpacesBeforeValue(0),
        );
        $pair->expects($this->never())->method(PropertyHook::get('key'));
        $pair->method(PropertyHook::get('keyAlias'))->willReturn($keyAlias);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['x']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [$expectedChunk, ' x', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'An alias as key should be written as its name, and a colon glued to the value would join its name.',
        );
    }

    /**
     * @return iterable<string, array{spacesBeforeColon: ?int, expectedChunk: string}>
     */
    public static function provideDumpWritesAnAliasAsKeyCases(): iterable
    {
        yield 'colon glued to the alias' => [
            'spacesBeforeColon' => null,
            'expectedChunk' => '*base:',
        ];

        yield 'space in front of the colon' => [
            'spacesBeforeColon' => 1,
            'expectedChunk' => '*base :',
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePropertiesOfTheValueCases')]
    public function testDumpWritesThePropertiesOfTheValue(
        ?int $spacesBeforeProperties,
        int $lineBreaksBeforeValue,
        ?int $spacesBeforeValue,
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
        $reflection->getProperty('anchor')->setRawValue(
            $value,
            new Anchor('a'),
        );
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withSpacesBeforeProperties($spacesBeforeProperties)
                ->withLineBreaksBeforeValue($lineBreaksBeforeValue)
                ->withSpacesBeforeValue($spacesBeforeValue),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2, 3),
                false,
            ),
            'The properties should stand in front of the value, which stays on the line below them only when copied.',
        );
    }

    /**
     * @return iterable<string, array{
     *     spacesBeforeProperties: ?int,
     *     lineBreaksBeforeValue: int,
     *     spacesBeforeValue: ?int,
     *     wasChanged: bool,
     *     isValueAtLineStart: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfTheValueCases(): iterable
    {
        yield 'value behind the properties' => [
            'spacesBeforeProperties' => null,
            'lineBreaksBeforeValue' => 0,
            'spacesBeforeValue' => 2,
            'wasChanged' => true,
            'isValueAtLineStart' => false,
            'expectedColumn' => 10,
            'expectedChunks' => ['5: ', '&a  ', '1', ''],
        ];

        yield 'properties glued to the colon of a plain key' => [
            'spacesBeforeProperties' => 0,
            'lineBreaksBeforeValue' => 0,
            'spacesBeforeValue' => null,
            'wasChanged' => true,
            'isValueAtLineStart' => false,
            'expectedColumn' => 9,
            'expectedChunks' => ['5:', ' &a ', '1', ''],
        ];

        yield 'regenerated value from the line below the properties' => [
            'spacesBeforeProperties' => null,
            'lineBreaksBeforeValue' => 1,
            'spacesBeforeValue' => null,
            'wasChanged' => true,
            'isValueAtLineStart' => true,
            'expectedColumn' => 5,
            'expectedChunks' => ['5: ', "&a\n     ", '1', ''],
        ];

        yield 'copied value from the line below the properties' => [
            'spacesBeforeProperties' => null,
            'lineBreaksBeforeValue' => 1,
            'spacesBeforeValue' => null,
            'wasChanged' => false,
            'isValueAtLineStart' => true,
            'expectedColumn' => 0,
            'expectedChunks' => ['5: ', "&a\n", '  1', ''],
        ];

        yield 'copied value moved from the line of the properties to the line below' => [
            'spacesBeforeProperties' => null,
            'lineBreaksBeforeValue' => 1,
            'spacesBeforeValue' => null,
            'wasChanged' => false,
            'isValueAtLineStart' => false,
            'expectedColumn' => 5,
            'expectedChunks' => ['5: ', "&a\n     ", '1', ''],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesWhatStandsBetweenTheColonAndTheValueCases')]
    public function testDumpWritesWhatStandsBetweenTheColonAndTheValue(
        ?Tag $tag,
        bool $isAtLineStart,
        int $indentation,
        bool $hasComment,
        FlowMappingKeyValuePairFormat $format,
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue($pair, $format);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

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
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
                false,
            ),
            'The comment lines and the gaps between the colon and the value should stand where the format records '
                .'them.',
        );
    }

    /**
     * @return iterable<string, array{
     *     tag: ?Tag,
     *     isAtLineStart: bool,
     *     indentation: int,
     *     hasComment: bool,
     *     format: FlowMappingKeyValuePairFormat,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesWhatStandsBetweenTheColonAndTheValueCases(): iterable
    {
        yield 'comment lines below the colon' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 3,
            'expectedChunks' => ["5:\n  # b\n   ", '1', ''],
        ];

        yield 'comment lines below the colon without spaces on record' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ["5:\n  # b\n  ", '1', ''],
        ];

        yield 'comment lines in front of the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(1)
                ->withSpacesBeforeProperties(3)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 6,
            'expectedChunks' => ["5:\n  # b\n   ", '!t ', '1', ''],
        ];

        yield 'comment lines in front of the tag without a line break on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'expectedColumn' => 5,
            'expectedChunks' => ["5:\n  # b\n  ", '!t ', '1', ''],
        ];

        yield 'comment lines behind the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t\n  # b\n   ", '1', ''],
        ];

        yield 'comment lines behind the tag without spaces on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ['5: ', "!t\n  # b\n  ", '1', ''],
        ];

        yield 'comment on the line of the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t # b\n   ", '1', ''],
        ];

        yield 'comment lines of a value whose tag was removed' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 2,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withSpacesBeforeValue(3)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedColumn' => 2,
            'expectedChunks' => ["5:\n    # b\n  ", '1', ''],
        ];

        yield 'value below its tag and a blank line' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => false,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeValue(2)->withSpacesBeforeValue(3),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t\n\n   ", '1', ''],
        ];
    }

    #[DataProvider('provideDumpWritesTheCommentLinesInFrontOfThePairCases')]
    public function testDumpWritesTheCommentLinesInFrontOfThePair(
        bool $onPair,
        bool $onValue,
        int $lineBreaksBefore,
        string $expectedFirstChunk,
    ): void {
        $pairComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($pairComment, 'a');
        $reflection->getProperty('indentation')->setRawValue($pairComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($pairComment, 1);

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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, $onPair ? $pairComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore($lineBreaksBefore)
                ->withSpacesBefore(2),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 5)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [$expectedFirstChunk, '1', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 0, 1),
                false,
            ),
            'The comment lines of the pair and of its value should stand in front of the pair, on lines of their own.',
        );
    }

    /**
     * @return iterable<string, array{
     *     onPair: bool,
     *     onValue: bool,
     *     lineBreaksBefore: int,
     *     expectedFirstChunk: string,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesInFrontOfThePairCases(): iterable
    {
        yield 'comment lines of the value' => [
            'onPair' => false,
            'onValue' => true,
            'lineBreaksBefore' => 1,
            'expectedFirstChunk' => "\n  # b\n  5: ",
        ];

        yield 'comment lines of the pair and of the value' => [
            'onPair' => true,
            'onValue' => true,
            'lineBreaksBefore' => 2,
            'expectedFirstChunk' => "\n\n  # a\n  # b\n  5: ",
        ];

        yield 'comment lines behind the opener' => [
            'onPair' => true,
            'onValue' => false,
            'lineBreaksBefore' => 0,
            'expectedFirstChunk' => "  # a\n  5: ",
        ];
    }

    public function testDumpMovesTheLineBehindItsCommentLinesByAsManyColumnsAsTheNearestBlockCollection(): void
    {
        $dataHolder = new YamlDataHolder(<<<'YAML'
            x:
              k: {
                # c
                5: 1}

            YAML);

        $mapping = $this->createStub(YamlMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('yaml')->setValue($mapping, new YamlReference($dataHolder, 3, 25));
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, new YamlReference($dataHolder, 9, 18));
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);
        $reflection->getProperty('wasChanged')->setValue($pair, true);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 4, 9)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n      # c\n      5: ", '1', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 4, 8),
                false,
            ),
            'The comment lines and the pair should keep their distance to the key when the mapping moves.',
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withSpacesBefore(1)
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(0),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(["# own\n", '  1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [" 5:\n  ", "# own\n", '  1', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 0, 1),
                false,
            ),
            'A copied value that holds its comment lines should write them itself.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentBehindTheColonCases')]
    public function testDumpWritesTheCommentBehindTheColon(
        int $lineBreaksBefore,
        ?int $spacesBefore,
        int $lineBreaksBeforeValue,
        ?int $spacesBeforeValue,
        ?int $mappingIndentation,
        array $expectedChunks,
    ): void {
        $mapping = null;
        if ($mappingIndentation !== null) {
            $format = $this->createStub(FlowCollectionFormat::class);
            new \ReflectionProperty(FlowCollectionFormat::class, 'indentation')->setValue($format, $mappingIndentation);

            $mapping = $this->createStub(YamlFlowMapping::class);
            $reflection = new \ReflectionObject($mapping);
            $reflection->getProperty('format')->setRawValue($mapping, $format);
            $reflection->getProperty('data')->setRawValue($mapping, []);
        }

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
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, $comment);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('parent')->setValue($pair, $mapping);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBefore($lineBreaksBefore)
                ->withSpacesBefore($spacesBefore)
                ->withLineBreaksBeforeValue($lineBreaksBeforeValue)
                ->withSpacesBeforeValue($spacesBeforeValue),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2, 3),
                false,
            ),
            'A comment behind the colon should end the line, so the value should start the next one.',
        );
    }

    /**
     * @return iterable<string, array{
     *     lineBreaksBefore: int,
     *     spacesBefore: ?int,
     *     lineBreaksBeforeValue: int,
     *     spacesBeforeValue: ?int,
     *     mappingIndentation: null|int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentBehindTheColonCases(): iterable
    {
        yield 'value on the line below' => [
            'lineBreaksBefore' => 0,
            'spacesBefore' => 1,
            'lineBreaksBeforeValue' => 1,
            'spacesBeforeValue' => 3,
            'mappingIndentation' => 4,
            'expectedChunks' => [" 5: # c\n       # d\n       ", '1', ''],
        ];

        yield 'value on the line of the colon' => [
            'lineBreaksBefore' => 0,
            'spacesBefore' => 1,
            'lineBreaksBeforeValue' => 0,
            'spacesBeforeValue' => 3,
            'mappingIndentation' => 4,
            'expectedChunks' => [" 5: # c\n       # d\n      ", '1', ''],
        ];

        yield 'key on a line of its own' => [
            'lineBreaksBefore' => 1,
            'spacesBefore' => null,
            'lineBreaksBeforeValue' => 0,
            'spacesBeforeValue' => null,
            'mappingIndentation' => 4,
            'expectedChunks' => ["\n      5: # c\n         # d\n        ", '1', ''],
        ];

        yield 'key on a line of its own, in a pair outside a mapping' => [
            'lineBreaksBefore' => 1,
            'spacesBefore' => null,
            'lineBreaksBeforeValue' => 0,
            'spacesBeforeValue' => null,
            'mappingIndentation' => null,
            'expectedChunks' => ["\n    5: # c\n       # d\n      ", '1', ''],
        ];
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesTheCommentOfTheValueInFrontOfALineBreakCases')]
    public function testDumpWritesTheCommentOfTheValueInFrontOfALineBreak(
        int $lineBreaksBeforeComma,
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withSpacesBefore(1)
                ->withLineBreaksBeforeComma($lineBreaksBeforeComma)
                ->withSpacesBeforeComma(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 0, 3),
                false,
            ),
            'The comment of the value should stand in front of a line break behind the pair, and nowhere else.',
        );
    }

    /**
     * @return iterable<string, array{lineBreaksBeforeComma: int, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfTheValueInFrontOfALineBreakCases(): iterable
    {
        yield 'line break behind the pair' => [
            'lineBreaksBeforeComma' => 1,
            'expectedChunks' => [' 5: ', '1', " # c\n         # d", "\n "],
        ];

        yield 'no line break behind the pair' => [
            'lineBreaksBeforeComma' => 0,
            'expectedChunks' => [' 5: ', '1', ' '],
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withSpacesBefore(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1 # c']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [' 5: ', '1 # c', "\n  "],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2, 3),
                false,
            ),
            'A copied value that ends in its comment should write it, and the comma or closer behind the pair should '
            .'start the next line.',
        );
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn($valueChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, new DumpOptions()),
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
            'expectedChunks' => ['5: ', 'plain', ''],
        ];

        yield 'carriage return and line feed' => [
            'valueChunks' => ["plain\r\n"],
            'expectedChunks' => ['5: ', 'plain', ''],
        ];

        yield 'value spanning lines' => [
            'valueChunks' => ["foo\n", "  bar\n"],
            'expectedChunks' => ['5: ', "foo\n", '  bar', ''],
        ];

        yield 'no chunk at all' => [
            'valueChunks' => [],
            'expectedChunks' => ['5: ', '', ''],
        ];
    }

    /**
     * @param class-string<YamlFlowMapping|YamlFlowSequence|YamlNull> $valueClass
     * @param list<string>                                            $valueChunks
     * @param list<string>                                            $expectedChunks
     */
    #[DataProvider('provideDumpWritesEachGapOfThePairCases')]
    public function testDumpWritesEachGapOfThePair(
        FlowMappingKeyValuePairFormat $format,
        FlowCollectionFormat $mappingFormat,
        int $position,
        int $entryCount,
        string $valueClass,
        object $valueFormat,
        bool $hasKeyTag,
        bool $hasAnchor,
        bool $hasTag,
        bool $hasPairComment,
        bool $hasValueComment,
        bool $isCopiedFromLineStart,
        array $valueChunks,
        int $expectedValueColumn,
        array $expectedChunks,
    ): void {
        $pairComment = $this->createStub(LineComment::class);
        $reflection = new \ReflectionClass(LineComment::class);
        $reflection->getProperty('text')->setRawValue($pairComment, 'c');
        $reflection->getProperty('indentation')->setRawValue($pairComment, 0);
        $reflection->getProperty('leadingSpaces')->setRawValue($pairComment, 1);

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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, $hasPairComment ? $pairComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, $hasKeyTag ? new Tag('!!str') : null);
        $reflection->getProperty('format')->setRawValue($pair, $format);
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $entries = [];
        for ($index = 0; $index < $entryCount; $index++) {
            $entries[] = $index === $position ? $pair : $this->createStub(YamlFlowMappingKeyValuePair::class);
        }

        $mapping = $this->createStub(YamlFlowMapping::class);
        $reflection = new \ReflectionObject($mapping);
        $reflection->getProperty('format')->setRawValue($mapping, $mappingFormat);
        $reflection->getProperty('data')->setRawValue($mapping, $entries);
        new \ReflectionProperty(YamlFlowMappingKeyValuePair::class, 'parent')->setValue($pair, $mapping);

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
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 2, 3),
                false,
            ),
            'Each gap of the pair should be written from its format, with the spacing YAML needs.',
        );
    }

    /**
     * @return iterable<string, array{
     *     format: FlowMappingKeyValuePairFormat,
     *     mappingFormat: FlowCollectionFormat,
     *     position: int,
     *     entryCount: int,
     *     valueClass: class-string<YamlFlowMapping|YamlFlowSequence|YamlNull>,
     *     valueFormat: object,
     *     hasKeyTag: bool,
     *     hasAnchor: bool,
     *     hasTag: bool,
     *     hasPairComment: bool,
     *     hasValueComment: bool,
     *     isCopiedFromLineStart: bool,
     *     valueChunks: list<string>,
     *     expectedValueColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesEachGapOfThePairCases(): iterable
    {
        $case = [
            'format' => new FlowMappingKeyValuePairFormat(),
            'mappingFormat' => new FlowCollectionFormat(),
            'position' => 0,
            'entryCount' => 2,
            'valueClass' => YamlNull::class,
            'valueFormat' => new NullFormat(),
            'hasKeyTag' => false,
            'hasAnchor' => false,
            'hasTag' => false,
            'hasPairComment' => false,
            'hasValueComment' => false,
            'isCopiedFromLineStart' => false,
            'valueChunks' => ['1'],
        ];
        $emptyValueBelowItsComment = [
            ...$case,
            'valueFormat' => new NullFormat()->asEmpty(),
            'hasAnchor' => true,
            'hasValueComment' => true,
            'valueChunks' => [''],
            'expectedValueColumn' => 0,
        ];

        yield 'first pair with the usual spacing' => [
            ...$case,
            'expectedValueColumn' => 6,
            'expectedChunks' => ['5: ', '1', ''],
        ];

        yield 'pair in the middle with the usual spacing' => [
            ...$case,
            'position' => 1,
            'entryCount' => 3,
            'expectedValueColumn' => 7,
            'expectedChunks' => [' 5: ', '1', ''],
        ];

        yield 'last pair, whose gap behind it belongs to the mapping' => [
            ...$case,
            'position' => 1,
            'expectedValueColumn' => 7,
            'expectedChunks' => [' 5: ', '1'],
        ];

        yield 'negative spaces in front, in front of the colon and in front of the comma' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withSpacesBefore(-1)
                ->withSpacesBeforeColon(-1)
                ->withSpacesBeforeComma(-2),
            'position' => 1,
            'entryCount' => 3,
            'expectedValueColumn' => 6,
            'expectedChunks' => ['5: ', '1', ''],
        ];

        yield 'negative spaces behind the colon of a plain key' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeValue(-2),
            'expectedValueColumn' => 6,
            'expectedChunks' => ['5:', ' 1', ''],
        ];

        yield 'line break in front at the indentation of the mapping' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1),
            'mappingFormat' => new FlowCollectionFormat()->withIndentation(4),
            'expectedValueColumn' => 9,
            'expectedChunks' => ["\n      5: ", '1', ''],
        ];

        yield 'comment line in front at the spaces on record' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1)->withSpacesBefore(1),
            'mappingFormat' => new FlowCollectionFormat()->withIndentation(4),
            'hasPairComment' => true,
            'expectedValueColumn' => 6,
            'expectedChunks' => ["\n   # c\n   5: ", '1', ''],
        ];

        yield 'comment line in front, left of the first column' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBefore(1)->withSpacesBefore(-5),
            'hasPairComment' => true,
            'expectedValueColumn' => 3,
            'expectedChunks' => ["\n# c\n5: ", '1', ''],
        ];

        yield 'colon on the line below the key with the usual spacing' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeColon(1),
            'expectedValueColumn' => 7,
            'expectedChunks' => ["5\n     : ", '1', ''],
        ];

        yield 'key on the line below its tag with the usual spacing' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBeforeKey(1),
            'hasKeyTag' => true,
            'expectedValueColumn' => 8,
            'expectedChunks' => ["!!str\n     5: ", '1', ''],
        ];

        yield 'key behind its tag with fewer spaces than YAML needs' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeKey(0),
            'hasKeyTag' => true,
            'expectedValueColumn' => 12,
            'expectedChunks' => ['!!str 5: ', '1', ''],
        ];

        yield 'value behind the colon of a key that is not plain, with the usual spacing' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withKeyType(StringType::DOUBLE_QUOTED),
            'expectedValueColumn' => 6,
            'expectedChunks' => ['5: ', '1', ''],
        ];

        yield 'anchor and tag with the usual spacing' => [
            ...$case,
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 12,
            'expectedChunks' => ['5: ', '&a !t ', '1', ''],
        ];

        yield 'anchor and tag with fewer spaces than YAML needs' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBetweenProperties(0)->withSpacesBeforeValue(0),
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 12,
            'expectedChunks' => ['5: ', '&a !t ', '1', ''],
        ];

        yield 'tag below the anchor with the usual spacing' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withLineBreaksBetweenProperties(1),
            'hasAnchor' => true,
            'hasTag' => true,
            'expectedValueColumn' => 8,
            'expectedChunks' => ['5: ', "&a\n     !t ", '1', ''],
        ];

        yield 'flow sequence glued to its tag' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeValue(0),
            'valueClass' => YamlFlowSequence::class,
            'valueFormat' => new FlowCollectionFormat(),
            'hasTag' => true,
            'valueChunks' => ['[1]'],
            'expectedValueColumn' => 8,
            'expectedChunks' => ['5: ', '!t', '[1]', ''],
        ];

        yield 'flow mapping glued to its tag' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeValue(0),
            'valueClass' => YamlFlowMapping::class,
            'valueFormat' => new FlowCollectionFormat(),
            'hasTag' => true,
            'valueChunks' => ['{a: 1}'],
            'expectedValueColumn' => 8,
            'expectedChunks' => ['5: ', '!t', '{a: 1}', ''],
        ];

        yield 'flow sequence behind its tag with negative spaces' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()->withSpacesBeforeValue(-2),
            'valueClass' => YamlFlowSequence::class,
            'valueFormat' => new FlowCollectionFormat(),
            'hasTag' => true,
            'valueChunks' => ['[1]'],
            'expectedValueColumn' => 8,
            'expectedChunks' => ['5: ', '!t', '[1]', ''],
        ];

        yield 'empty value behind its anchor' => [
            ...$case,
            'valueFormat' => new NullFormat()->asEmpty(),
            'hasAnchor' => true,
            'valueChunks' => [''],
            'expectedValueColumn' => 8,
            'expectedChunks' => ['5: ', '&a', '', ''],
        ];

        yield 'comment line of an empty value behind its anchor' => [
            ...$emptyValueBelowItsComment,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedChunks' => ['5: ', "&a\n# v\n", '', '  '],
        ];

        yield 'comma below the comment line of an empty value' => [
            ...$emptyValueBelowItsComment,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withLineBreaksBeforeComma(2)
                ->withSpacesBeforeComma(1)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedChunks' => ['5: ', "&a\n# v\n", '', "\n   "],
        ];

        yield 'comma left of the first column below the comment line of an empty value' => [
            ...$emptyValueBelowItsComment,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withLineBreaksBeforeComma(2)
                ->withSpacesBeforeComma(-5)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'expectedChunks' => ['5: ', "&a\n# v\n", '', "\n"],
        ];

        yield 'comment line of an empty value below the colon' => [
            ...$emptyValueBelowItsComment,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'hasAnchor' => false,
            'expectedChunks' => ["5:\n# v\n", '', '  '],
        ];

        yield 'comment lines below the colon in front of the tag, left of the first column' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeProperties(2)
                ->withSpacesBeforeProperties(-10)
                ->withValueCommentPlacement(LineCommentPlacement::IN_FRONT_OF_PROPERTIES),
            'hasTag' => true,
            'hasValueComment' => true,
            'expectedValueColumn' => 3,
            'expectedChunks' => ["5:\n\n# v\n", '!t ', '1', ''],
        ];

        yield 'value below the comment line behind its tag, left of the first column' => [
            ...$case,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withLineBreaksBeforeValue(1)
                ->withSpacesBeforeValue(-10)
                ->withValueCommentPlacement(LineCommentPlacement::BEHIND_PROPERTIES),
            'hasTag' => true,
            'hasValueComment' => true,
            'expectedValueColumn' => 0,
            'expectedChunks' => ['5: ', "!t\n# v\n", '1', ''],
        ];

        yield 'copied value from the line below its tag moved behind it' => [
            ...$case,
            'hasTag' => true,
            'isCopiedFromLineStart' => true,
            'expectedValueColumn' => 9,
            'expectedChunks' => ['5: ', '!t ', '1', ''],
        ];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($pair, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage(
            'YamlFlowMappingKeyValuePairDumper requires the node dumper collection to be set.',
        );

        iterator_to_array(new YamlFlowMappingKeyValuePairDumper()->dump($pair, new DumpOptions()), false);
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withSpacesBefore(1)->withLineBreaksBeforeComma(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn($valueChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [...[' 5: '], ...$valueChunks, $expectedComment, "\n"],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 0, 3),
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
            'expectedComment' => " # c\n               # d",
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
        $reflection->getProperty('anchor')->setRawValue(
            $value,
            new Anchor('a'),
        );
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('parent')->setValue($pair, null);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyAnchor')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withSpacesBefore(1)
                ->withLineBreaksBetweenProperties(1)
                ->withSpacesBetweenProperties(-2)
                ->withLineBreaksBeforeComma(1),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, new DumpOptions(), 0, 5)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            [...[' 5: '], "&a\n  !t ", '1', "\n"],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, new DumpOptions(), 0, 3),
                false,
            ),
            'The value should start behind the last line of its properties.',
        );
    }
}
