<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\NodeDumper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\DumpOptions;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\DumperException;
use YamlSurgeon\Format\FlowCollectionFormat;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Anchor;
use YamlSurgeon\Node\LineComment;
use YamlSurgeon\Node\Tag;
use YamlSurgeon\Node\TrailingComment;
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
            new FlowMappingKeyValuePairFormat()
                ->withWhitespaceBefore(' ')
                ->withWhitespaceBeforeColon('  ')
                ->withWhitespaceAfterColon('   ')
                ->withWhitespaceAfter('    '),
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

    #[DataProvider('provideDumpWritesAStringKeyInTheQuotingItsFormatRecordsCases')]
    public function testDumpWritesAStringKeyInTheQuotingItsFormatRecords(string $key, StringType $keyType): void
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
        yield 'plain key' => ['key' => 'a', 'keyType' => StringType::PLAIN];

        yield 'single-quoted key' => ['key' => 'a', 'keyType' => StringType::SINGLE_QUOTED];

        yield 'double-quoted key' => ['key' => 'a', 'keyType' => StringType::DOUBLE_QUOTED];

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
        string $whitespaceAfterColon,
        array $keyChunks,
        string $valueClass,
        array $valueChunks,
        int $expectedColumn,
        array $expectedChunks,
    ): void {
        $options = new DumpOptions();

        $value = $this->createStub($valueClass);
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
            new FlowMappingKeyValuePairFormat()->withKeyType($keyType)->withWhitespaceAfterColon($whitespaceAfterColon),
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
     *     whitespaceAfterColon: string,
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
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 3,
            'expectedChunks' => ['a:', ' 1', ''],
        ];

        yield 'scalar behind an integer key' => [
            'key' => 5,
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => [],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 3,
            'expectedChunks' => ['5:', ' 1', ''],
        ];

        yield 'scalar in more than one chunk' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['', '1', '2'],
            'expectedColumn' => 3,
            'expectedChunks' => ['a:', '', ' 1', '2', ''],
        ];

        yield 'sequence behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueClass' => YamlFlowSequence::class,
            'valueChunks' => ['[', '1', ']'],
            'expectedColumn' => 2,
            'expectedChunks' => ['a:', '[', '1', ']', ''],
        ];

        yield 'mapping behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueClass' => YamlFlowMapping::class,
            'valueChunks' => ['{', 'b: 1', '}'],
            'expectedColumn' => 2,
            'expectedChunks' => ['a:', '{', 'b: 1', '}', ''],
        ];

        yield 'empty value behind a plain key' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => '',
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => [''],
            'expectedColumn' => 3,
            'expectedChunks' => ['a:', '', ''],
        ];

        yield 'scalar behind a space' => [
            'key' => 'a',
            'keyType' => StringType::PLAIN,
            'whitespaceAfterColon' => ' ',
            'keyChunks' => ['a'],
            'valueClass' => YamlNull::class,
            'valueChunks' => ['1'],
            'expectedColumn' => 3,
            'expectedChunks' => ['a: ', '1', ''],
        ];

        yield 'scalar behind a quoted key' => [
            'key' => 'a',
            'keyType' => StringType::DOUBLE_QUOTED,
            'whitespaceAfterColon' => '',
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
            new FlowMappingKeyValuePairFormat()
                ->withWhitespaceBefore("\n    ")
                ->withWhitespaceBeforeColon("\n    ")
                ->withWhitespaceAfterColon("\n    ")
                ->withWhitespaceAfter("\n  "),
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
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore("\n  ")->withWhitespaceAfter("\n"),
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
                    ->dump($pair, new DumpOptions(), 4, 8),
                false,
            ),
            'A pair without a source has no column to move from, so its lines should stay where its format puts them.',
        );
    }

    public function testDumpWritesTheTagOfTheKey(): void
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
        $reflection->getProperty('keyTag')->setRawValue($pair, new Tag('!!str'));
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore(' '),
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
            'The tag of the key should stand in front of the key, with the whitespace that followed it.',
        );
    }

    /**
     * @param list<string> $expectedChunks
     */
    #[DataProvider('provideDumpWritesThePropertiesOfTheValueCases')]
    public function testDumpWritesThePropertiesOfTheValue(
        string $whitespaceAfterColon,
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
        $reflection->getProperty('anchor')->setRawValue(
            $value,
            new Anchor('a')->withWhitespaceAfter($whitespace),
        );
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withWhitespaceAfterColon($whitespaceAfterColon),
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
     *     whitespaceAfterColon: string,
     *     whitespace: string,
     *     wasChanged: bool,
     *     expectedColumn: int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesThePropertiesOfTheValueCases(): iterable
    {
        yield 'value behind the properties' => [
            'whitespaceAfterColon' => ' ',
            'whitespace' => '  ',
            'wasChanged' => true,
            'expectedColumn' => 10,
            'expectedChunks' => ['5: ', '&a  ', '1', ''],
        ];

        yield 'properties glued to the colon of a plain key' => [
            'whitespaceAfterColon' => '',
            'whitespace' => ' ',
            'wasChanged' => true,
            'expectedColumn' => 9,
            'expectedChunks' => ['5:', ' &a ', '1', ''],
        ];

        yield 'regenerated value from the line below the properties' => [
            'whitespaceAfterColon' => ' ',
            'whitespace' => "\n",
            'wasChanged' => true,
            'expectedColumn' => 9,
            'expectedChunks' => ['5: ', '&a ', '1', ''],
        ];

        yield 'copied value from the line below the properties' => [
            'whitespaceAfterColon' => ' ',
            'whitespace' => "\n",
            'wasChanged' => false,
            'expectedColumn' => 0,
            'expectedChunks' => ['5: ', "&a\n", '  1', ''],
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
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, $tag);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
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
            'The comment lines and the whitespace between the colon and the value should stand where the format '
                .'records them.',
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
                ->withWhitespaceAfterColon("\n")
                ->withIsValueCommentBehindColon(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ["5:\n  # b\n   ", '1', ''],
        ];

        yield 'comment lines below the colon without whitespace on record' => [
            'tag' => null,
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()->withIsValueCommentBehindColon(true),
            'expectedColumn' => 2,
            'expectedChunks' => ["5:\n  # b\n  ", '1', ''],
        ];

        yield 'comment lines in front of the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withWhitespaceAfterColon("\n   ")
                ->withIsValueCommentBehindColon(true)
                ->withIsValueCommentInFrontOfProperties(true),
            'expectedColumn' => 6,
            'expectedChunks' => ["5:\n  # b\n   ", '!t ', '1', ''],
        ];

        yield 'comment lines in front of the tag without a line break on record' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withIsValueCommentBehindColon(true)
                ->withIsValueCommentInFrontOfProperties(true),
            'expectedColumn' => 5,
            'expectedChunks' => ["5:\n  # b\n  ", '!t ', '1', ''],
        ];

        yield 'comment lines behind the tag' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withIsValueCommentBehindColon(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t\n  # b\n   ", '1', ''],
        ];

        yield 'comment lines behind the tag without whitespace on record' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()->withIsValueCommentBehindColon(true),
            'expectedColumn' => 2,
            'expectedChunks' => ['5: ', "!t\n  # b\n  ", '1', ''],
        ];

        yield 'comment on the line of the tag' => [
            'tag' => new Tag('!t'),
            'isAtLineStart' => true,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withIsValueCommentBehindColon(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t # b\n   ", '1', ''],
        ];

        yield 'comment glued to the tag' => [
            'tag' => new Tag('!t')->withWhitespaceAfter(''),
            'isAtLineStart' => true,
            'indentation' => 0,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withIsValueCommentBehindColon(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t # b\n   ", '1', ''],
        ];

        yield 'value below its tag and a blank line' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n"),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => false,
            'format' => new FlowMappingKeyValuePairFormat()->withWhitespaceBeforeValue("\n   "),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t\n\n   ", '1', ''],
        ];

        yield 'comment lines behind a tag whose whitespace holds an indentation' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n  "),
            'isAtLineStart' => false,
            'indentation' => -1,
            'hasComment' => true,
            'format' => new FlowMappingKeyValuePairFormat()
                ->withIsValueCommentBehindColon(true)
                ->withWhitespaceBeforeValue('   '),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t\n  # b\n   ", '1', ''],
        ];

        yield 'value below a tag whose whitespace holds an indentation' => [
            'tag' => new Tag('!t')->withWhitespaceAfter("\n  "),
            'isAtLineStart' => false,
            'indentation' => 0,
            'hasComment' => false,
            'format' => new FlowMappingKeyValuePairFormat()->withWhitespaceBeforeValue("\n   "),
            'expectedColumn' => 3,
            'expectedChunks' => ['5: ', "!t\n\n   ", '1', ''],
        ];
    }

    #[DataProvider('provideDumpWritesTheCommentLinesInFrontOfThePairCases')]
    public function testDumpWritesTheCommentLinesInFrontOfThePair(
        bool $onPair,
        bool $onValue,
        string $whitespaceBeforeLineComment,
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
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $onValue ? $valueComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, $onPair ? $pairComment : null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withWhitespaceBeforeLineComment($whitespaceBeforeLineComment)
                ->withWhitespaceBefore('  '),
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
     *     whitespaceBeforeLineComment: string,
     *     expectedFirstChunk: string,
     * }>
     */
    public static function provideDumpWritesTheCommentLinesInFrontOfThePairCases(): iterable
    {
        yield 'comment lines of the value' => [
            'onPair' => false,
            'onValue' => true,
            'whitespaceBeforeLineComment' => "\n",
            'expectedFirstChunk' => "\n  # b\n  5: ",
        ];

        yield 'comment lines of the pair and of the value' => [
            'onPair' => true,
            'onValue' => true,
            'whitespaceBeforeLineComment' => "\n\n",
            'expectedFirstChunk' => "\n\n  # a\n  # b\n  5: ",
        ];

        yield 'comment lines behind the opener' => [
            'onPair' => true,
            'onValue' => false,
            'whitespaceBeforeLineComment' => '',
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
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, $comment);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue($value, null);
        $reflection->getProperty('tag')->setRawValue($value, null);

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, new YamlReference($dataHolder, 9, 18));
        $reflection->getProperty('originalParent')->setValue($pair, $mapping);
        $reflection->getProperty('wasChanged')->setValue($pair, true);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withWhitespaceBeforeLineComment("\n")->withWhitespaceBefore('    '),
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
            'A mapping moved from column two to column four should move the comment lines and the pair by two columns.',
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore(' ')->withWhitespaceAfterColon("\n  "),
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
        string $whitespaceBefore,
        string $whitespaceAfterColon,
        ?int $mappingIndentation,
        array $expectedChunks,
    ): void {
        $mapping = null;
        if ($mappingIndentation !== null) {
            $format = $this->createStub(FlowCollectionFormat::class);
            new \ReflectionProperty(FlowCollectionFormat::class, 'indentation')->setValue($format, $mappingIndentation);

            $mapping = $this->createStub(YamlFlowMapping::class);
            new \ReflectionProperty(YamlFlowMapping::class, 'format')->setRawValue($mapping, $format);
        }

        $comment = $this->createStub(TrailingComment::class);
        $reflection = new \ReflectionClass(TrailingComment::class);
        $reflection->getProperty('text')->setRawValue($comment, "c\nd");
        $reflection->getProperty('spacesBefore')->setRawValue($comment, 1);
        $reflection->getProperty('leadingSpaces')->setRawValue($comment, 1);

        $value = $this->createStub(YamlNull::class);
        $reflection = new \ReflectionObject($value);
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
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('parent')->setValue($pair, $mapping);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()
                ->withWhitespaceBefore($whitespaceBefore)
                ->withWhitespaceAfterColon($whitespaceAfterColon),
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
     *     whitespaceBefore: string,
     *     whitespaceAfterColon: string,
     *     mappingIndentation: null|int,
     *     expectedChunks: list<string>,
     * }>
     */
    public static function provideDumpWritesTheCommentBehindTheColonCases(): iterable
    {
        yield 'value on the line below' => [
            'whitespaceBefore' => ' ',
            'whitespaceAfterColon' => "\n      ",
            'mappingIndentation' => 4,
            'expectedChunks' => [" 5: # c\n       # d\n      ", '1', ''],
        ];

        yield 'value on the line of the colon' => [
            'whitespaceBefore' => ' ',
            'whitespaceAfterColon' => '',
            'mappingIndentation' => 4,
            'expectedChunks' => [" 5: # c\n       # d\n      ", '1', ''],
        ];

        yield 'key on a line of its own, in a pair outside a mapping' => [
            'whitespaceBefore' => "\n  ",
            'whitespaceAfterColon' => '',
            'mappingIndentation' => null,
            'expectedChunks' => ["\n  5: # c\n     # d\n    ", '1', ''],
        ];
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

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore(' ')->withWhitespaceAfter($whitespaceAfter),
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
     * @return iterable<string, array{whitespaceAfter: string, expectedChunks: list<string>}>
     */
    public static function provideDumpWritesTheCommentOfTheValueInFrontOfALineBreakCases(): iterable
    {
        yield 'line break behind the pair' => [
            'whitespaceAfter' => "\n",
            'expectedChunks' => [' 5: ', '1', " # c\n         # d", "\n"],
        ];

        yield 'no line break behind the pair' => [
            'whitespaceAfter' => ' ',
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
        $reflection->getProperty('yaml')->setValue($value, $yaml);
        $reflection->getProperty('wasChanged')->setValue($value, false);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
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
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore(' '),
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
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, $comment);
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
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore(' ')->withWhitespaceAfter("\n"),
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
        $reflection->getProperty('yaml')->setValue($value, null);
        $reflection->getProperty('lineComment')->setRawValue($value, null);
        $reflection->getProperty('trailingComment')->setRawValue($value, null);
        $reflection->getProperty('anchor')->setRawValue(
            $value,
            new Anchor('a')->withWhitespaceAfter("\n  "),
        );
        $reflection->getProperty('tag')->setRawValue($value, new Tag('!t'));

        $pair = $this->createStub(YamlFlowMappingKeyValuePair::class);
        $reflection = new \ReflectionObject($pair);
        $reflection->getProperty('yaml')->setValue($pair, null);
        $reflection->getProperty('lineComment')->setRawValue($pair, null);
        $reflection->getProperty('trailingComment')->setRawValue($pair, null);
        $reflection->getProperty('keyTag')->setRawValue($pair, null);
        $reflection->getProperty('format')->setRawValue(
            $pair,
            new FlowMappingKeyValuePairFormat()->withWhitespaceBefore(' ')->withWhitespaceAfter("\n"),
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
