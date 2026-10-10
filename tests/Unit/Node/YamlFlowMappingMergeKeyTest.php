<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Enum\StringType;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\FlowMappingKeyValuePairFormat;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowMappingMergeKey;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlFlowMappingMergeKey::class)]
#[UsesClass(FlowMappingKeyValuePairFormat::class)]
#[UsesClass(ParserException::class)]
final class YamlFlowMappingMergeKeyTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $format = new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', '');
        $value = $this->createStub(YamlNode::class);

        $mergeKey = new YamlFlowMappingMergeKey($format, $value, null);

        $this->assertSame($value, $mergeKey->data, 'The value should be kept as the data of the merge key.');
        $this->assertSame($format, $mergeKey->format, 'The format should be kept as it was passed.');
        $this->assertFalse($mergeKey->wasChanged, 'A freshly parsed merge key is not changed.');
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlFlowMappingMergeKey data must be a YamlNode.');

        $mergeKey->data = $data;
    }

    /**
     * @return iterable<string, array{data: mixed}>
     */
    public static function provideSettingDataWithInvalidDataThrowsErrorCases(): iterable
    {
        yield 'string' => ['data' => 'A string'];

        yield 'null' => ['data' => null];

        yield 'array of nodes' => ['data' => [self::createStub(YamlNode::class)]];
    }

    public function testChangingTheValueMarksTheNodeAsChanged(): void
    {
        $value = $this->createStub(YamlNode::class);
        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $mergeKey->value = $value;

        $this->assertTrue($mergeKey->wasChanged, 'Replacing the value should mark the merge key as changed.');
        $this->assertSame($value, $mergeKey->value, 'The value should be the new one.');
        $this->assertSame($value, $mergeKey->data, 'The new value should also be the data of the merge key.');
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', ' ', '', '', '');
        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $mergeKey->format = $format;

        $this->assertTrue($mergeKey->wasChanged, 'Replacing the format should mark the merge key as changed.');
        $this->assertSame($format, $mergeKey->format, 'The format should be the new one.');
    }

    #[DataProvider('provideAQuotedKeyTypeThrowsErrorCases')]
    public function testAQuotedKeyTypeThrowsErrorInTheConstructor(StringType $keyType): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf(
            'YamlFlowMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary key.',
            $keyType->name,
        ));

        new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat($keyType, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );
    }

    #[DataProvider('provideAQuotedKeyTypeThrowsErrorCases')]
    public function testAQuotedKeyTypeThrowsErrorInTheSetter(StringType $keyType): void
    {
        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf(
            'YamlFlowMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary key.',
            $keyType->name,
        ));

        $mergeKey->format = new FlowMappingKeyValuePairFormat($keyType, '', '', '', ' ', '');
    }

    /**
     * @return iterable<string, array{keyType: StringType}>
     */
    public static function provideAQuotedKeyTypeThrowsErrorCases(): iterable
    {
        yield 'single-quoted' => ['keyType' => StringType::SINGLE_QUOTED];

        yield 'double-quoted' => ['keyType' => StringType::DOUBLE_QUOTED];
    }

    public function testACollectionIsMergedItself(): void
    {
        $collection = $this->createStub(YamlFlowMapping::class);

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $collection,
            null,
        );

        $this->assertSame([$collection], $mergeKey->mergedCollections, 'A mapping as the value is the one to merge.');
    }

    /**
     * @param class-string<YamlFlowMapping|YamlFlowSequence|YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideAnAliasIsMergedAsTheNodeItPointsAtCases')]
    public function testAnAliasIsMergedAsTheNodeItPointsAt(string $class): void
    {
        $collection = $this->createStub($class);
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($collection);

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $alias,
            null,
        );

        $this->assertSame(
            [$collection],
            $mergeKey->mergedCollections,
            'An alias should merge the collection it points at, a sequence included, as a whole.',
        );
    }

    /**
     * @return iterable<string, array{class: class-string<YamlFlowMapping|YamlFlowSequence|YamlMapping|YamlSequence>}>
     */
    public static function provideAnAliasIsMergedAsTheNodeItPointsAtCases(): iterable
    {
        yield 'block mapping' => ['class' => YamlMapping::class];

        yield 'flow mapping' => ['class' => YamlFlowMapping::class];

        yield 'block sequence' => ['class' => YamlSequence::class];

        yield 'flow sequence' => ['class' => YamlFlowSequence::class];
    }

    public function testAWrittenSequenceListsTheCollectionsToMerge(): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        $flowMapping = $this->createStub(YamlFlowMapping::class);
        $sequence = $this->createStub(YamlSequence::class);
        $flowSequence = $this->createStub(YamlFlowSequence::class);
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($mapping);

        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([
            $alias,
            $flowMapping,
            $sequence,
            $flowSequence,
        ]));

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $value,
            null,
        );

        $this->assertSame(
            [$mapping, $flowMapping, $sequence, $flowSequence],
            $mergeKey->mergedCollections,
            'Each item of a written sequence should be merged in order, an alias as the node it points at.',
        );
    }

    public function testAnEmptyWrittenSequenceMergesNothing(): void
    {
        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([]));

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $value,
            null,
        );

        $this->assertSame([], $mergeKey->mergedCollections, 'An empty sequence should merge nothing.');
    }

    /**
     * @param class-string<YamlNull|YamlString> $class
     */
    #[DataProvider('provideAnItemThatIsNoCollectionThrowsErrorCases')]
    public function testAnItemThatIsNoCollectionThrowsError(string $class): void
    {
        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([
            $this->createStub(YamlMapping::class),
            $this->createStub($class),
        ]));

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $value,
            null,
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Merge items must be arrays.');

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @return iterable<string, array{class: class-string<YamlNull|YamlString>}>
     */
    public static function provideAnItemThatIsNoCollectionThrowsErrorCases(): iterable
    {
        yield 'string' => ['class' => YamlString::class];

        yield 'null' => ['class' => YamlNull::class];
    }

    public function testAnItemThatPointsAtNoCollectionThrowsError(): void
    {
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($this->createStub(YamlString::class));

        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([$alias]));

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $value,
            null,
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Merge items must be arrays.');

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @param class-string<YamlNull|YamlString> $class
     */
    #[DataProvider('provideAValueThatIsNoCollectionThrowsErrorCases')]
    public function testAValueThatIsNoCollectionThrowsError(string $class): void
    {
        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub($class),
            null,
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YAML merge keys used with a scalar value instead of an array.');

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @return iterable<string, array{class: class-string<YamlNull|YamlString>}>
     */
    public static function provideAValueThatIsNoCollectionThrowsErrorCases(): iterable
    {
        yield 'string' => ['class' => YamlString::class];

        yield 'null, which an empty value is too' => ['class' => YamlNull::class];
    }

    public function testAnAliasThatPointsAtNoCollectionThrowsError(): void
    {
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($this->createStub(YamlString::class));

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $alias,
            null,
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('YAML merge keys used with a scalar value instead of an array.');

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    public function testDataOnlyIsTheMergedDataWithTheEarlierCollectionWinning(): void
    {
        $first = $this->createMock(YamlMapping::class);
        $first->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['a' => 1, 'b' => 1]);
        $second = $this->createMock(YamlFlowSequence::class);
        $second->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['p', 'q']);
        $third = $this->createMock(YamlFlowMapping::class);
        $third->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['b' => 2, 'c' => 2]);

        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([$first, $second, $third]));

        $mergeKey = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $value,
            null,
        );

        $this->assertSame(
            ['a' => 1, 'b' => 1, 0 => 'p', 1 => 'q', 'c' => 2],
            $mergeKey->dataOnly,
            'The plain data should hold every merged key once, with the value of the first collection holding it.',
        );
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $format = new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', '');
        $node = new YamlFlowMappingMergeKey($format, $this->createStub(YamlNode::class), null);
        $value = $this->createStub(YamlNode::class);

        $node->data = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideABlockCollectionWithSourceThrowsErrorCases')]
    public function testABlockCollectionWithSourceThrowsError(
        string $class,
        ?int $length,
        string $expectedMessage,
    ): void {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'length')->setValue($yaml, $length);
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, $yaml);
        $node = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $node->value = $collection;
    }

    /**
     * @return iterable<string, array{
     *     class: class-string<YamlMapping|YamlSequence>,
     *     length: ?int,
     *     expectedMessage: string,
     * }>
     */
    public static function provideABlockCollectionWithSourceThrowsErrorCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
            'length' => 1,
            'expectedMessage' => 'YamlFlowMappingMergeKey can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
        ];

        yield 'block sequence reaching the end of the file' => [
            'class' => YamlSequence::class,
            'length' => null,
            'expectedMessage' => 'YamlFlowMappingMergeKey can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideANewBlockCollectionThrowsErrorCases')]
    public function testANewBlockCollectionThrowsError(string $class, string $expectedMessage): void
    {
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, null);
        $node = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $node->value = $collection;
    }

    /**
     * @return iterable<string, array{class: class-string<YamlMapping|YamlSequence>, expectedMessage: string}>
     */
    public static function provideANewBlockCollectionThrowsErrorCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
            'expectedMessage' => 'YamlFlowMappingMergeKey can not hold a YamlMapping. '
                .'Convert it with NodeConverter::blockMappingToFlowMapping() first.',
        ];

        yield 'block sequence' => [
            'class' => YamlSequence::class,
            'expectedMessage' => 'YamlFlowMappingMergeKey can not hold a YamlSequence. '
                .'Convert it with NodeConverter::blockSequenceToFlowSequence() first.',
        ];
    }

    /**
     * @param class-string<YamlMapping|YamlSequence> $class
     */
    #[DataProvider('provideABlockCollectionWithAnEmptySourceIsAcceptedCases')]
    public function testABlockCollectionWithAnEmptySourceIsAccepted(string $class): void
    {
        $yaml = $this->createStub(YamlReference::class);
        new \ReflectionProperty(YamlReference::class, 'length')->setValue($yaml, 0);
        $collection = $this->createStub($class);
        new \ReflectionProperty(YamlNode::class, 'yaml')->setValue($collection, $yaml);
        $node = new YamlFlowMappingMergeKey(
            new FlowMappingKeyValuePairFormat(StringType::PLAIN, '', '', '', ' ', ''),
            $this->createStub(YamlNode::class),
            null,
        );

        $node->value = $collection;

        $this->assertSame(
            $collection,
            $node->value,
            'A tag without content, as in `[!!seq ]`, is parsed as a block collection with an empty source.',
        );
    }

    /**
     * @return iterable<string, array{class: class-string<YamlMapping|YamlSequence>}>
     */
    public static function provideABlockCollectionWithAnEmptySourceIsAcceptedCases(): iterable
    {
        yield 'block mapping' => ['class' => YamlMapping::class];

        yield 'block sequence' => ['class' => YamlSequence::class];
    }
}
