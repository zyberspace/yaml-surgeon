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
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\YamlFlowMappingKeyValuePair;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\NodeDumper\NodeDumperCollection;
use YamlSurgeon\NodeDumper\NodeDumperInterface;
use YamlSurgeon\NodeDumper\YamlFlowMappingKeyValuePairDumper;
use YamlSurgeon\YamlDataHolder;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingKeyValuePairDumper::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(StringFormat::class)]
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
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->never())->method('getDumper');

        $this->assertSame(
            ["  a:\n", '  1 '],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, false, LineBreak::LF, 2),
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
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, $yaml);
        $reflection->getProperty('originalParent')->setValue($pair, null);
        $reflection->getProperty('wasChanged')->setValue($pair, $wasChanged);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, ' ', '  ', '   ', '    '),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, $forceRecreate, LineBreak::LF, 0, true)
            ->willReturn(['x', 'y'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            [' 5  :   ', 'x', 'y', '    '],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, $forceRecreate),
                false,
            ),
            'A changed pair, or any pair in a forced dump, should be regenerated with the whitespace around its parts.',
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

    #[DataProvider('provideDumpQuotesAStringKeyLikeAStringValueInAFlowCollectionCases')]
    public function testDumpQuotesAStringKeyLikeAStringValueInAFlowCollection(
        string $key,
        StringType $keyType,
        StringType $expectedType,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat($keyType, '', '', ' ', ''),
        );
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
            ['<key>: ', '', ''],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
                false,
            ),
            'A string key should be quoted the way a string value in a flow collection would be.',
        );
    }

    /**
     * @return iterable<string, array{key: string, keyType: StringType, expectedType: StringType}>
     */
    public static function provideDumpQuotesAStringKeyLikeAStringValueInAFlowCollectionCases(): iterable
    {
        yield 'plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'expectedType' => StringType::PLAIN,
        ];

        yield 'double-quoted key' => [
            'key' => 'a',
            'keyType' => StringType::DOUBLE_QUOTED,
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];

        yield 'key holding a comma' => [
            'key' => 'a, b',
            'keyType' => StringType::PLAIN,
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'key that reads as a merge key' => [
            'key' => '<<',
            'keyType' => StringType::PLAIN,
            'expectedType' => StringType::SINGLE_QUOTED,
        ];

        yield 'double-quoted key that would read as a merge key without quotes' => [
            'key' => '<<',
            'keyType' => StringType::DOUBLE_QUOTED,
            'expectedType' => StringType::DOUBLE_QUOTED,
        ];
    }

    /**
     * @param list<string> $keyChunks
     * @param list<string> $valueChunks
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesASpaceBehindTheColonOfAPlainKeyCases')]
    public function testDumpWritesASpaceBehindTheColonOfAPlainKey(
        int|string $key,
        StringType $keyType,
        string $whitespaceAfterColon,
        array $keyChunks,
        array $valueChunks,
        array $expectedChunks,
    ): void {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat($keyType, '', '', $whitespaceAfterColon, ''),
        );
        $pair->method(PropertyHook::get('key'))->willReturn($key);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $keyDumper = $this->createStub(NodeDumperInterface::class);
        $keyDumper->method('dump')->willReturn($keyChunks);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn($valueChunks);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturnMap([
            [YamlString::class, $keyDumper],
            [$value::class, $valueDumper],
        ]);

        $this->assertSame(
            $expectedChunks,
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
                false,
            ),
            'Behind a plain key, the colon should be followed by whitespace or a bracket.',
        );
    }

    /**
     * @return iterable<string, array{
     *     key: int|string,
     *     keyType: StringType,
     *     whitespaceAfterColon: string,
     *     keyChunks: list<string>,
     *     valueChunks: list<string>,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesASpaceBehindTheColonOfAPlainKeyCases(): iterable
    {
        yield 'scalar behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueChunks' => ['1'],
            'expectedChunks' => ['a:', ' 1', ''],
        ];

        yield 'scalar behind an integer key' => [
            'key' => 5,
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => [],
            'valueChunks' => ['1'],
            'expectedChunks' => ['5:', ' 1', ''],
        ];

        yield 'scalar in more than one chunk' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueChunks' => ['', '1', '2'],
            'expectedChunks' => ['a:', '', ' 1', '2', ''],
        ];

        yield 'sequence behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueChunks' => ['[', '1', ']'],
            'expectedChunks' => ['a:', '[', '1', ']', ''],
        ];

        yield 'mapping behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueChunks' => ['{', 'b: 1', '}'],
            'expectedChunks' => ['a:', '{', 'b: 1', '}', ''],
        ];

        yield 'empty value behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueChunks' => [''],
            'expectedChunks' => ['a:', '', ''],
        ];

        yield 'scalar behind a space' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => ' ',
            'keyChunks' => ['a'],
            'valueChunks' => ['1'],
            'expectedChunks' => ['a: ', '1', ''],
        ];

        yield 'scalar behind a quoted key' => [
            'key' => 'a',
            'keyType' => StringType::DOUBLE_QUOTED,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['"a"'],
            'valueChunks' => ['1'],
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
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, new YamlReference($dataHolder, 9, 21));
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);
        $reflection->getProperty('wasChanged')->setValue($pair, true);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, "\n    ", "\n    ", "\n    ", "\n  "),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createMock(NodeDumperInterface::class);
        $valueDumper->expects($this->once())
            ->method('dump')
            ->with($value, false, LineBreak::LF, 4, true)
            ->willReturn(['1'])
        ;

        $nodeDumpers = $this->createMock(NodeDumperCollection::class);
        $nodeDumpers->expects($this->once())->method('getDumper')->with($value::class)->willReturn($valueDumper);

        $this->assertSame(
            ["\n      5\n      :\n      ", '1', "\n    "],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, false, LineBreak::LF, 4, true),
                false,
            ),
            'A mapping moved from column two to column four should move the lines of the pair by two columns.',
        );
    }

    public function testDumpKeepsTheLinesOfAPairWithoutASource(): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, "\n  ", '', ' ', "\n"),
        );
        $pair->method(PropertyHook::get('key'))->willReturn(5);
        $pair->method(PropertyHook::get('value'))->willReturn($value);

        $valueDumper = $this->createStub(NodeDumperInterface::class);
        $valueDumper->method('dump')->willReturn(['1']);

        $nodeDumpers = $this->createStub(NodeDumperCollection::class);
        $nodeDumpers->method('getDumper')->willReturn($valueDumper);

        $this->assertSame(
            ["\n  5: ", '1', "\n"],
            iterator_to_array(
                new YamlFlowMappingKeyValuePairDumper()
                    ->setNodeDumpers($nodeDumpers)
                    ->dump($pair, false, LineBreak::LF, 4, true),
                false,
            ),
            'A pair without a source has no column to move from, so its lines should stay where its format puts them.',
        );
    }

    #[DataProvider('provideDumpThrowsForBytesThePairHoldsInFrontOfItsValueCases')]
    public function testDumpThrowsForBytesThePairHoldsInFrontOfItsValue(string $property, bool $onValue): void
    {
        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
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
            new YamlFlowMappingKeyValuePairDumper()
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', ' ', ''),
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
                new YamlFlowMappingKeyValuePairDumper()->setNodeDumpers($nodeDumpers)->dump($pair, false),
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
        yield 'line feed' => ['valueChunks' => ["plain\n"], 'expectedChunks' => ['5: ', 'plain', '']];

        yield 'carriage return and line feed' => [
            'valueChunks' => ["plain\r\n"],
            'expectedChunks' => ['5: ', 'plain', ''],
        ];

        yield 'value spanning lines' => [
            'valueChunks' => ["foo\n", "  bar\n"],
            'expectedChunks' => ['5: ', "foo\n", '  bar', ''],
        ];

        yield 'no chunk at all' => ['valueChunks' => [], 'expectedChunks' => ['5: ', '', '']];
    }

    public function testDumpThrowsWithoutNodeDumpers(): void
    {
        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($pair, null);

        $this->expectException(DumperException::class);
        $this->expectExceptionMessage(
            'YamlFlowMappingKeyValuePairDumper requires the node dumper collection to be set.',
        );

        iterator_to_array(new YamlFlowMappingKeyValuePairDumper()->dump($pair, false), false);
    }
}
