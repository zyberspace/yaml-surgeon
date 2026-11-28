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
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Node\YamlAlias;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlNull;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;
use YamlSurgeon\YamlReference;

/**
 * @internal
 */
#[CoversClass(YamlMappingMergeKey::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
#[UsesClass(ParserException::class)]
final class YamlMappingMergeKeyTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $value = $this->createStub(YamlNode::class);

        $mergeKey = new YamlMappingMergeKey($value);

        $this->assertSame($value, $mergeKey->data, 'The value should be kept as the data of the merge key.');
    }

    public function testTheFormatIsTakenFromTheConstructorWithoutMarkingTheNodeAsChanged(): void
    {
        $format = new MappingKeyValuePairFormat()
            ->withBlankLinesBefore(1)
            ->withSpacesBeforeColon(1)
            ->withSpacesBeforeValue(2)
        ;

        $mergeKey = new YamlMappingMergeKey($this->createStub(YamlNode::class), format: $format);

        $this->assertSame($format, $mergeKey->format, 'The format should be kept as it was passed.');
        $this->assertFalse($mergeKey->wasChanged, 'A freshly parsed merge key is not changed.');
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = new MappingKeyValuePairFormat()->withSpacesBeforeColon(1);
        $mergeKey = new YamlMappingMergeKey($this->createStub(YamlNode::class));

        $mergeKey->format = $format;

        $this->assertTrue($mergeKey->wasChanged, 'Replacing the format should mark the merge key as changed.');
        $this->assertSame($format, $mergeKey->format, 'The format should be the new one.');
    }

    #[DataProvider('provideAQuotedKeyTypeThrowsErrorCases')]
    public function testAQuotedKeyTypeThrowsErrorInTheConstructor(StringType $keyType): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf(
            'YamlMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary key.',
            $keyType->name,
        ));

        new YamlMappingMergeKey(
            $this->createStub(YamlNode::class),
            format: new MappingKeyValuePairFormat()->withKeyType($keyType),
        );
    }

    #[DataProvider('provideAQuotedKeyTypeThrowsErrorCases')]
    public function testAQuotedKeyTypeThrowsErrorInTheSetter(StringType $keyType): void
    {
        $mergeKey = new YamlMappingMergeKey($this->createStub(YamlNode::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs(\sprintf(
            'YamlMappingMergeKey format must have the key type PLAIN, %s given. A quoted "<<" is an ordinary key.',
            $keyType->name,
        ));

        $mergeKey->format = new MappingKeyValuePairFormat()->withKeyType($keyType);
    }

    /**
     * @return iterable<string, array{keyType: StringType}>
     */
    public static function provideAQuotedKeyTypeThrowsErrorCases(): iterable
    {
        yield 'single-quoted' => [
            'keyType' => StringType::SINGLE_QUOTED,
        ];

        yield 'double-quoted' => [
            'keyType' => StringType::DOUBLE_QUOTED,
        ];
    }

    #[DataProvider('provideSettingDataWithInvalidDataThrowsErrorCases')]
    public function testSettingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $mergeKey = new YamlMappingMergeKey($this->createStub(YamlNode::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlMappingMergeKey data must be a YamlNode.');

        $mergeKey->data = $data;
    }

    /**
     * @return iterable<string, array{data: mixed}>
     */
    public static function provideSettingDataWithInvalidDataThrowsErrorCases(): iterable
    {
        yield 'string' => [
            'data' => 'A string',
        ];

        yield 'null' => [
            'data' => null,
        ];

        yield 'array of nodes' => [
            'data' => [self::createStub(YamlNode::class)],
        ];
    }

    public function testChangingTheValueMarksTheNodeAsChanged(): void
    {
        $value = $this->createStub(YamlNode::class);
        $mergeKey = new YamlMappingMergeKey($this->createStub(YamlNode::class));

        $this->assertFalse($mergeKey->wasChanged, 'A freshly parsed merge key is not changed.');

        $mergeKey->value = $value;

        $this->assertTrue($mergeKey->wasChanged, 'Replacing the value should mark the merge key as changed.');
        $this->assertSame($value, $mergeKey->value, 'The value should be the new one.');
        $this->assertSame($value, $mergeKey->data, 'The new value should also be the data of the merge key.');
    }

    /**
     * @param class-string<YamlFlowMapping|YamlMapping> $class
     */
    #[DataProvider('provideACollectionIsMergedItselfCases')]
    public function testACollectionIsMergedItself(string $class): void
    {
        $collection = $this->createStub($class);

        $mergeKey = new YamlMappingMergeKey($collection, yaml: $this->createStub(YamlReference::class));

        $this->assertSame([$collection], $mergeKey->mergedCollections, 'A mapping as the value is the one to merge.');
    }

    /**
     * @return iterable<string, array{class: class-string<YamlFlowMapping|YamlMapping>}>
     */
    public static function provideACollectionIsMergedItselfCases(): iterable
    {
        yield 'block mapping' => [
            'class' => YamlMapping::class,
        ];

        yield 'flow mapping' => [
            'class' => YamlFlowMapping::class,
        ];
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

        $mergeKey = new YamlMappingMergeKey($alias);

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
        yield 'block mapping' => [
            'class' => YamlMapping::class,
        ];

        yield 'flow mapping' => [
            'class' => YamlFlowMapping::class,
        ];

        yield 'block sequence' => [
            'class' => YamlSequence::class,
        ];

        yield 'flow sequence' => [
            'class' => YamlFlowSequence::class,
        ];
    }

    /**
     * @param class-string<YamlFlowSequence|YamlSequence> $class
     */
    #[DataProvider('provideAWrittenSequenceListsTheCollectionsToMergeCases')]
    public function testAWrittenSequenceListsTheCollectionsToMerge(string $class): void
    {
        $mapping = $this->createStub(YamlMapping::class);
        $flowMapping = $this->createStub(YamlFlowMapping::class);
        $sequence = $this->createStub(YamlSequence::class);
        $flowSequence = $this->createStub(YamlFlowSequence::class);
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($mapping);

        $value = $this->createStub($class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([
            $alias,
            $flowMapping,
            $sequence,
            $flowSequence,
        ]));

        $mergeKey = new YamlMappingMergeKey($value);

        $this->assertSame(
            [$mapping, $flowMapping, $sequence, $flowSequence],
            $mergeKey->mergedCollections,
            'Each item of a written sequence should be merged in order, an alias as the node it points at.',
        );
    }

    /**
     * @return iterable<string, array{class: class-string<YamlFlowSequence|YamlSequence>}>
     */
    public static function provideAWrittenSequenceListsTheCollectionsToMergeCases(): iterable
    {
        yield 'block sequence' => [
            'class' => YamlSequence::class,
        ];

        yield 'flow sequence' => [
            'class' => YamlFlowSequence::class,
        ];
    }

    public function testAnEmptyWrittenSequenceMergesNothing(): void
    {
        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([]));

        $mergeKey = new YamlMappingMergeKey($value);

        $this->assertSame([], $mergeKey->mergedCollections, 'An empty sequence should merge nothing.');
    }

    /**
     * @param class-string<YamlNull|YamlString> $class
     */
    #[DataProvider('provideAnItemThatIsNoCollectionThrowsErrorCases')]
    public function testAnItemThatIsNoCollectionThrowsError(string $class): void
    {
        $value = $this->createStub(YamlSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([
            $this->createStub(YamlMapping::class),
            $this->createStub($class),
        ]));

        $mergeKey = new YamlMappingMergeKey($value);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Merge items must be arrays.');

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @return iterable<string, array{class: class-string<YamlNull|YamlString>}>
     */
    public static function provideAnItemThatIsNoCollectionThrowsErrorCases(): iterable
    {
        yield 'string' => [
            'class' => YamlString::class,
        ];

        yield 'null' => [
            'class' => YamlNull::class,
        ];
    }

    public function testAnItemThatPointsAtNoCollectionThrowsError(): void
    {
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($this->createStub(YamlString::class));

        $value = $this->createStub(YamlFlowSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([$alias]));

        $mergeKey = new YamlMappingMergeKey($value);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('Merge items must be arrays.');

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @param class-string<YamlNull|YamlString> $class
     */
    #[DataProvider('provideAValueThatIsNoCollectionThrowsErrorCases')]
    public function testAValueThatIsNoCollectionThrowsError(string $class): void
    {
        $mergeKey = new YamlMappingMergeKey($this->createStub($class), yaml: $this->createStub(YamlReference::class));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs(<<<'MESSAGE'
            YAML merge keys used with a scalar value instead of an array.
            """
            """
            MESSAGE);

        $mergeKey->mergedCollections; // @phpstan-ignore expr.resultUnused
    }

    /**
     * @return iterable<string, array{class: class-string<YamlNull|YamlString>}>
     */
    public static function provideAValueThatIsNoCollectionThrowsErrorCases(): iterable
    {
        yield 'string' => [
            'class' => YamlString::class,
        ];

        yield 'null, which an empty value is too' => [
            'class' => YamlNull::class,
        ];
    }

    public function testAnAliasThatPointsAtNoCollectionThrowsError(): void
    {
        $alias = $this->createStub(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($this->createStub(YamlString::class));

        $mergeKey = new YamlMappingMergeKey($alias);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessageIs('YAML merge keys used with a scalar value instead of an array.');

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

        $value = $this->createStub(YamlSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([$first, $second, $third]));

        $mergeKey = new YamlMappingMergeKey($value);

        $this->assertSame(
            ['a' => 1, 'b' => 1, 0 => 'p', 1 => 'q', 'c' => 2],
            $mergeKey->dataOnly,
            'The plain data should hold every merged key once, with the value of the first collection holding it.',
        );
    }

    public function testDataOnlyReadsAnAliasedCollectionThroughItsAlias(): void
    {
        $collection = $this->createMock(YamlMapping::class);
        $collection->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $alias = $this->createMock(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($collection);
        $alias->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['x' => 1]);

        $mergeKey = new YamlMappingMergeKey($alias);

        $this->assertSame(
            ['x' => 1],
            $mergeKey->dataOnly,
            'The merge should take the array the alias built, so the aliases of an anchor share it.',
        );
    }

    public function testDataOnlyReadsTheAliasesInAListThroughThemAndTheOtherCollectionsDirectly(): void
    {
        $aliasedCollection = $this->createMock(YamlMapping::class);
        $aliasedCollection->expects($this->never())->method(PropertyHook::get('dataOnly'));
        $alias = $this->createMock(YamlAlias::class);
        $alias->method(PropertyHook::get('data'))->willReturn($aliasedCollection);
        $alias->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['x' => 1]);
        $collection = $this->createMock(YamlFlowMapping::class);
        $collection->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['y' => 2]);

        $value = $this->createStub(YamlSequence::class);
        $value->method('getIterator')->willReturn(new \ArrayIterator([$alias, $collection]));

        $mergeKey = new YamlMappingMergeKey($value);

        $this->assertSame(
            ['x' => 1, 'y' => 2],
            $mergeKey->dataOnly,
            'An alias in the list should hand over its own array, and a collection written in place its data.',
        );
    }

    public function testSettingTheValueMakesTheNodeItsParent(): void
    {
        $node = new YamlMappingMergeKey($this->createStub(YamlNode::class));
        $value = $this->createStub(YamlNode::class);

        $node->data = $value;

        $this->assertSame($node, $value->parent, 'The node should become the parent of its new value.');
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlMappingMergeKey($this->createStub(YamlNode::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('YamlMappingMergeKey format must be a MappingKeyValuePairFormat.');

        $node->format = new \stdClass();
    }
}
