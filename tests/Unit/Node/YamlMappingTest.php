<?php

declare(strict_types=1);

namespace YamlSurgeon\Tests\Unit\Node;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Runtime\PropertyHook;
use PHPUnit\Framework\TestCase;
use YamlSurgeon\Exception\ParserException;
use YamlSurgeon\Format\BlockCollectionFormat;
use YamlSurgeon\Format\MappingKeyValuePairFormat;
use YamlSurgeon\Format\StringFormat;
use YamlSurgeon\Node\Comment;
use YamlSurgeon\Node\YamlFlowMapping;
use YamlSurgeon\Node\YamlFlowSequence;
use YamlSurgeon\Node\YamlMapping;
use YamlSurgeon\Node\YamlMappingKeyValuePair;
use YamlSurgeon\Node\YamlMappingMergeKey;
use YamlSurgeon\Node\YamlNode;
use YamlSurgeon\Node\YamlSequence;
use YamlSurgeon\Node\YamlString;

/**
 * @internal
 */
#[CoversClass(YamlMapping::class)]
#[UsesClass(Comment::class)]
#[UsesClass(ParserException::class)]
#[UsesClass(YamlMappingKeyValuePair::class)]
#[UsesClass(MappingKeyValuePairFormat::class)]
#[UsesClass(StringFormat::class)]
#[UsesClass(YamlString::class)]
final class YamlMappingTest extends TestCase
{
    public function testValidDataGetsAccepted(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
        ];

        $yamlMapping1 = new YamlMapping($keyValuePairs, format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame($keyValuePairs, $yamlMapping1->data);

        $yamlMapping2 = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame([], $yamlMapping2->data);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testInvalidDataThrowsError(mixed $data): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair and YamlMappingMergeKey '
            .'elements.',
        );

        // @phpstan-ignore argument.type
        new YamlMapping($data, format: $this->createStub(BlockCollectionFormat::class));
    }

    /**
     * @return iterable<array{0: mixed}>
     */
    public static function provideInvalidDataThrowsErrorCases(): iterable
    {
        // A string is no array
        yield ['String'];

        // An associative array is no list
        yield [[
            'foo' => 'bar',
        ]];

        // Every element has to be a YamlMappingKeyValuePair
        yield [[
            'foo',
            'bar',
        ]];

        yield [[
            self::createStub(YamlMappingKeyValuePair::class),
            self::createStub(YamlMappingKeyValuePair::class),
            'foo',
            self::createStub(YamlMappingKeyValuePair::class),
        ]];
    }

    public function testDataWithInvalidNodeTypeThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair and YamlMappingMergeKey '
            .'elements.',
        );

        // @phpstan-ignore argument.type
        new YamlMapping([
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlString::class),
        ], format: $this->createStub(BlockCollectionFormat::class));
    }

    public function testUpdatingDataMarksNodeAsChanged(): void
    {
        $keyValuePairs = [
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
            $this->createStub(YamlMappingKeyValuePair::class),
        ];

        $yamlMapping1 = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame([], $yamlMapping1->data);
        $this->assertFalse($yamlMapping1->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlMapping1->data = $keyValuePairs;
        $this->assertSame($keyValuePairs, $yamlMapping1->data);
        $this->assertTrue($yamlMapping1->wasChanged, 'Data should be marked as changed after node initiation.');

        $yamlMapping2 = new YamlMapping($keyValuePairs, format: $this->createStub(BlockCollectionFormat::class));
        $this->assertSame($keyValuePairs, $yamlMapping2->data);
        $this->assertFalse($yamlMapping2->wasChanged, 'Data should not be marked as changed after node initiation.');
        $yamlMapping2->data = [];
        $this->assertSame([], $yamlMapping2->data);
        $this->assertTrue($yamlMapping2->wasChanged, 'Data should be marked as changed after node initiation.');
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidDataThrowsErrorCases')]
    public function testUpdatingDataWithInvalidDataThrowsError(mixed $data): void
    {
        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'YamlMapping data must be a non-associative array of YamlMappingKeyValuePair and YamlMappingMergeKey '
            .'elements.',
        );

        $yamlMapping->data = $data;
    }

    public function testUpdatingDataResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $keyToIndexMapReflection = $yamlMappingReflection->getProperty('keyToIndexMap');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));
        isset($yamlMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlMapping));

        $yamlMapping->data = [$fooKeyValuePair];
        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));
    }

    public function testMethodMarkKeyToIndexMapAsOutdatedResetsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $keyToIndexMapReflection = $yamlMappingReflection->getProperty('keyToIndexMap');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));

        isset($yamlMapping['foo']); // @phpstan-ignore expr.resultUnused
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlMapping));

        $yamlMapping->markKeyToIndexMapAsOutdated();
        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));
    }

    public function testOffsetExistsBuildsKeyToIndexMap(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMappingReflection = new \ReflectionClass(YamlMapping::class);
        $keyToIndexMapReflection = $yamlMappingReflection->getProperty('keyToIndexMap');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertNull($keyToIndexMapReflection->getValue($yamlMapping));

        $this->assertArrayHasKey('foo', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('bar', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayNotHasKey('doesnotexist', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertSame(['foo' => 0, 'bar' => 1], $keyToIndexMapReflection->getValue($yamlMapping));
    }

    public function testDuplicateKeysThrowError(): void
    {
        $firstKeyValuePair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');
        $secondKeyValuePair = $this->createStub(YamlMappingKeyValuePair::class);
        $secondKeyValuePair->method(PropertyHook::get('key'))->willReturn('foo');

        $yamlMapping = new YamlMapping(
            [$firstKeyValuePair, $secondKeyValuePair],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "foo" detected.');

        isset($yamlMapping['foo']); // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetExistsThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping keys have to be either integers or strings.');

        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $yamlMapping[56.3]; // @phpstan-ignore expr.resultUnused,  offsetAccess.notFound
    }

    public function testIssetThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping keys have to be either integers or strings.');

        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        isset($yamlMapping[56.3]); // @phpstan-ignore expr.resultUnused, isset.offset
    }

    public function testOffsetSetThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping keys have to be either integers or strings.');

        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        // @phpstan-ignore offsetAssign.dimType, offsetAssign.valueType
        $yamlMapping[56.3] = $this->createStub(YamlNode::class);
    }

    public function testOffsetUnsetThrowsErrorOnWrongOffsetType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping keys have to be either integers or strings.');

        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        unset($yamlMapping[56.3]); // @phpstan-ignore unset.offset
    }

    public function testOffsetGetThrowsErrorOnInvalidOffset(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(3))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(3))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $yamlMapping['doesnotexist']; // @phpstan-ignore expr.resultUnused
    }

    public function testOffsetGetReturnsCorrectEntry(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($barValue);

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue, $yamlMapping['bar']);
    }

    public function testAddingArrayValueViaShorthandThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping requires setting a key when adding new key value pairs.');

        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $yamlMapping[] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
    }

    public function testValueHasToBeAYamlNodeInstance(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping only allows YamlNodes as value.');

        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $yamlMapping['foo'] = 'bar'; // @phpstan-ignore offsetAssign.valueType
    }

    public function testOffsetSetUpdatesExistingValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue1 = $this->createStub(YamlNode::class);
        $barValue2 = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturnOnConsecutiveCalls(
            $barValue1,
            $barValue2,
        );
        $barKeyValuePair->expects($this->once())->method(PropertyHook::set('value'))->with($barValue2);

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue1, $yamlMapping['bar']);

        $yamlMapping['bar'] = $barValue2; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue2, $yamlMapping['bar']);
    }

    public function testOffsetSetAddsNewValue(): void
    {
        $fooValue = $this->createStub(YamlNode::class);
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($fooValue);
        $fooKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $barValue = $this->createStub(YamlNode::class);
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('bar');
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('key'));
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('value'))->willReturn($barValue);
        $barKeyValuePair->expects($this->never())->method(PropertyHook::set('value'));

        $newValue = $this->createStub(YamlNode::class);

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertCount(2, $yamlMapping->data);
        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue, $yamlMapping['bar']);
        $this->assertArrayNotHasKey('anewkey', $yamlMapping); // @phpstan-ignore argument.type

        $yamlMapping['anewkey'] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(3, $yamlMapping->data);
        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $yamlMapping->data[2]);
        $this->assertSame($fooValue, $yamlMapping['foo']);
        $this->assertSame($barValue, $yamlMapping['bar']);
        $this->assertArrayHasKey('anewkey', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertSame($yamlMapping['anewkey'], $newValue);
    }

    public function testRemovingInvalidOffsetThrowsError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlMapping with keys foo, bar.');

        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(3))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(3))->method(PropertyHook::get('key'))->willReturn('bar');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        unset($yamlMapping['doesnotexist']);
    }

    public function testUnsetRemovesCorrectKeyValuePair(): void
    {
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('foo');
        $barKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $barKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('bar');
        $anotherKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $anotherKeyValuePair->expects($this->exactly(4))->method(PropertyHook::get('key'))->willReturn('another');

        $yamlMapping = new YamlMapping([
            $fooKeyValuePair,
            $barKeyValuePair,
            $anotherKeyValuePair,
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertCount(3, $yamlMapping);
        $this->assertArrayHasKey('foo', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('bar', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('another', $yamlMapping); // @phpstan-ignore argument.type

        unset($yamlMapping['bar']);

        $this->assertCount(2, $yamlMapping);
        $this->assertArrayHasKey('foo', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayHasKey('another', $yamlMapping); // @phpstan-ignore argument.type
        $this->assertArrayNotHasKey('bar', $yamlMapping); // @phpstan-ignore argument.type
    }

    public function testCount(): void
    {
        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));

        $this->assertCount(0, $yamlMapping);
        $this->assertCount(0, $yamlMapping->data);

        $yamlMapping['foo'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType
        $yamlMapping['bar'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlMapping);
        $this->assertCount(2, $yamlMapping->data);
    }

    public function testIterator(): void
    {
        $yamlMapping = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertCount(0, iterator_to_array($yamlMapping));

        $node1 = $this->createStub(YamlNode::class);
        $node2 = $this->createStub(YamlNode::class);

        $yamlMapping['foo'] = $node1; // @phpstan-ignore offsetAssign.valueType
        $this->assertCount(1, iterator_to_array($yamlMapping));
        $yamlMapping['bar'] = $node2; // @phpstan-ignore offsetAssign.valueType
        $this->assertCount(2, iterator_to_array($yamlMapping));

        $this->assertSame([
            'foo' => $node1,
            'bar' => $node2,
        ], iterator_to_array($yamlMapping));
    }

    public function testDataOnlyIsItsKeysWithThePlainDataOfTheirValues(): void
    {
        $fooValue = $this->createMock(YamlNode::class);
        $fooValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn('bar');
        $fooKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $fooKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn('foo');
        $fooKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($fooValue);

        $nestedValue = $this->createMock(YamlNode::class);
        $nestedValue->expects($this->once())->method(PropertyHook::get('dataOnly'))->willReturn(['deep' => true]);
        $nestedKeyValuePair = $this->createMock(YamlMappingKeyValuePair::class);
        $nestedKeyValuePair->expects($this->exactly(2))->method(PropertyHook::get('key'))->willReturn(39);
        $nestedKeyValuePair->expects($this->once())->method(PropertyHook::get('value'))->willReturn($nestedValue);

        $yamlMapping = new YamlMapping(
            [$fooKeyValuePair, $nestedKeyValuePair],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->assertSame(
            ['foo' => 'bar', 39 => ['deep' => true]],
            $yamlMapping->dataOnly,
            'The pairs should come out keyed and in order, with an integer key kept an integer.',
        );
    }

    public function testAMergedKeyIsReadLikeAnOwnKey(): void
    {
        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(['merged' => $mergedValue]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlMapping = new YamlMapping([$ownPair, $mergeKey], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertTrue(isset($yamlMapping['merged']), 'A merged key should exist in the mapping.');
        $this->assertSame($mergedValue, $yamlMapping['merged'], 'A merged key should hand out the merged value.');
        $this->assertSame($ownValue, $yamlMapping['own'], 'An own key should still hand out its own value.');
        $this->assertCount(2, $yamlMapping, 'The count should include the merged key.');
        $this->assertSame(
            ['own', 'merged'],
            iterator_to_array($yamlMapping->keys),
            'The keys should include the merged key.',
        );
        $this->assertSame(
            ['own' => $ownValue, 'merged' => $mergedValue],
            iterator_to_array($yamlMapping),
            'Iterating should hand out the merged key as well.',
        );
    }

    public function testAnOwnKeyBehindAMergeKeyKeepsThePlaceOfTheMergedKey(): void
    {
        $firstValue = $this->createStub(YamlNode::class);
        $firstPair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('first');
        $firstPair->method(PropertyHook::get('value'))->willReturn($firstValue);

        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $mergedValue,
            'overridden' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('overridden');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $yamlMapping = new YamlMapping(
            [$firstPair, $mergeKey, $ownPair],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->assertSame($ownValue, $yamlMapping['overridden'], 'An own key should win over a merged key.');
        $this->assertSame(
            ['first' => $firstValue, 'merged' => $mergedValue, 'overridden' => $ownValue],
            iterator_to_array($yamlMapping),
            'The own key should sit where the merge key put it first, as in Symfony.',
        );
    }

    public function testAnOwnKeyBehindAMergeKeyIsRead(): void
    {
        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(['merged' => $mergedValue]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $yamlMapping = new YamlMapping([$mergeKey, $ownPair], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame(
            ['merged' => $mergedValue, 'own' => $ownValue],
            iterator_to_array($yamlMapping),
            'An own key behind a merge key should be read as well.',
        );
    }

    public function testAnOwnKeyInFrontOfAMergeKeyKeepsItsPlace(): void
    {
        $ownValue = $this->createStub(YamlNode::class);
        $ownPair = $this->createStub(YamlMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('overridden');
        $ownPair->method(PropertyHook::get('value'))->willReturn($ownValue);

        $mergedValue = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $mergedValue,
            'overridden' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlMapping = new YamlMapping([$ownPair, $mergeKey], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame(
            ['overridden' => $ownValue, 'merged' => $mergedValue],
            iterator_to_array($yamlMapping),
            'An own key in front of the merge key should win and keep its own place.',
        );
    }

    public function testTheFirstMergedCollectionWins(): void
    {
        $firstValue = $this->createStub(YamlNode::class);
        $firstCollection = $this->createStub(YamlMapping::class);
        $firstCollection->method('getIterator')->willReturn(new \ArrayIterator(['x' => $firstValue]));
        $secondCollection = $this->createStub(YamlFlowMapping::class);
        $secondCollection->method('getIterator')->willReturn(new \ArrayIterator([
            'x' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$firstCollection, $secondCollection]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));

        $this->assertSame(
            ['x' => $firstValue],
            iterator_to_array($yamlMapping),
            'A key in more than one merged collection should take the value of the first one.',
        );
    }

    public function testSettingAMergedKeyChangesTheCollectionItComesFrom(): void
    {
        $ownPair = $this->createStub(YamlMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');

        $newValue = $this->createStub(YamlNode::class);
        $firstCollection = $this->createMock(YamlMapping::class);
        $firstCollection->expects($this->once())->method('offsetExists')->with('merged')->willReturn(false);
        $firstCollection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $secondCollection = $this->createMock(YamlFlowMapping::class);
        $secondCollection->expects($this->once())->method('offsetExists')->with('merged')->willReturn(true);
        $secondCollection->expects($this->once())->method('offsetSet')->with('merged', $newValue);
        $secondCollection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $this->createStub(YamlNode::class),
        ]));
        $thirdCollection = $this->createMock(YamlMapping::class);
        $thirdCollection->expects($this->never())->method('offsetExists');
        $thirdCollection->expects($this->never())->method('offsetSet');
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([
            $firstCollection,
            $secondCollection,
            $thirdCollection,
        ]);

        $yamlMapping = new YamlMapping([$ownPair, $mergeKey], format: $this->createStub(BlockCollectionFormat::class));
        $yamlMapping['merged'] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame([$ownPair, $mergeKey], $yamlMapping->data, 'Setting a merged key should not add a pair.');
        $this->assertFalse($yamlMapping->wasChanged, 'Only the collection the key comes from should change.');
    }

    public function testSettingAMergedIndexChangesTheSequenceItComesFrom(): void
    {
        $newValue = $this->createStub(YamlNode::class);
        $sequence = $this->createMock(YamlSequence::class);
        $sequence->expects($this->once())->method('offsetExists')->with(1)->willReturn(true);
        $sequence->expects($this->once())->method('offsetSet')->with(1, $newValue);
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$sequence]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));
        $yamlMapping[1] = $newValue; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame([$mergeKey], $yamlMapping->data, 'Setting a merged index should not add a pair.');
    }

    /**
     * @param class-string<YamlFlowSequence|YamlSequence> $class
     */
    #[DataProvider('provideASequenceIsNotAskedForAStringKeyCases')]
    public function testASequenceIsNotAskedForAStringKey(string $class): void
    {
        $sequence = $this->createMock($class);
        $sequence->expects($this->never())->method('offsetExists');
        $sequence->method('getIterator')->willReturn(new \ArrayIterator([]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$sequence]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));
        $yamlMapping['new'] = $this->createStub(YamlNode::class); // @phpstan-ignore offsetAssign.valueType

        $this->assertCount(2, $yamlMapping->data, 'A string key no sequence can hold should be added as a pair.');
        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $yamlMapping->data[1]);
    }

    /**
     * @return iterable<string, array{class: class-string<YamlFlowSequence|YamlSequence>}>
     */
    public static function provideASequenceIsNotAskedForAStringKeyCases(): iterable
    {
        yield 'block sequence' => ['class' => YamlSequence::class];

        yield 'flow sequence' => ['class' => YamlFlowSequence::class];
    }

    public function testUnsettingAMergedKeyRemovesItFromTheCollectionItComesFrom(): void
    {
        $collection = $this->createMock(YamlMapping::class);
        $collection->expects($this->once())->method('offsetExists')->with('merged')->willReturn(true);
        $collection->expects($this->once())->method('offsetUnset')->with('merged');
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));
        unset($yamlMapping['merged']);

        $this->assertSame([$mergeKey], $yamlMapping->data, 'Unsetting a merged key should keep the merge key.');
    }

    public function testUnsettingAnOwnKeyBehindAMergeKeyRemovesItsPair(): void
    {
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([]);
        $ownPair = $this->createStub(YamlMappingKeyValuePair::class);
        $ownPair->method(PropertyHook::get('key'))->willReturn('own');

        $yamlMapping = new YamlMapping([$mergeKey, $ownPair], format: $this->createStub(BlockCollectionFormat::class));
        unset($yamlMapping['own']);

        $this->assertSame(
            [$mergeKey],
            $yamlMapping->data,
            'Unsetting an own key behind a merge key should remove its pair.',
        );
    }

    public function testReadingAnUnknownKeyListsTheMergedKeys(): void
    {
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlMapping with keys merged.');

        $yamlMapping['doesnotexist']; // @phpstan-ignore expr.resultUnused
    }

    public function testUnsettingAnUnknownKeyListsTheMergedKeys(): void
    {
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            'merged' => $this->createStub(YamlNode::class),
        ]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown key "doesnotexist" in YamlMapping with keys merged.');

        unset($yamlMapping['doesnotexist']);
    }

    public function testADuplicateKeyBehindAMergeKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $lastPair = $this->createStub(YamlMappingKeyValuePair::class);
        $lastPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlMapping = new YamlMapping(
            [$firstPair, $mergeKey, $lastPair],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "z" detected.');

        isset($yamlMapping['z']); // @phpstan-ignore expr.resultUnused
    }

    public function testADuplicateKeyInFrontOfAMergeKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $secondPair = $this->createStub(YamlMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlMapping = new YamlMapping([
            $firstPair,
            $secondPair,
            $this->createStub(YamlMappingMergeKey::class),
        ], format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "z" detected.');

        isset($yamlMapping['z']); // @phpstan-ignore expr.resultUnused
    }

    public function testASecondMergeKeyThrowsError(): void
    {
        $firstMergeKey = $this->createStub(YamlMappingMergeKey::class);
        $secondMergeKey = $this->createStub(YamlMappingMergeKey::class);

        $yamlMapping = new YamlMapping(
            [$firstMergeKey, $secondMergeKey],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage(
            'A mapping can hold only one merge key. Use a sequence to merge more than one collection, '
            .'as in `<<: [*a, *b]`.',
        );

        isset($yamlMapping['x']); // @phpstan-ignore expr.resultUnused
    }

    public function testIteratingADuplicateKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $secondPair = $this->createStub(YamlMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlMapping = new YamlMapping(
            [$firstPair, $secondPair],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "z" detected.');

        iterator_to_array($yamlMapping);
    }

    public function testCountingADuplicateKeyThrowsError(): void
    {
        $firstPair = $this->createStub(YamlMappingKeyValuePair::class);
        $firstPair->method(PropertyHook::get('key'))->willReturn('z');
        $secondPair = $this->createStub(YamlMappingKeyValuePair::class);
        $secondPair->method(PropertyHook::get('key'))->willReturn('z');

        $yamlMapping = new YamlMapping(
            [$firstPair, $secondPair],
            format: $this->createStub(BlockCollectionFormat::class),
        );

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Duplicate key "z" detected.');

        \count($yamlMapping); // @phpstan-ignore function.resultUnused
    }

    public function testAMappingThatMergesItselfThrowsError(): void
    {
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$yamlMapping]);

        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Circular reference detected. The mapping merges itself.');

        iterator_to_array($yamlMapping);
    }

    public function testAMappingCanBeIteratedInsideALoopOverItself(): void
    {
        $value = $this->createStub(YamlNode::class);
        $collection = $this->createStub(YamlMapping::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator(['merged' => $value]));
        $mergeKey = $this->createStub(YamlMappingMergeKey::class);
        $mergeKey->method(PropertyHook::get('mergedCollections'))->willReturn([$collection]);

        $yamlMapping = new YamlMapping([$mergeKey], format: $this->createStub(BlockCollectionFormat::class));

        $pairs = [];
        foreach ($yamlMapping as $outerKey => $outerValue) {
            foreach ($yamlMapping as $innerKey => $innerValue) {
                $pairs[] = [$outerKey, $innerKey];
            }
        }

        $this->assertSame(
            [['merged', 'merged']],
            $pairs,
            'A nested loop over the same mapping is no circular reference.',
        );
    }

    public function testChangingTheFormatMarksTheNodeAsChanged(): void
    {
        $format = $this->createStub(BlockCollectionFormat::class);
        $newFormat = $this->createStub(BlockCollectionFormat::class);
        $parent = $this->createStub(YamlNode::class);
        new \ReflectionObject($parent)->getProperty('parent')->setRawValue($parent, null);

        $node = new YamlMapping(format: $format, parent: $parent);

        $this->assertSame($format, $node->format, 'The node should keep the format it was parsed with.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');

        $node->format = $newFormat;

        $this->assertSame($newFormat, $node->format, 'The node should carry the format it was given.');
        $this->assertTrue($node->wasChanged, 'Changing the format marks the node as changed.');
        $this->assertTrue($parent->wasChanged, 'Changing the format marks the parent as changed too.');
    }

    public function testAClosingCommentIsKeptWithoutMarkingTheNodeAsChanged(): void
    {
        $closingComment = new Comment(comment: 'done', spacesBefore: 0);

        $node = new YamlMapping(
            format: $this->createStub(BlockCollectionFormat::class),
            closingComment: $closingComment,
        );

        $this->assertSame(
            $closingComment,
            $node->closingComment,
            'The node should keep the closing comment it was parsed with.',
        );
        $this->assertSame($node, $closingComment->parent, 'The closing comment should know the node holding it.');
        $this->assertFalse($node->wasChanged, 'A freshly parsed node is not changed.');
    }

    public function testSettingAClosingCommentMarksTheNodeAsChanged(): void
    {
        $closingComment = new Comment(comment: 'done', spacesBefore: 0);

        $node = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $this->assertNull($node->closingComment, 'A collection without a closing comment carries none.');

        $node->closingComment = $closingComment;

        $this->assertSame($closingComment, $node->closingComment, 'The node should carry the comment it was given.');
        $this->assertSame($node, $closingComment->parent, 'The closing comment should know the node holding it.');
        $this->assertTrue($node->wasChanged, 'Setting a closing comment marks the node as changed.');
    }

    public function testAClosingCommentCanBeRemoved(): void
    {
        $node = new YamlMapping(
            format: $this->createStub(BlockCollectionFormat::class),
            closingComment: new Comment(comment: 'done', spacesBefore: 0),
        );

        $node->closingComment = null;

        $this->assertNull($node->closingComment, 'The closing comment should be gone.');
        $this->assertTrue($node->wasChanged, 'Removing the closing comment marks the node as changed.');
    }

    public function testEditingTheClosingCommentMarksTheNodeAsChanged(): void
    {
        $closingComment = new Comment(comment: 'done', spacesBefore: 0);

        $node = new YamlMapping(
            format: $this->createStub(BlockCollectionFormat::class),
            closingComment: $closingComment,
        );

        $closingComment->comment = 'not done after all';

        $this->assertTrue($node->wasChanged, 'Editing the closing comment bubbles up into the node holding it.');
    }

    public function testSettingTheDataMakesTheNodeTheParentOfEveryEntry(): void
    {
        $node = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $entry = $this->createStub(YamlMappingKeyValuePair::class);

        $node->data = [$entry];

        $this->assertSame($node, $entry->parent, 'The node should become the parent of every new entry.');
    }

    public function testAnAppendedValueGetsItsNewEntryAsParent(): void
    {
        $node = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));
        $value = $this->createStub(YamlNode::class);

        $node['a'] = $value; // @phpstan-ignore offsetAssign.valueType

        $this->assertSame($node->data[0], $value->parent, 'The value should get the new entry as its parent.');
        $this->assertInstanceOf(YamlMappingKeyValuePair::class, $value->parent);
    }

    public function testAFormatOfAnotherClassThrows(): void
    {
        $node = new YamlMapping(format: $this->createStub(BlockCollectionFormat::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('YamlMapping format must be a BlockCollectionFormat.');

        $node->format = new \stdClass();
    }
}
